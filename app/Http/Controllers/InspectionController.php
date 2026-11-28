<?php

namespace App\Http\Controllers;

use App\Models\Inspection;
use App\Models\InspectionActivityLog;
use App\Models\InspectionChecklistItem;
use App\Models\InspectionFinding;
use App\Models\InspectionPhoto;
use App\Models\InspectionSignature;
use App\Models\Partner;
use App\Support\Period;
use App\Services\ChecklistTemplate;
use Carbon\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class InspectionController extends Controller
{
    /**
     * Daftar inspeksi.
     */
    public function index()
    {
        $inspections = Inspection::latest()->paginate(10);

        return view('inspections.index', compact('inspections'));
    }

    /**
     * Form inspeksi baru.
     */
    public function create(Request $request)
    {
        $periods = $this->availablePeriods();

        $period = $request->query('period');
        if (! array_key_exists((string) $period, $periods)) {
            $period = array_key_first($periods);
        }

        // Hanya mitra yang kontraknya mencakup bulan terpilih dan tidak nonaktif.
        $partners = Partner::query()
            ->eligibleForPeriod($period)
            ->orderBy('partner_name')
            ->orderBy('brand')
            ->get();

        // Mitra yang sudah diinspeksi pada bulan itu: tidak bisa dipilih lagi.
        $inspected = Inspection::where('period', $period)
            ->whereNotNull('partner_id')
            ->pluck('inspection_number', 'partner_id');

        return view('inspections.create', compact('periods', 'period', 'partners', 'inspected'));
    }

    /**
     * Pilihan bulan inspeksi: bulan ini dan 11 bulan sebelumnya (12 bulan terakhir),
     * sehingga inspeksi yang terlambat dicatat tetap bisa diisi. Bulan depan tidak bisa dipilih.
     *
     * @return array<string, string> [YYYY-MM => label]
     */
    private function availablePeriods(): array
    {
        return Period::recent(12);
    }

    /**
     * Rekap tahunan: status inspeksi 12 bulan untuk tiap mitra,
     * menyesuaikan masa kontrak masing-masing.
     */
    public function yearly(Request $request)
    {
        $thisYear = (int) now()->format('Y');
        $years = [$thisYear => $thisYear, $thisYear - 1 => $thisYear - 1];

        $year = (int) $request->query('year', $thisYear);
        if (! isset($years[$year])) {
            $year = $thisYear;
        }

        $partners = Partner::query()
            ->whereDate('contract_start', '<=', "{$year}-12-31")
            ->whereDate('contract_end', '>=', "{$year}-01-01")
            ->orderBy('partner_name')
            ->orderBy('brand')
            ->get();

        $done = Inspection::query()
            ->whereIn('partner_id', $partners->pluck('id'))
            ->where('period', 'like', "{$year}-%")
            ->get()
            ->groupBy('partner_id')
            ->map(fn ($items) => $items->keyBy('period'));

        $rows = $partners->map(function (Partner $partner) use ($year, $done) {
            $byPeriod = $done->get($partner->id, collect());
            $months = $partner->monthStates($year, $byPeriod->all());

            // Bulan yang dihitung: sudah lewat atau sedang berjalan dalam masa kontrak.
            $counted = collect($months)->whereNotIn('state', [Partner::MONTH_OUTSIDE, Partner::MONTH_UPCOMING]);

            return [
                'partner' => $partner,
                'months' => $months,
                'inspections' => $byPeriod,
                'done' => $counted->where('state', Partner::MONTH_DONE)->count(),
                'due' => $counted->count(),
            ];
        });

        return view('inspections.yearly', compact('years', 'year', 'rows'));
    }

    /**
     * Rekap bulanan: mitra yang sudah dan belum diinspeksi pada suatu bulan.
     */
    public function monthly(Request $request)
    {
        $periods = $this->availablePeriods();

        $period = $request->query('period');
        if (! array_key_exists((string) $period, $periods)) {
            $period = array_key_first($periods);
        }

        $partners = Partner::query()
            ->eligibleForPeriod($period)
            ->orderBy('partner_name')
            ->orderBy('brand')
            ->get();

        $inspections = Inspection::where('period', $period)
            ->whereIn('partner_id', $partners->pluck('id'))
            ->get()
            ->keyBy('partner_id');

        $done = $partners->filter(fn ($p) => $inspections->has($p->id))->count();

        return view('inspections.monthly', compact(
            'periods', 'period', 'partners', 'inspections', 'done'
        ));
    }

    /**
     * Simpan inspeksi baru beserta checklist.
     */
    public function store(Request $request)
    {
        $periods = $this->availablePeriods();

        $validated = $request->validate([
            'partner_id' => ['required', 'integer', 'exists:partners,id'],
            'period' => ['required', Rule::in(array_keys($periods))],
            'inspection_type' => ['required', 'string', 'max:100'],
            'inspector_name' => ['required', 'string', 'max:255'],
            'inspector_position' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
        ], [
            'partner_id.required' => 'Pilih mitra terlebih dahulu.',
            'period.in' => 'Bulan inspeksi hanya boleh dalam 12 bulan terakhir (sampai bulan ini).',
        ]);

        $partner = Partner::findOrFail($validated['partner_id']);

        if (! $partner->isEligibleForPeriod($validated['period'])) {
            return back()->withInput()->withErrors([
                'partner_id' => $partner->isArchived()
                    ? 'Mitra ini sudah dinonaktifkan dan tidak bisa diinspeksi.'
                    : 'Masa kontrak mitra ini tidak mencakup bulan inspeksi yang dipilih.',
            ]);
        }

        $already = Inspection::where('partner_id', $partner->id)
            ->where('period', $validated['period'])
            ->first();

        if ($already) {
            return back()->withInput()->withErrors([
                'partner_id' => "Mitra ini sudah diinspeksi pada bulan tersebut ({$already->inspection_number}).",
            ]);
        }

        // Identitas gerai disalin dari master mitra (bukan diketik ulang) dan
        // disimpan di inspeksi agar riwayat tetap utuh walau master berubah.
        $validated = array_merge($validated, [
            'partner_name' => $partner->partner_name,
            'brand' => $partner->brand,
            'room_code' => $partner->room_code,
            'category' => $partner->category,
            'location' => $partner->location,
            'terminal' => $partner->terminal,
        ]);

        $inspectionDateTime = now();

        $inspection = DB::transaction(function () use (
            $validated,
            $request,
            $inspectionDateTime
        ) {
            $inspection = Inspection::create(array_merge(
                $validated,
                [
                    'inspection_number' => 'INS-'
                        . $inspectionDateTime->format('YmdHis')
                        . '-'
                        . strtoupper(Str::random(4)),
                    'inspection_date' => $inspectionDateTime->toDateString(),
                    'inspection_time' => $inspectionDateTime->format('H:i:s'),
                    'status' => 'draft',
                    'created_by' => $request->user()->id,
                ]
            ));

            foreach (ChecklistTemplate::sections() as $section) {
                foreach ($section['items'] as $index => $item) {
                    InspectionChecklistItem::create([
                        'inspection_id' => $inspection->id,
                        'section_code' => $section['code'],
                        'section_name' => $section['name'],
                        'code' => $item['code'] ?? null,
                        'criteria' => $item['criteria'],
                        'status' => null,
                        'notes' => null,
                        'is_custom' => false,
                        'is_addition' => (bool) ($item['addition'] ?? false),
                        'sort_order' => $index + 1,
                    ]);
                }
            }

            InspectionActivityLog::create([
                'inspection_id' => $inspection->id,
                'user_id' => $request->user()->id,
                'activity' => 'created',
                'description' => 'Membuat inspeksi gerai baru.',
            ]);

            return $inspection;
        });

        return redirect()
            ->route('inspections.index')
            ->with('success', 'Inspeksi berhasil dibuat.');
    }

    /**
     * Menampilkan detail inspeksi.
     */
    public function show(Inspection $inspection)
    {
        $inspection->load([
            'checklistItems',
            'findings',
            'signatures',
            'photos',
            'activityLogs.user',
        ]);

        $checklistItems = $inspection->checklistItems;
        $findings = $inspection->findings;
        $signatures = $inspection->signatures;
        $photos = $inspection->photos;

        return view('inspections.show', compact(
            'inspection',
            'checklistItems',
            'findings',
            'signatures',
            'photos'
        ));
    }

    /**
     * Form edit identitas inspeksi.
     */
    public function edit(Inspection $inspection)
    {
        $inspection->load([
            'checklistItems',
            'findings',
            'signatures',
            'photos',
        ]);

        $checklist = ChecklistTemplate::sections();

        return view(
            'inspections.edit',
            compact('inspection', 'checklist')
        );
    }

    /**
     * Memperbarui identitas inspeksi.
     */
    public function update(Request $request, Inspection $inspection)
    {
        $rules = [
            'inspection_type' => ['required', 'string', 'max:100'],
            'inspector_name' => ['required', 'string', 'max:255'],
            'inspector_position' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
        ];

        // Inspeksi yang terhubung ke master mitra: identitas gerai dikunci
        // (berasal dari master). Inspeksi lama tanpa mitra masih bisa diedit.
        if ($inspection->partner_id === null) {
            $rules += [
                'partner_name' => ['required', 'string', 'max:255'],
                'brand' => ['required', 'string', 'max:255'],
                'room_code' => ['required', 'string', 'max:100'],
                'category' => ['nullable', 'string', 'max:100'],
                'location' => ['required', 'string', 'max:255'],
                'terminal' => ['required', 'in:International,Domestic'],
            ];
        }

        $validated = $request->validate($rules);

        DB::transaction(function () use (
            $validated,
            $request,
            $inspection
        ) {
            $inspection->update($validated);

            // Periksa kembali status jika identitas inspeksi berubah.
            $this->syncInspectionStatus($inspection);

            InspectionActivityLog::create([
                'inspection_id' => $inspection->id,
                'user_id' => $request->user()->id,
                'activity' => 'updated',
                'description' => 'Memperbarui data identitas inspeksi gerai.',
            ]);
        });

        return redirect()
            ->route('inspections.show', $inspection)
            ->with('success', 'Data inspeksi berhasil diperbarui.');
    }

    /**
     * Menyimpan status dan catatan checklist.
     */
    public function saveChecklist(Request $request, Inspection $inspection)
    {
        $validated = $request->validate([
            'checklist' => ['required', 'array'],
            'checklist.*.status' => [
                'nullable',
                'in:sesuai,tidak_sesuai,tidak_berlaku',
            ],
            'checklist.*.notes' => [
                'nullable',
                'string',
                'max:2000',
            ],
        ]);

        DB::transaction(function () use (
            $validated,
            $request,
            $inspection
        ) {
            $updatedCount = 0;

            foreach ($validated['checklist'] as $itemId => $data) {
                $item = InspectionChecklistItem::where(
                    'inspection_id',
                    $inspection->id
                )->whereKey($itemId)->first();

                if (!$item) {
                    continue;
                }

                $item->update([
                    'status' => $data['status'] ?? null,
                    'notes' => $data['notes'] ?? null,
                ]);

                $updatedCount++;
            }

            // Periksa status setelah checklist disimpan.
            $this->syncInspectionStatus($inspection);

            InspectionActivityLog::create([
                'inspection_id' => $inspection->id,
                'user_id' => $request->user()->id,
                'activity' => 'checklist_updated',
                'description' => "Menyimpan checklist inspeksi ({$updatedCount} kriteria diproses).",
            ]);
        });

        return redirect()
            ->route('inspections.show', $inspection)
            ->with('success', 'Checklist inspeksi berhasil disimpan.');
    }

    /**
     * Menambahkan temuan inspeksi.
     */
    public function storeFinding(
        Request $request,
        Inspection $inspection
    ) {
        $validated = $request->validate([
            'checklist_item_id' => [
                'nullable',
                'integer',
                'exists:inspection_checklist_items,id',
            ],
            'description' => ['required', 'string', 'max:5000'],
        ]);

        DB::transaction(function () use (
            $validated,
            $request,
            $inspection
        ) {
            $checklistItem = null;

            if (!empty($validated['checklist_item_id'])) {
                $checklistItem = InspectionChecklistItem::where(
                    'inspection_id',
                    $inspection->id
                )->findOrFail($validated['checklist_item_id']);
            }

            $lastSortOrder = InspectionFinding::where(
                'inspection_id',
                $inspection->id
            )->max('sort_order');

            InspectionFinding::create([
                'inspection_id' => $inspection->id,
                'checklist_item_id' => $checklistItem?->id,
                'code' => $checklistItem?->code,
                'criteria' => $checklistItem?->criteria,
                'description' => $validated['description'],
                'sort_order' => ($lastSortOrder ?? 0) + 1,
            ]);

            InspectionActivityLog::create([
                'inspection_id' => $inspection->id,
                'user_id' => $request->user()->id,
                'activity' => 'finding_added',
                'description' => 'Menambahkan temuan inspeksi.',
            ]);
        });

        return redirect()
            ->route('inspections.show', $inspection)
            ->with('success', 'Temuan inspeksi berhasil ditambahkan.');
    }

    /**
     * Mengunggah dokumentasi foto inspeksi.
     */
    public function storePhoto(
        Request $request,
        Inspection $inspection
    ) {
        $validated = $request->validate([
            'finding_id' => [
                'nullable',
                'integer',
                'exists:inspection_findings,id',
            ],
            'category' => [
                'required',
                'in:temuan,kondisi_awal,kondisi_akhir,lainnya',
            ],
            'photo' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
            'caption' => ['nullable', 'string', 'max:1000'],
        ]);

        // Pastikan temuan yang dipilih milik inspeksi ini.
        if (!empty($validated['finding_id'])) {
            $findingExists = InspectionFinding::where(
                'inspection_id',
                $inspection->id
            )
                ->whereKey($validated['finding_id'])
                ->exists();

            if (!$findingExists) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'finding_id' => 'Temuan tidak sesuai dengan inspeksi ini.',
                    ]);
            }
        }

        $path = $request->file('photo')->store(
            'inspections/' . $inspection->id,
            'public'
        );

        if (!$path) {
            return back()
                ->withInput()
                ->withErrors([
                    'photo' => 'Gagal menyimpan foto dokumentasi.',
                ]);
        }

        try {
            DB::transaction(function () use (
                $validated,
                $request,
                $inspection,
                $path
            ) {
                $lastSortOrder = InspectionPhoto::where(
                    'inspection_id',
                    $inspection->id
                )->max('sort_order');

                InspectionPhoto::create([
                    'inspection_id' => $inspection->id,
                    'finding_id' => $validated['finding_id'] ?? null,
                    'category' => $validated['category'],
                    'file_path' => $path,
                    'caption' => $validated['caption'] ?? null,
                    'sort_order' => ($lastSortOrder ?? 0) + 1,
                ]);

                InspectionActivityLog::create([
                    'inspection_id' => $inspection->id,
                    'user_id' => $request->user()->id,
                    'activity' => 'photo_uploaded',
                    'description' => 'Mengunggah foto dokumentasi inspeksi.',
                ]);
            });
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($path);
            throw $e;
        }

        return redirect()
            ->route('inspections.show', $inspection)
            ->with('success', 'Foto dokumentasi berhasil diunggah.');
    }

    /**
     * Menyimpan atau memperbarui tanda tangan digital.
     *
     * Pihak pertama:
     * - Perusahaan PT ANGKASA PURA INDONESIA (PERSERO).
     * - Nama dan jabatan mengikuti data inspektor.
     *
     * Pihak kedua:
     * - Perusahaan mengikuti nama mitra.
     * - Nama dan jabatan diisi pengguna.
     *
     * Mendukung tanda tangan dari canvas maupun file upload.
     */
    public function saveSignature(
        Request $request,
        Inspection $inspection
    ) {
        $validated = $request->validate([
            'party' => [
                'required',
                'in:pihak_pertama,pihak_kedua',
            ],
            'signature_upload' => [
                'nullable',
                'image',
                'mimes:png,jpg,jpeg',
                'max:2048',
            ],
            'signature_data' => [
                'nullable',
                'string',
                'max:1000000',
            ],
        ]);

        if ($validated['party'] === 'pihak_pertama') {
            $companyName = 'PT ANGKASA PURA INDONESIA (PERSERO)';
            $signerName = $inspection->inspector_name;
            $signerPosition = $inspection->inspector_position;

            if (blank($signerName)) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'signature_data' => 'Nama inspektor belum tersedia. Lengkapi data inspeksi terlebih dahulu.',
                    ]);
            }
        } else {
            $partyData = $request->validate([
                'name' => ['required', 'string', 'max:255'],
                'position' => ['required', 'string', 'max:255'],
            ]);

            $companyName = $inspection->partner_name;
            $signerName = $partyData['name'];
            $signerPosition = $partyData['position'];

            if (blank($companyName)) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'signature_data' => 'Nama mitra belum tersedia pada data inspeksi.',
                    ]);
            }
        }

        if (blank($companyName)) {
            return back()
                ->withInput()
                ->withErrors([
                    'signature_data' => 'Nama perusahaan tidak boleh kosong.',
                ]);
        }

        $path = null;

        // Upload gambar diprioritaskan jika tersedia.
        if ($request->hasFile('signature_upload')) {
            $path = $request->file('signature_upload')->store(
                'inspections/' . $inspection->id . '/signatures',
                'public'
            );

            if (!$path) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'signature_upload' => 'Gagal menyimpan gambar tanda tangan.',
                    ]);
            }
        } elseif (!empty($validated['signature_data'])) {
            $data = $validated['signature_data'];

            // Hanya menerima data URL PNG dari canvas.
            if (!preg_match(
                '/^data:image\/png;base64,([A-Za-z0-9+\/=\r\n]+)$/',
                $data,
                $matches
            )) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'signature_data' => 'Format tanda tangan digital tidak valid.',
                    ]);
            }

            $binary = base64_decode($matches[1], true);

            // Validasi ukuran dan header file PNG.
            if (
                $binary === false ||
                strlen($binary) > 700000 ||
                !str_starts_with($binary, "\x89PNG\r\n\x1a\n")
            ) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'signature_data' => 'Gambar tanda tangan tidak valid atau terlalu besar.',
                    ]);
            }

            $path = 'inspections/' . $inspection->id
                . '/signatures/' . Str::uuid() . '.png';

            $stored = Storage::disk('public')->put($path, $binary);

            if (!$stored) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'signature_data' => 'Gagal menyimpan gambar tanda tangan.',
                    ]);
            }
        }

        if (!$path) {
            return back()
                ->withInput()
                ->withErrors([
                    'signature_data' => 'Silakan gambar atau unggah tanda tangan terlebih dahulu.',
                ]);
        }

        $signature = InspectionSignature::where(
            'inspection_id',
            $inspection->id
        )
            ->where('party', $validated['party'])
            ->first();

        $oldPath = $signature?->signature_path;

        try {
            DB::transaction(function () use (
                $validated,
                $request,
                $inspection,
                $path,
                $signature,
                $companyName,
                $signerName,
                $signerPosition
            ) {
                $data = [
                    'company_name' => $companyName,
                    'name' => $signerName,
                    'position' => $signerPosition,
                    'signature_path' => $path,
                    'signed_at' => now(),
                ];

                if ($signature) {
                    $signature->update($data);
                } else {
                    InspectionSignature::create(array_merge(
                        $data,
                        [
                            'inspection_id' => $inspection->id,
                            'party' => $validated['party'],
                        ]
                    ));
                }

                // Periksa status setelah tanda tangan tersimpan.
                $this->syncInspectionStatus($inspection);

                InspectionActivityLog::create([
                    'inspection_id' => $inspection->id,
                    'user_id' => $request->user()->id,
                    'activity' => 'signature_saved',
                    'description' => 'Menyimpan tanda tangan '
                        . str_replace('_', ' ', $validated['party']) . '.',
                ]);
            });
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($path);
            throw $e;
        }

        // Hapus file tanda tangan sebelumnya setelah penyimpanan sukses.
        if ($oldPath && $oldPath !== $path) {
            Storage::disk('public')->delete($oldPath);
        }

        return redirect()
            ->route('inspections.show', $inspection)
            ->with('success', 'Tanda tangan berhasil disimpan.');
    }


