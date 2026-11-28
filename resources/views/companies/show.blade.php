<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-2xl font-bold tracking-tight text-slate-800">{{ $company->name }}</h2>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $summary['brands'] }} brand · {{ $summary['outlets'] }} gerai
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-3 text-sm font-semibold">
                @if (auth()->user()->isAdmin())
                    <a href="{{ route('partners.create', ['company' => $company->id]) }}"
                       class="rounded-xl bg-[#17365D] px-4 py-2 text-white shadow-sm hover:bg-[#28558A]">+ Tambah brand / gerai</a>
                @endif
                <a href="{{ route('partners.index') }}" class="text-slate-600 hover:underline">← Daftar Mitra</a>
            </div>
        </div>
    </x-slot>

    <div class="space-y-6 lg:space-y-8">
        @include('partners._flash')

        {{-- Ringkasan status gerai --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap gap-2">
                @foreach (\App\Models\Partner::STATUS_LABELS as $key => $label)
                    @if (($summary['status'][$key] ?? 0) > 0)
                        <span class="inline-flex rounded-full px-3 py-1 text-sm font-semibold ring-1 ring-inset {{ \App\Models\Partner::STATUS_BADGES[$key] }}">
                            {{ $label }}: {{ $summary['status'][$key] }}
                        </span>
                    @endif
                @endforeach
            </div>

            @if (auth()->user()->isAdmin())
                <form method="POST" action="{{ route('companies.update', $company) }}" class="mt-5 flex flex-wrap items-end gap-3 border-t border-slate-100 pt-5">
                    @csrf @method('PATCH')
                    <div class="w-full max-w-md">
                        <label for="name" class="mb-1 block text-xs font-medium text-slate-500">Ubah nama PT (berlaku untuk semua gerainya)</label>
                        <input type="text" id="name" name="name" required maxlength="255" value="{{ old('name', $company->name) }}"
                               class="w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-[#17365D] focus:ring-[#17365D]">
                        @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <button class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Simpan nama</button>
                </form>
            @endif
        </section>

        {{-- Brand dan gerai --}}
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-6 py-4">
                <h3 class="text-base font-bold text-slate-800">Brand dan Gerai</h3>
            </div>

            <div class="divide-y divide-slate-100">
                @foreach ($partners->groupBy(fn ($p) => mb_strtolower($p->brand)) as $outlets)
                    <div class="px-6 py-4">
                        <p class="font-semibold text-slate-800">{{ $outlets->first()->brand }}
                            <span class="text-xs font-normal text-slate-400">({{ $outlets->count() }} gerai)</span>
                        </p>

                        <ul class="mt-2 space-y-2">
                            @foreach ($outlets as $partner)
                                <li class="flex flex-wrap items-center justify-between gap-2 text-sm">
                                    <span class="text-slate-700">
                                        <a href="{{ route('partners.show', $partner) }}" class="font-medium hover:underline">{{ $partner->room_code }}</a>
                                        · {{ $partner->category }} · {{ $partner->terminal }} · {{ $partner->location }}
                                    </span>
                                    <span class="flex items-center gap-3">
                                        <span class="text-xs text-slate-500">{{ $partner->contract_start->format('d/m/Y') }} – {{ $partner->contract_end->format('d/m/Y') }}</span>
                                        <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $partner->statusBadge() }}">{{ $partner->statusLabel() }}</span>
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Rekap inspeksi 12 bulan seluruh gerai --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h3 class="text-base font-bold text-slate-800">Inspeksi per Bulan, {{ $year }}</h3>
                <div class="flex gap-2">
                    @foreach (range(now()->year - 1, now()->year + 1) as $y)
                        <a href="{{ route('companies.show', ['company' => $company, 'year' => $y]) }}"
                           class="rounded-full px-3 py-1 text-xs font-semibold ring-1 ring-inset {{ $y === $year ? 'bg-[#17365D] text-white ring-[#17365D]' : 'bg-white text-slate-700 ring-slate-300' }}">{{ $y }}</a>
                    @endforeach
                </div>
            </div>

            <div class="mt-4 overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="text-left text-xs font-semibold text-slate-500">
                        <tr>
                            <th class="py-2 pr-4">Gerai</th>
                            @foreach (\App\Support\Period::SHORT as $label)
                                <th class="px-1 py-2 text-center">{{ $label }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($rows as $row)
                            <tr>
                                <td class="py-2 pr-4">
                                    <a href="{{ route('partners.show', $row['partner']) }}" class="font-medium text-slate-800 hover:underline">{{ $row['partner']->brand }}</a>
                                    <span class="block text-xs text-slate-400">{{ $row['partner']->room_code }}</span>
                                </td>
                                @foreach ($row['months'] as $m)
                                    <td class="px-1 py-2 text-center">
                                        @include('inspections._month_cell', ['m' => $m, 'partner' => $row['partner'], 'inspection' => $row['inspections']->get($m['period'])])
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">@include('inspections._month_legend')</div>
        </section>
    </div>
</x-app-layout>
