<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-2xl font-bold tracking-tight text-slate-800">Rekap Inspeksi Bulanan</h2>
            <p class="mt-1 text-sm text-slate-500">
                Satu mitra diinspeksi satu kali setiap bulan. Mitra yang kontraknya mencakup bulan ini ditampilkan di bawah.
            </p>
        </div>
    </x-slot>

    @php
        $total = $partners->count();
        $pct = $total > 0 ? (int) round($done / $total * 100) : 0;
    @endphp

    <div class="space-y-6 lg:space-y-8">
        @if (session('success'))
            <div role="status" class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('success') }}</div>
        @endif

        @include('inspections._recap_tabs')

        <form method="GET" action="{{ route('inspections.monthly') }}" class="flex flex-wrap items-center gap-3">
            <label for="period" class="text-sm font-medium text-slate-700">Bulan</label>
            <select id="period" name="period" onchange="this.form.submit()"
                    class="rounded-lg border-slate-300 text-sm shadow-sm focus:border-[#17365D] focus:ring-[#17365D]">
                @foreach ($periods as $value => $text)
                    <option value="{{ $value }}" @selected($period === $value)>{{ $text }}</option>
                @endforeach
            </select>
        </form>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="mb-3 flex items-center justify-between">
                <p class="text-sm text-slate-600">{{ $done }} dari {{ $total }} mitra sudah diinspeksi.</p>
                <span class="text-lg font-bold text-[#17365D]">{{ $pct }}%</span>
            </div>
            <div class="h-3 overflow-hidden rounded-full bg-slate-100">
                <div class="h-full rounded-full bg-[#17365D]" style="width: {{ $pct }}%"></div>
            </div>
        </section>

        <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Mitra</th>
                        <th class="px-4 py-3">Brand / Ruang</th>
                        <th class="px-4 py-3">Status Kontrak</th>
                        <th class="px-4 py-3">Inspeksi</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($partners as $partner)
                        @php $inspection = $inspections->get($partner->id); @endphp
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800">{{ $partner->partner_name }}</td>
                            <td class="px-4 py-3">
                                {{ $partner->brand }}
                                <span class="block text-xs text-slate-400">{{ $partner->room_code }}</span>
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $partner->statusBadge() }}">
                                    {{ $partner->statusLabel() }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                @if ($inspection)
                                    <span class="inline-flex rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-semibold text-green-800">
                                        {{ $inspection->status === 'completed' ? 'Selesai' : 'Draft' }}
                                    </span>
                                @else
                                    <span class="inline-flex rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-semibold text-red-800">Belum diinspeksi</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if ($inspection)
                                    <a href="{{ route('inspections.show', $inspection) }}" class="font-semibold text-[#17365D] hover:underline">Buka</a>
                                @else
                                    <a href="{{ route('inspections.create', ['period' => $period]) }}" class="font-semibold text-[#17365D] hover:underline">Mulai</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500">Belum ada mitra aktif pada bulan ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