/**
 * Memperbarui status inspeksi secara otomatis.
 *
 * Status completed diberikan jika:
 * - Checklist tidak kosong dan seluruh item telah dinilai.
 * - Pihak pertama dan pihak kedua telah memiliki tanda tangan.
 *
 * Hasil checklist tidak_sesuai tetap dianggap sebagai
 * hasil pemeriksaan yang valid.
 */
public function syncInspectionStatus(Inspection $inspection): void
{
    $checklistItems = $inspection->checklistItems()->get();

    // Pastikan checklist tersedia dan seluruh item telah dinilai.
    $semuaChecklistLengkap = $checklistItems->isNotEmpty()
        && $checklistItems->every(function ($item) {
            return in_array($item->status, [
                'sesuai',
                'tidak_sesuai',
                'tidak_berlaku',
            ], true);
        });

    // Ambil tanda tangan kedua pihak.
    $signatures = $inspection->signatures()->get();

    $pihakPertama = $signatures->firstWhere(
        'party',
        'pihak_pertama'
    );

    $pihakKedua = $signatures->firstWhere(
        'party',
        'pihak_kedua'
    );

    $semuaTandaTanganLengkap =
        $pihakPertama !== null
        && !empty($pihakPertama->signature_path)
        && $pihakKedua !== null
        && !empty($pihakKedua->signature_path);

    // Status completed ditentukan dari kelengkapan proses,
    // bukan dari apakah semua hasil checklist sesuai.
    $statusBaru = (
        $semuaChecklistLengkap
        && $semuaTandaTanganLengkap
    ) ? 'completed' : 'draft';

    if ($inspection->status !== $statusBaru) {
        $inspection->update([
            'status' => $statusBaru,
        ]);
    }
}

    /**
     * Download laporan hasil inspeksi dalam format PDF.
     */
    public function downloadPdf(Inspection $inspection)
    {
        $inspection->load([
            'checklistItems',
            'findings',
            'signatures',
            'photos',
        ]);

        $checklistItems = $inspection->checklistItems
            ->sortBy([
                ['section_code', 'asc'],
                ['sort_order', 'asc'],
            ])
            ->values();

        $findings = $inspection->findings
            ->sortBy('sort_order')
            ->values();

        $photos = $inspection->photos
            ->sortBy('sort_order')
            ->values();

        $signatures = $inspection->signatures
            ->keyBy('party');

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView(
            'inspections.pdf',
            compact(
                'inspection',
                'checklistItems',
                'findings',
                'photos',
                'signatures'
            )
        );

        $pdf->setPaper('a4', 'portrait');

        return $pdf->download(
            'Laporan-Inspeksi-' . $inspection->inspection_number . '.pdf'
        );
    }
}