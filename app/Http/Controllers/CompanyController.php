<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Inspection;
use App\Models\Partner;
use App\Models\SecurityEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Halaman PT: brand dan gerai-gerainya, rekap inspeksi 12 bulan. */
class CompanyController extends Controller
{
    public function show(Request $request, Company $company): View
    {
        $partners = $company->partners()
            ->orderBy('brand')
            ->orderBy('room_code')
            ->get();

        $year = (int) $request->query('year', now()->year);
        $year = max(now()->year - 3, min(now()->year + 1, $year));

        $inspections = Inspection::whereIn('partner_id', $partners->pluck('id'))
            ->where('period', 'like', $year . '-%')
            ->get()
            ->groupBy('partner_id')
            ->map(fn ($rows) => $rows->keyBy('period'));

        $rows = $partners->map(function (Partner $partner) use ($inspections, $year) {
            $done = $inspections->get($partner->id, collect());

            return [
                'partner' => $partner,
                'months' => $partner->monthStates($year, $done->all()),
                'inspections' => $done,
            ];
        });

        $summary = [
            'brands' => $partners->pluck('brand')->map(fn ($b) => mb_strtolower($b))->unique()->count(),
            'outlets' => $partners->count(),
            'status' => $partners->groupBy(fn (Partner $p) => $p->statusKey())->map->count(),
        ];

        return view('companies.show', compact('company', 'partners', 'rows', 'year', 'summary'));
    }

    public function update(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('companies', 'name')->ignore($company->id)],
        ], [
            'name.unique' => 'Nama PT itu sudah dipakai PT lain.',
        ]);

        $old = $company->name;
        $company->update(['name' => trim($data['name'])]);

        SecurityEvent::record(
            'partner_updated',
            $request->user()->id,
            "Nama PT diubah dari {$old} menjadi {$company->name}.",
            $request
        );

        return back()->with('success', 'Nama PT diperbarui pada semua gerainya. Riwayat inspeksi lama tidak berubah.');
    }
}
