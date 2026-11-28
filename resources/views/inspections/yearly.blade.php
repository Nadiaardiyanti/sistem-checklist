<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-2xl font-bold tracking-tight text-slate-800">Rekap Inspeksi Tahunan</h2>
            <p class="mt-1 text-sm text-slate-500">
                Status inspeksi 12 bulan untuk setiap mitra, menyesuaikan masa kontraknya. Bulan di luar kontrak tidak dihitung.
            </p>
        </div>
    </x-slot>

    <div class="space-y-6 lg:space-y-8">
        @include('inspections._recap_tabs')

        <form method="GET" action="{{ route('inspections.yearly') }}" class="flex flex-wrap items-center gap-3">
            <label for="year" class="text-sm font-medium text-slate-700">Tahun</label>
            <select id="year" name="year" onchange="this.form.submit()"
                    class="rounded-lg border-slate-300 text-sm shadow-sm focus:border-[#17365D] focus:ring-[#17365D]">
                @foreach ($years as $value)
                    <option value="{{ $value }}" @selected($year === $value)>{{ $value }}</option>
                @endforeach
            </select>
        </form>

        @include('inspections._month_legend')

        <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="sticky left-0 bg-slate-50 px-4 py-3">Mitra</th>
                        @foreach (\App\Support\Period::SHORT as $name)
                            <th class="px-1 py-3 text-center">{{ $name }}</th>
                        @endforeach
                        <th class="px-4 py-3 text-center">Selesai</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($rows as $row)
                        @php $partner = $row['partner']; @endphp
                        <tr>
                            <td class="sticky left-0 whitespace-nowrap bg-white px-4 py-2">
                                <a href="{{ route('partners.show', ['partner' => $partner, 'year' => $year]) }}"
                                   class="font-medium text-slate-800 hover:underline">{{ $partner->brand }}</a>
                                <span class="block text-xs text-slate-400">{{ $partner->room_code }} · {{ $partner->partner_name }}</span>
                            </td>
                            @foreach ($row['months'] as $m)
                                <td class="px-1 py-2 text-center">
                                    @include('inspections._month_cell', [
                                        'm' => $m,
                                        'partner' => $partner,
                                        'inspection' => $row['inspections']->get($m['period']),
                                    ])
                                </td>
                            @endforeach
                            <td class="whitespace-nowrap px-4 py-2 text-center font-semibold {{ $row['due'] > 0 && $row['done'] === $row['due'] ? 'text-green-700' : 'text-slate-700' }}">
                                {{ $row['done'] }}/{{ $row['due'] }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="14" class="px-4 py-10 text-center text-slate-500">
                                Belum ada mitra dengan kontrak pada tahun {{ $year }}.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
