<?php

namespace App\Http\Controllers;

use App\Models\ChecklistProposal;
use App\Models\ChecklistTemplateItem;
use App\Models\ChecklistTemplateRemoval;
use App\Models\Inspection;
use App\Models\InspectionActivityLog;
use App\Models\InspectionChecklistItem;
use App\Models\SecurityEvent;
use App\Services\ChecklistTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Penambahan kriteria atau bagian checklist harus lewat persetujuan Admin.
 * Inspector hanya mengusulkan; Admin menyetujui atau menolak. Usulan yang
 * disetujui masuk ke template sehingga berlaku untuk inspeksi berikutnya.
 */
class ChecklistProposalController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(ChecklistProposal::STATUS_LABELS))],
        ]);

        $proposals = ChecklistProposal::query()
            ->with(['proposer', 'decider', 'inspection'])
            // Inspector hanya melihat usulannya sendiri; Admin melihat semua.
            ->when(! $user->isAdmin(), fn ($q) => $q->where('proposed_by', $user->id))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->orderByRaw("status = 'menunggu' DESC")
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $pending = ChecklistProposal::where('status', ChecklistProposal::STATUS_MENUNGGU)
            ->when(! $user->isAdmin(), fn ($q) => $q->where('proposed_by', $user->id))
            ->count();

        return view('checklist-proposals.index', [
            'proposals' => $proposals,
            'pending' => $pending,
            'removals' => $user->isAdmin() ? ChecklistTemplateRemoval::latest('id')->get() : collect(),
            'templateItems' => $user->isAdmin()
                ? ChecklistTemplateItem::orderBy('section_code')->orderBy('id')->get()
                : collect(),
            'status' => $filters['status'] ?? null,
        ]);
    }

    /** Inspector (atau Admin) mengusulkan tambahan checklist dari halaman inspeksi. */
    public function store(Request $request, Inspection $inspection): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'type' => ['required', Rule::in([
                ChecklistProposal::TYPE_CRITERIA,
                ChecklistProposal::TYPE_SECTION,
            ])],
            'section_code' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9]+$/'],
            'section_name' => ['nullable', 'string', 'max:255'],
            'criteria' => ['required', 'string', 'max:2000'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $code = strtoupper($data['section_code']);
        // Bagian baru tidak boleh memakai kode bagian yang pernah ada (walau disembunyikan).
        $existing = ChecklistTemplate::section($code, $data['type'] === ChecklistProposal::TYPE_SECTION);

        if ($data['type'] === ChecklistProposal::TYPE_CRITERIA) {
            if (! $existing) {
                return back()->withInput()->withErrors([
                    'section_code' => 'Bagian checklist tidak ditemukan.',
                ]);
            }

            $sectionName = $existing['name'];
        } else {
            if ($existing) {
                return back()->withInput()->withErrors([
                    'section_code' => "Kode bagian {$code} sudah dipakai. Gunakan kode lain.",
                ]);
            }

            if (blank($data['section_name'])) {
                return back()->withInput()->withErrors([
                    'section_name' => 'Nama bagian wajib diisi untuk usulan bagian baru.',
                ]);
            }

            $pendingSameCode = ChecklistProposal::where('type', ChecklistProposal::TYPE_SECTION)
                ->where('status', ChecklistProposal::STATUS_MENUNGGU)
                ->where('section_code', $code)
                ->exists();

            if ($pendingSameCode) {
                return back()->withInput()->withErrors([
                    'section_code' => "Sudah ada usulan bagian {$code} yang menunggu keputusan.",
                ]);
            }

            $sectionName = mb_strtoupper(trim($data['section_name']));
        }

        $duplicate = ChecklistProposal::where('status', ChecklistProposal::STATUS_MENUNGGU)
            ->where('section_code', $code)
            ->where('criteria', trim($data['criteria']))
            ->exists();

        if ($duplicate) {
            return back()->withInput()->withErrors([
                'criteria' => 'Usulan dengan kriteria yang sama masih menunggu keputusan.',
            ]);
        }

        $proposal = ChecklistProposal::create([
            'type' => $data['type'],
            'section_code' => $code,
            'section_name' => $sectionName,
            'criteria' => trim($data['criteria']),
            'reason' => $data['reason'] ?? null,
            'status' => ChecklistProposal::STATUS_MENUNGGU,
            'inspection_id' => $inspection->id,
            'proposed_by' => $user->id,
        ]);

        InspectionActivityLog::create([
            'inspection_id' => $inspection->id,
            'user_id' => $user->id,
            'activity' => 'checklist_proposed',
            'description' => 'Mengusulkan tambahan checklist pada bagian ' . $sectionName . ' (menunggu persetujuan Admin).',
        ]);

        // Admin adalah pihak yang menyetujui, jadi usulannya langsung diproses.
        if ($user->isAdmin()) {
            $this->apply($proposal, $request, 'Usulan dibuat dan disetujui oleh Admin.');

            return redirect()
                ->route('inspections.show', $inspection)
                ->with('success', 'Kriteria checklist ditambahkan ke template dan inspeksi ini.');
        }

        return redirect()
            ->route('inspections.show', $inspection)
            ->with('success', 'Usulan terkirim dan menunggu persetujuan Admin. Checklist baru muncul setelah disetujui.');
    }

    public function approve(Request $request, ChecklistProposal $proposal): RedirectResponse
    {
        $data = $request->validate([
            'decision_note' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! $proposal->isPending()) {
            return back()->with('error', 'Usulan ini sudah diputuskan sebelumnya.');
        }

        $this->apply($proposal, $request, $data['decision_note'] ?? null);

        return back()->with('success', 'Usulan disetujui dan ditambahkan ke template checklist.');
    }

    public function reject(Request $request, ChecklistProposal $proposal): RedirectResponse
    {
        $data = $request->validate([
            'decision_note' => ['required', 'string', 'max:1000'],
        ], [
            'decision_note.required' => 'Alasan penolakan wajib diisi.',
        ]);

        if (! $proposal->isPending()) {
            return back()->with('error', 'Usulan ini sudah diputuskan sebelumnya.');
        }

        $proposal->update([
            'status' => ChecklistProposal::STATUS_DITOLAK,
            'decided_by' => $request->user()->id,
            'decided_at' => now(),
            'decision_note' => $data['decision_note'],
        ]);

        SecurityEvent::record(
            'checklist_rejected',
            $request->user()->id,
            "Usulan checklist bagian {$proposal->section_code} ditolak.",
            $request
        );

        if ($proposal->inspection_id) {
            InspectionActivityLog::create([
                'inspection_id' => $proposal->inspection_id,
                'user_id' => $request->user()->id,
                'activity' => 'checklist_rejected',
                'description' => 'Usulan checklist bagian ' . $proposal->section_name . ' ditolak Admin.',
            ]);
        }

        return back()->with('success', 'Usulan ditolak.');
    }

    /**
     * Masukkan usulan ke template, dan ke inspeksi asal usulan agar Inspector
     * bisa langsung menilainya.
     */
    private function apply(ChecklistProposal $proposal, Request $request, ?string $note): void
    {
        DB::transaction(function () use ($proposal, $request, $note) {
            $proposal = ChecklistProposal::lockForUpdate()->findOrFail($proposal->id);

            if (! $proposal->isPending()) {
                return;
            }

            $existing = ChecklistTemplate::section($proposal->section_code);
            $sectionName = $existing['name'] ?? $proposal->section_name;
            $code = ChecklistTemplate::nextItemCode($proposal->section_code);
            $order = count($existing['items'] ?? []) + 1;

            ChecklistTemplateItem::create([
                'section_code' => $proposal->section_code,
                'section_name' => $sectionName,
                'code' => $code,
                'criteria' => $proposal->criteria,
                'sort_order' => $order,
            ]);

            $inspection = $proposal->inspection_id
                ? Inspection::find($proposal->inspection_id)
                : null;

            if ($inspection) {
                $last = InspectionChecklistItem::where('inspection_id', $inspection->id)
                    ->where('section_code', $proposal->section_code)
                    ->max('sort_order');

                InspectionChecklistItem::create([
                    'inspection_id' => $inspection->id,
                    'section_code' => $proposal->section_code,
                    'section_name' => $sectionName,
                    'code' => $code,
                    'criteria' => $proposal->criteria,
                    'status' => null,
                    'notes' => null,
                    // Sudah menjadi bagian template, bukan kriteria khusus.
                    'is_custom' => false,
                    'is_addition' => true,
                    'sort_order' => ($last ?? 0) + 1,
                ]);

                // Kriteria baru belum dinilai, jadi status inspeksi diperiksa ulang.
                app(InspectionController::class)->syncInspectionStatus($inspection);

                InspectionActivityLog::create([
                    'inspection_id' => $inspection->id,
                    'user_id' => $request->user()->id,
                    'activity' => 'checklist_approved',
                    'description' => "Usulan checklist {$code} ({$sectionName}) disetujui dan ditambahkan.",
                ]);
            }

            $proposal->update([
                'status' => ChecklistProposal::STATUS_DISETUJUI,
                'decided_by' => $request->user()->id,
                'decided_at' => now(),
                'decision_note' => $note,
            ]);

            SecurityEvent::record(
                'checklist_approved',
                $request->user()->id,
                "Usulan checklist {$code} pada bagian {$sectionName} disetujui.",
                $request
            );
        });
    }
}
