<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-2xl font-bold tracking-tight text-slate-800">
                    {{ $partner->partner_name }} — {{ $partner->brand }}
                </h2>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $partner->room_code }} · {{ $partner->terminal }} · {{ $partner->location }}
                </p>
            </div>

            <div class="flex gap-4 text-sm font-semibold">
                <a href="{{ route('companies.show', $partner->company_id) }}" class="text-[#17365D] hover:underline">Lihat semua brand PT ini</a>
                <a href="{{ route('partners.index') }}" class="text-slate-600 hover:underline">← Daftar Mitra</a>
            </div>
        </div>
    </x-slot>

    @php
        $key = $partner->statusKey();
    @endphp

    <div class="space-y-6 lg:space-y-8">
        @include('partners._flash')

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-center gap-3">
                <span class="inline-flex rounded-full px-3 py-1 text-sm font-semibold ring-1 ring-inset {{ $partner->statusBadge() }}">
                    {{ $partner->statusLabel() }}
                </span>
                <span class="text-sm text-slate-700">
                    Kontrak {{ $partner->contract_start->format('d/m/Y') }} – {{ $partner->contract_end->format('d/m/Y') }}
                </span>
                @if ($key === 'akan_berakhir')
                    <span class="text-sm text-yellow-700">Sisa {{ $partner->daysLeft() }} hari</span>
                @elseif ($key === 'berakhir')
                    <span class="text-sm text-red-600">Berakhir {{ abs($partner->daysLeft()) }} hari lalu. Hanya sebagai riwayat, tidak bisa diinspeksi lagi.</span>
                @elseif ($key === 'nonaktif')
                    <span class="text-sm text-slate-600">Dinonaktifkan {{ $partner->archived_at->format('d/m/Y') }}. Tidak muncul di pilihan inspeksi.</span>
                @endif
            </div>

            @if (auth()->user()->isAdmin())
                <div class="mt-5 flex flex-wrap gap-3 border-t border-slate-100 pt-5">
                    <a href="{{ route('partners.edit', $partner) }}"
                       class="rounded-lg bg-[#17365D] px-4 py-2 text-sm font-semibold text-white hover:bg-[#28558A]">
                        Ubah / Perpanjang Kontrak
                    </a>

                    @if ($partner->isArchived())
                        <form method="POST" action="{{ route('partners.restore', $partner) }}">
                            @csrf @method('PATCH')
                            <button class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                                Aktifkan Kembali
                            </button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('partners.archive', $partner) }}"
                              onsubmit="return confirm('Nonaktifkan mitra ini? Riwayat inspeksinya tetap tersimpan.')">
                            @csrf @method('PATCH')
                            <button class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                                Nonaktifkan
                            </button>
                        </form>
                    @endif

                    @if ($partner->canBeDeleted())
                        <form method="POST" action="{{ route('partners.destroy', $partner) }}"
                              onsubmit="return confirm('Hapus permanen mitra ini? Tindakan ini tidak bisa dibatalkan.')">
                            @csrf @method('DELETE')
                            <button class="rounded-lg border border-rose-300 px-4 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">
                                Hapus Permanen
                            </button>
                        </form>
                    @else
                        <p class="self-center text-xs text-slate-500">
                            Tidak bisa dihapus permanen karena sudah punya riwayat inspeksi. Gunakan Nonaktifkan.
                        </p>
                    @endif
                </div>
            @endif
        </section>

        {{-- Status inspeksi 12 bulan, menyesuaikan masa kontrak --}}
        @php
            $year = (int) request('year', now()->year);
            $firstYear = $partner->contract_start->year;
            $lastYear = $partner->contract_end->year;
            $year = max($firstYear, min($lastYear, $year));

            $byPeriod = $partner->inspections()->where('period', 'like', $year . '-%')->get()->keyBy('period');
            $months = $partner->monthStates($year, $byPeriod->all());
        @endphp

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h3 class="text-base font-bold text-slate-800">Inspeksi per Bulan, {{ $year }}</h3>

                @if ($lastYear > $firstYear)
                    <div class="flex gap-2">
                        @foreach (range($firstYear, $lastYear) as $y)
                            <a href="{{ route('partners.show', ['partner' => $partner, 'year' => $y]) }}"
                               class="rounded-full px-3 py-1 text-xs font-semibold ring-1 ring-inset {{ $y === $year ? 'bg-[#17365D] text-white ring-[#17365D]' : 'bg-white text-slate-700 ring-slate-300' }}">{{ $y }}</a>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="mt-4 grid grid-cols-4 gap-3 sm:grid-cols-6 lg:grid-cols-12">
                @foreach ($months as $m)
                    <div class="text-center">
                        <p class="mb-1 text-xs font-semibold text-slate-500">{{ $m['name'] }}</p>
                        @include('inspections._month_cell', ['m' => $m, 'partner' => $partner, 'inspection' => $byPeriod->get($m['period'])])
                    </div>
                @endforeach
            </div>

            <div class="mt-4">@include('inspections._month_legend')</div>
        </section>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-6 py-4">
                <h3 class="text-base font-bold text-slate-800">Riwayat Inspeksi</h3>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Bulan</th>
                            <th class="px-4 py-3">Nomor</th>
                            <th class="px-4 py-3">Inspektor</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($inspections as $inspection)
                            <tr>
                                <td class="px-4 py-3">{{ $inspection->period ?? '-' }}</td>
                                <td class="px-4 py-3">{{ $inspection->inspection_number }}</td>
                                <td class="px-4 py-3">{{ $inspection->inspector_name }}</td>
                                <td class="px-4 py-3">{{ $inspection->status === 'completed' ? 'Selesai' : 'Draft' }}</td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route('inspections.show', $inspection) }}"
                                       class="font-semibold text-[#17365D] hover:underline">Buka</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-8 text-center text-slate-500">
                                    Belum ada inspeksi untuk mitra ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="px-4 py-3">{{ $inspections->links() }}</div>
        </section>
    </div>
</x-app-layout>
