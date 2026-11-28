<?php

namespace App\Http\Controllers;

use App\Models\ChecklistTemplateItem;
use App\Models\ChecklistTemplateRemoval;
use App\Models\Inspection;
use App\Models\InspectionActivityLog;
use App\Models\InspectionChecklistItem;
use App\Models\SecurityEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Hapus kriteria atau bagian (kategori) checklist, baik yang tambahan maupun yang standar. Hanya Admin.
 *
 *  - scope "inspection": hanya hilang dari inspeksi ini. Template dan inspeksi lain tidak berubah.
 *  - scope "template":   hilang dari template (tidak muncul di inspeksi BARU) dan dari inspeksi ini.
 *                        Inspeksi lain yang sudah dibuat tetap utuh sebagai riwayat.
 *
 * Kriteria/bagian standar (dari config) tidak benar-benar dihapus dari berkas: ia dicatat sebagai
 * "disembunyikan" sehingga bisa dipulihkan dari menu Usulan Checklist.
 */
class ChecklistAdditionController extends Controller
{
    public function destroyFromInspection(Request $request, Inspection $inspection, InspectionChecklistItem $item): RedirectResponse
    {
        abort_unless($item->inspection_id === $inspection->id, 404);

        $data = $request->validate([
            'scope' => ['required', Rule::in(['inspection', 'template'])],
        ]);

        $label = "{$item->code} ({$item->section_name})";
        $removedFromTemplate = false;

        DB::transaction(function () use ($data, $item, $inspection, $request, $label, &$removedFromTemplate) {
            if ($data['scope'] === 'template') {
                $removedFromTemplate = $this->removeFromTemplate($item->section_code, $item->code, $item->section_name, $item->criteria, $request);
            }

            $item->delete();

            app(InspectionController::class)->syncInspectionStatus($inspection);

            InspectionActivityLog::create([
                'inspection_id' => $inspection->id,
                'user_id' => $request->user()->id,
                'activity' => 'checklist_item_deleted',
                'description' => "Kriteria {$label} dihapus dari inspeksi ini" . ($removedFromTemplate ? ' dan dari template.' : '.'),
            ]);

            SecurityEvent::record(
                $removedFromTemplate ? 'checklist_template_deleted' : 'checklist_item_deleted',
                $request->user()->id,
                "Kriteria {$label} dihapus" . ($removedFromTemplate ? ' dari template dan inspeksi ' : ' dari inspeksi ') . $inspection->inspection_number . '.',
                $request
            );
        });

        return back()->with('success', $data['scope'] === 'template'
            ? 'Kriteria dihapus dari template dan inspeksi ini. Inspeksi baru tidak akan memuatnya lagi.'
            : 'Kriteria dihapus dari inspeksi ini saja. Inspeksi lain tidak terpengaruh.');
    }

    /** Hapus satu bagian (kategori) beserta seluruh kriterianya. */
    public function destroySectionFromInspection(Request $request, Inspection $inspection, string $section): RedirectResponse
    {
        $data = $request->validate([
            'scope' => ['required', Rule::in(['inspection', 'template'])],
        ]);

        $items = $inspection->checklistItems()->where('section_code', $section)->get();

        if ($items->isEmpty()) {
            return back()->with('error', 'Bagian itu tidak ditemukan pada inspeksi ini.');
        }

        $name = $items->first()->section_name;

        DB::transaction(function () use ($data, $items, $inspection, $request, $section, $name) {
            if ($data['scope'] === 'template') {
                $this->removeSectionFromTemplate($section, $name, $request);
            }

            InspectionChecklistItem::whereIn('id', $items->pluck('id'))->delete();

            app(InspectionController::class)->syncInspectionStatus($inspection);

            $suffix = $data['scope'] === 'template' ? ' dan dari template.' : '.';

            InspectionActivityLog::create([
                'inspection_id' => $inspection->id,
                'user_id' => $request->user()->id,
                'activity' => 'checklist_section_deleted',
                'description' => "Bagian {$section} ({$name}) beserta {$items->count()} kriteria dihapus dari inspeksi ini{$suffix}",
            ]);

            SecurityEvent::record(
                'checklist_section_deleted',
                $request->user()->id,
                "Bagian {$section} ({$name}) dihapus dari inspeksi {$inspection->inspection_number}{$suffix}",
                $request
            );
        });

        return back()->with('success', $data['scope'] === 'template'
            ? "Bagian {$name} dihapus dari template dan inspeksi ini. Inspeksi baru tidak akan memuatnya."
            : "Bagian {$name} dihapus dari inspeksi ini saja. Inspeksi lain tidak terpengaruh.");
    }

    /** Hapus kriteria tambahan dari template saja (dari halaman Usulan Checklist). */
    public function destroyTemplateItem(Request $request, ChecklistTemplateItem $item): RedirectResponse
    {
        $label = "{$item->code} ({$item->section_name})";
        $item->delete();

        SecurityEvent::record(
            'checklist_template_deleted',
            $request->user()->id,
            "Kriteria tambahan {$label} dihapus dari template.",
            $request
        );

        return back()->with('success', 'Kriteria tambahan dihapus dari template. Inspeksi yang sudah ada tetap memuatnya sebagai riwayat.');
    }

    /** Pulihkan kriteria/bagian standar yang disembunyikan. */
    public function restore(Request $request, ChecklistTemplateRemoval $removal): RedirectResponse
    {
        $label = $removal->label ?: $removal->section_code;
        $removal->delete();

        SecurityEvent::record(
            'checklist_restored',
            $request->user()->id,
            "{$label} dipulihkan ke template.",
            $request
        );

        return back()->with('success', 'Dipulihkan ke template. Muncul lagi di inspeksi baru.');
    }

    /** @return bool true bila template berubah */
    private function removeFromTemplate(string $sectionCode, ?string $code, string $sectionName, ?string $criteria, Request $request): bool
    {
        $deleted = ChecklistTemplateItem::where('section_code', $sectionCode)->where('code', $code)->delete() > 0;

        if ($deleted) {
            return true; // kriteria tambahan: dihapus dari tabel template
        }

        // Kriteria standar: dicatat sebagai disembunyikan (bisa dipulihkan).
        if ($code !== null && ! ChecklistTemplateRemoval::where('section_code', $sectionCode)->where('code', $code)->exists()) {
            ChecklistTemplateRemoval::create([
                'section_code' => $sectionCode,
                'code' => $code,
                'label' => "{$code} · {$sectionName}: " . \Illuminate\Support\Str::limit((string) $criteria, 120),
                'removed_by' => $request->user()->id,
            ]);
        }

        return true;
    }

    private function removeSectionFromTemplate(string $sectionCode, string $sectionName, Request $request): void
    {
        ChecklistTemplateItem::where('section_code', $sectionCode)->delete();

        if (! ChecklistTemplateRemoval::where('section_code', $sectionCode)->whereNull('code')->exists()) {
            ChecklistTemplateRemoval::create([
                'section_code' => $sectionCode,
                'code' => null,
                'label' => "Bagian {$sectionCode} · {$sectionName} (seluruhnya)",
                'removed_by' => $request->user()->id,
            ]);
        }
    }
}
