<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-2xl font-bold tracking-tight text-slate-800">Daftar Mitra</h2>
                <p class="mt-1 text-sm text-slate-500">
                    Dikelompokkan per PT. Satu PT bisa punya banyak brand dan gerai, masing-masing dengan masa kontraknya sendiri.
                </p>
            </div>

            @if (auth()->user()->isAdmin())
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('partners.import') }}"
                       class="inline-flex items-center justify-center rounded-xl border border-[#17365D] bg-white px-5 py-3 text-sm font-semibold text-[#17365D] shadow-sm transition hover:bg-slate-50">
                        Impor CSV (banyak sekaligus)
                    </a>
                    <a href="{{ route('partners.create') }}"
                       class="inline-flex items-center justify-center rounded-xl bg-[#17365D] px-5 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-[#28558A]">
                        + Tambah Mitra
                    </a>
                </div>
            @endif
        </div>
    </x-slot>

    <div class="space-y-6 lg:space-y-8">
        @include('partners._flash')

        {{-- Ringkasan status (juga berfungsi sebagai filter) --}}
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('partners.index', ['q' => $q ?: null]) }}"
               class="rounded-full px-4 py-1.5 text-sm font-semibold ring-1 ring-inset {{ $status ? 'bg-white text-slate-700 ring-slate-300' : 'bg-[#17365D] text-white ring-[#17365D]' }}">
                Semua
            </a>
            @foreach (\App\Models\Partner::STATUS_LABELS as $key => $label)
                <a href="{{ route('partners.index', ['status' => $key, 'q' => $q ?: null]) }}"
                   class="rounded-full px-4 py-1.5 text-sm font-semibold ring-1 ring-inset {{ $status === $key ? 'bg-[#17365D] text-white ring-[#17365D]' : \App\Models\Partner::STATUS_BADGES[$key] }}">
                    {{ $label }} ({{ $summary[$key] }})
                </a>
            @endforeach
        </div>

        <form method="GET" action="{{ route('partners.index') }}" class="flex gap-2">
            @if ($status)
                <input type="hidden" name="status" value="{{ $status }}">
            @endif
            <input type="text" name="q" value="{{ $q }}" placeholder="Cari mitra, brand, atau kode ruangan"
                   class="w-full max-w-md rounded-lg border-slate-300 text-sm shadow-sm focus:border-[#17365D] focus:ring-[#17365D]">
            <button class="rounded-lg bg-slate-800 px-4 py-2 text-sm font-semibold text-white">Cari</button>
        </form>

        <div class="space-y-4">
            @forelse ($companies as $company)
                @php
                    $outlets = $company->partners;
                    $brandCount = $outlets->pluck('brand')->map(fn ($b) => mb_strtolower($b))->unique()->count();
                @endphp
                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-slate-50 px-5 py-3">
                        <div>
                            <a href="{{ route('companies.show', $company) }}" class="text-base font-bold text-slate-800 hover:underline">
                                {{ $company->name }}
                            </a>
                            <p class="text-xs text-slate-500">{{ $brandCount }} brand · {{ $outlets->count() }} gerai</p>
                        </div>
                        <div class="flex gap-3 text-sm font-semibold">
                            <a href="{{ route('companies.show', $company) }}" class="text-[#17365D] hover:underline">Lihat PT</a>
                            @if (auth()->user()->isAdmin())
                                <a href="{{ route('partners.create', ['company' => $company->id]) }}" class="text-slate-600 hover:underline">+ Brand / gerai</a>
                            @endif
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-sm">
                            <thead class="text-left text-xs font-semibold uppercase tracking-wide text-slate-400">
                                <tr>
                                    <th class="px-5 py-2">Brand / Ruang</th>
                                    <th class="px-4 py-2">Terminal</th>
                                    <th class="px-4 py-2">Masa Kontrak</th>
                                    <th class="px-4 py-2">Status</th>
                                    <th class="px-4 py-2 text-center">Inspeksi</th>
                                    <th class="px-4 py-2"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($outlets as $partner)
                                    @php
                                        $key = $partner->statusKey();
                                        $dim = in_array($key, ['berakhir', 'nonaktif'], true);
                                    @endphp
                                    <tr class="{{ $dim ? 'bg-slate-50 text-slate-500' : 'text-slate-800' }}">
                                        <td class="px-5 py-3">
                                            <a href="{{ route('partners.show', $partner) }}" class="font-medium hover:underline">{{ $partner->brand }}</a>
                                            <span class="block text-xs text-slate-400">{{ $partner->room_code }} · {{ $partner->category }}</span>
                                        </td>
                                        <td class="px-4 py-3">{{ $partner->terminal }}</td>
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            {{ $partner->contract_start->format('d/m/Y') }} – {{ $partner->contract_end->format('d/m/Y') }}
                                            @if ($key === 'akan_berakhir')
                                                <span class="block text-xs text-yellow-700">Sisa {{ $partner->daysLeft() }} hari</span>
                                            @elseif ($key === 'berakhir')
                                                <span class="block text-xs text-red-600">Berakhir {{ abs($partner->daysLeft()) }} hari lalu</span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3">
                                            <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $partner->statusBadge() }}">
                                                {{ $partner->statusLabel() }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-3 text-center">{{ $partner->inspections_count }}</td>
                                        <td class="px-4 py-3 text-right whitespace-nowrap">
                                            <a href="{{ route('partners.show', $partner) }}" class="font-semibold text-[#17365D] hover:underline">
                                                {{ $dim ? 'Riwayat' : 'Detail' }}
                                            </a>
                                            @if (auth()->user()->isAdmin())
                                                <a href="{{ route('partners.edit', $partner) }}" class="ml-3 font-semibold text-slate-600 hover:underline">Ubah</a>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @empty
                <div class="rounded-2xl border border-slate-200 bg-white px-4 py-10 text-center text-slate-500 shadow-sm">
                    Belum ada mitra yang sesuai.
                </div>
            @endforelse
        </div>

        {{ $companies->links() }}
    </div>
</x-app-layout>
