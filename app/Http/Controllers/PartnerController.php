<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Partner;
use App\Models\SecurityEvent;
use App\Services\PartnerCsvImporter;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Master mitra. Semua pengguna login boleh melihat; hanya Admin yang
 * boleh menambah, mengubah, menonaktifkan, dan menghapus (dijaga di route).
 */
class PartnerController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(Partner::STATUS_LABELS))],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $filterPartners = function ($query) use ($filters) {
            return $query->withStatus($filters['status'] ?? null)
                ->when($filters['q'] ?? null, function ($query, $q) {
                    $query->where(function ($w) use ($q) {
                        $w->where('partner_name', 'like', "%{$q}%")
                            ->orWhere('brand', 'like', "%{$q}%")
                            ->orWhere('room_code', 'like', "%{$q}%");
                    });
                });
        };

        // Dikelompokkan per PT; tiap PT membawa gerai-gerainya yang cocok dengan filter.
        $companies = Company::query()
            ->whereHas('partners', $filterPartners)
            ->with(['partners' => fn ($query) => $filterPartners($query)
                ->withCount('inspections')
                ->orderBy('brand')
                ->orderBy('room_code')])
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        $summary = collect(array_keys(Partner::STATUS_LABELS))
            ->mapWithKeys(fn ($status) => [$status => Partner::withStatus($status)->count()]);

        return view('partners.index', [
            'companies' => $companies,
            'summary' => $summary,
            'status' => $filters['status'] ?? null,
            'q' => $filters['q'] ?? '',
        ]);
    }

    /** Halaman impor banyak mitra sekaligus dari CSV. */
    public function importForm(): View
    {
        return view('partners.import', ['maxRows' => PartnerCsvImporter::MAX_ROWS]);
    }

    public function importTemplate()
    {
        return response(PartnerCsvImporter::template(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="templat-mitra.csv"',
        ]);
    }

    /**
     * Semua-atau-tidak-sama-sekali: jika ada satu baris yang salah, tidak ada
     * data yang disimpan dan semua kesalahan ditampilkan sekaligus.
     * Mitra yang sudah ada (nama + brand + kode ruangan sama) diperbarui,
     * sehingga impor ulang bisa dipakai untuk memperpanjang kontrak.
     */
    public function import(Request $request, PartnerCsvImporter $importer): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:1024'],
        ], [
            'file.required' => 'Pilih berkas CSV terlebih dahulu.',
            'file.mimes' => 'Berkas harus berformat CSV.',
            'file.max' => 'Ukuran berkas maksimal 1 MB.',
        ]);

        // Impor ratusan baris bisa lebih dari 30 detik di komputer yang lambat.
        @set_time_limit(300);

        $result = $importer->parse($request->file('file')->getRealPath());

        if ($result['errors']) {
            return back()->with('import_errors', $result['errors']);
        }

        $created = 0;
        $updated = 0;

        DB::transaction(function () use ($result, &$created, &$updated) {
            foreach ($result['rows'] as $row) {
                $partner = Partner::updateOrCreate(
                    [
                        'partner_name' => $row['partner_name'],
                        'brand' => $row['brand'],
                        'room_code' => $row['room_code'],
                    ],
                    [
                        'category' => $row['category'],
                        'location' => $row['location'],
                        'terminal' => $row['terminal'],
                        'contract_start' => $row['contract_start'],
                        'contract_end' => $row['contract_end'],
                    ]
                );

                $partner->wasRecentlyCreated ? $created++ : $updated++;
            }
        });

        SecurityEvent::record(
            'partner_imported',
            $request->user()->id,
            "Impor mitra dari CSV: {$created} ditambahkan, {$updated} diperbarui.",
            $request
        );

        return redirect()
            ->route('partners.index')
            ->with('success', "Impor selesai: {$created} mitra ditambahkan, {$updated} diperbarui.");
    }

    public function show(Partner $partner): View
    {
        $inspections = $partner->inspections()
            ->orderByDesc('period')
            ->orderByDesc('id')
            ->paginate(12);

        return view('partners.show', compact('partner', 'inspections'));
    }

    public function create(Request $request): View
    {
        // Dari halaman PT: "Tambah gerai/brand" mengisi nama PT otomatis.
        $company = $request->filled('company') ? Company::find($request->query('company')) : null;

        return view('partners.create', [
            'partner' => new Partner(['partner_name' => $company?->name]),
            'company' => $company,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $partner = Partner::create($data);

        SecurityEvent::record(
            'partner_created',
            $request->user()->id,
            "Mitra {$partner->partner_name} ({$partner->brand}) ditambahkan.",
            $request
        );

        return redirect()
            ->route('companies.show', $partner->company_id)
            ->with('success', 'Gerai berhasil ditambahkan.');
    }

    public function edit(Partner $partner): View
    {
        return view('partners.edit', compact('partner'));
    }

    public function update(Request $request, Partner $partner): RedirectResponse
    {
        // Data mitra diubah di master saja. Inspeksi lama menyimpan salinan
        // identitasnya sendiri, jadi riwayat tidak berubah.
        $partner->update($this->validated($request, $partner));

        SecurityEvent::record(
            'partner_updated',
            $request->user()->id,
            "Data mitra {$partner->partner_name} ({$partner->brand}) diubah.",
            $request
        );

        return redirect()
            ->route('partners.show', $partner)
            ->with('success', 'Data mitra berhasil diperbarui.');
    }

    /** Hapus permanen hanya untuk mitra yang belum pernah diinspeksi. */
    public function destroy(Request $request, Partner $partner): RedirectResponse
    {
        if (! $partner->canBeDeleted()) {
            return back()->with(
                'error',
                'Mitra ini sudah memiliki riwayat inspeksi sehingga tidak bisa dihapus permanen. Nonaktifkan saja agar riwayatnya tetap tersimpan.'
            );
        }

        $label = "{$partner->partner_name} ({$partner->brand})";
        $partner->delete();

        SecurityEvent::record(
            'partner_deleted',
            $request->user()->id,
            "Mitra {$label} dihapus permanen.",
            $request
        );

        return redirect()
            ->route('partners.index')
            ->with('success', 'Mitra berhasil dihapus.');
    }

    public function archive(Request $request, Partner $partner): RedirectResponse
    {
        if (! $partner->isArchived()) {
            $partner->forceFill(['archived_at' => now()])->save();

            SecurityEvent::record(
                'partner_archived',
                $request->user()->id,
                "Mitra {$partner->partner_name} ({$partner->brand}) dinonaktifkan.",
                $request
            );
        }

        return back()->with('success', 'Mitra dinonaktifkan. Riwayat inspeksinya tetap tersimpan.');
    }

    public function restore(Request $request, Partner $partner): RedirectResponse
    {
        if ($partner->isArchived()) {
            $partner->forceFill(['archived_at' => null])->save();

            SecurityEvent::record(
                'partner_restored',
                $request->user()->id,
                "Mitra {$partner->partner_name} ({$partner->brand}) diaktifkan kembali.",
                $request
            );
        }

        return back()->with('success', 'Mitra diaktifkan kembali.');
    }

    private function validated(Request $request, ?Partner $partner = null): array
    {
        return $request->validate([
            'partner_name' => ['required', 'string', 'max:255'],
            'brand' => [
                'required', 'string', 'max:255',
                // Kombinasi nama mitra + brand + kode ruang tidak boleh ganda.
                Rule::unique('partners', 'brand')
                    ->where('partner_name', $request->input('partner_name'))
                    ->where('room_code', $request->input('room_code'))
                    ->ignore($partner?->id),
            ],
            'room_code' => ['required', 'string', 'max:100'],
            'category' => ['required', Rule::in(array_keys(Partner::CATEGORIES))],
            'location' => ['required', 'string', 'max:255'],
            'terminal' => ['required', 'in:International,Domestic'],
            'contract_start' => ['required', 'date'],
            'contract_end' => ['required', 'date', 'after_or_equal:contract_start'],
        ], [
            'category.required' => 'Pilih kategori mitra.',
            'category.in' => 'Kategori tidak valid.',
            'brand.unique' => 'Mitra dengan nama, brand, dan kode ruangan yang sama sudah terdaftar.',
            'contract_end.after_or_equal' => 'Tanggal berakhir kontrak tidak boleh sebelum tanggal mulai.',
        ]);
    }
}