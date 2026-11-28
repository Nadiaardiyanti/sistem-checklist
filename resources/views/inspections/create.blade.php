<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-xl font-semibold text-gray-800">
                Buat Inspeksi Gerai
            </h2>
            <p class="mt-1 text-sm text-gray-500">
                Pilih mitra dan bulan inspeksi. Identitas gerai terisi otomatis dari data mitra.
            </p>
        </div>
    </x-slot>

    @php
        $input = 'w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-[#17365D] focus:ring-[#17365D]';
        $label = 'mb-2 block text-sm font-medium text-gray-700';

        $partnerData = $partners->mapWithKeys(fn ($p) => [
            $p->id => [
                'partner_name' => $p->partner_name,
                'brand' => $p->brand,
                'room_code' => $p->room_code,
                'category' => $p->category ?: '-',
                'location' => $p->location,
                'terminal' => $p->terminal,
                'contract' => $p->contract_start->format('d/m/Y') . ' – ' . $p->contract_end->format('d/m/Y'),
                'status' => $p->statusLabel(),
                'done' => $inspected[$p->id] ?? null,
            ],
        ]);
    @endphp

    <div class="py-8">
        <div class="mx-auto max-w-5xl space-y-6 px-4 sm:px-6 lg:px-8">

            @if ($errors->any())
                <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700">
                    <p class="font-semibold">Periksa kembali data berikut:</p>
                    <ul class="mt-2 list-inside list-disc">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Pilih bulan: daftar mitra menyesuaikan masa kontrak pada bulan itu --}}
            <form method="GET" action="{{ route('inspections.create') }}"
                  class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
                <label for="period_select" class="{{ $label }}">Bulan Inspeksi</label>
                <select id="period_select" name="period" onchange="this.form.submit()" class="{{ $input }} md:max-w-xs">
                    @foreach ($periods as $value => $text)
                        <option value="{{ $value }}" @selected($period === $value)>{{ $text }}</option>
                    @endforeach
                </select>
                <noscript><button class="ml-2 rounded-lg bg-slate-800 px-3 py-2 text-sm text-white">Tampilkan</button></noscript>
                <p class="mt-2 text-xs text-gray-500">
                    Hanya mitra yang aktif (kontraknya mencakup bulan ini) yang muncul. Mitra yang kontraknya sudah berakhir hanya tersimpan sebagai riwayat.
                </p>
            </form>

            <form action="{{ route('inspections.store') }}" method="POST" class="space-y-6"
                  x-data="{ partners: @js($partnerData), selected: '{{ old('partner_id') }}' }">
                @csrf
                <input type="hidden" name="period" value="{{ $period }}">

                {{-- MITRA --}}
                <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-200 bg-[#17365D] px-6 py-4">
                        <h3 class="font-semibold text-white">1. Mitra</h3>
                        <p class="mt-1 text-sm text-blue-100">Pilih dari daftar mitra. Data gerai tidak perlu diketik ulang.</p>
                    </div>

                    <div class="space-y-5 p-6">
                        <div>
                            <label for="partner_id" class="{{ $label }}">Mitra <span class="text-red-500">*</span></label>
                            <select id="partner_id" name="partner_id" required x-model="selected" class="{{ $input }}">
                                <option value="">Pilih mitra</option>
                                @foreach ($partners as $p)
                                    <option value="{{ $p->id }}" @disabled(isset($inspected[$p->id]))>
                                        {{ $p->partner_name }} — {{ $p->brand }} ({{ $p->room_code }})
                                        @if (isset($inspected[$p->id])) · sudah diinspeksi @endif
                                    </option>
                                @endforeach
                            </select>

                            @if ($partners->isEmpty())
                                <p class="mt-2 text-sm text-red-600">
                                    Belum ada mitra aktif pada bulan ini.
                                    @if (auth()->user()->isAdmin())
                                        <a href="{{ route('partners.create') }}" class="font-semibold underline">Tambah mitra</a>.
                                    @else
                                        Minta Admin menambahkan mitra.
                                    @endif
                                </p>
                            @endif
                        </div>

                        {{-- Pratinjau identitas gerai (hanya baca) --}}
                        <div x-show="selected && partners[selected]" x-cloak
                             class="grid gap-4 rounded-lg bg-slate-50 p-4 text-sm md:grid-cols-2">
                            <div><span class="text-slate-500">Nama Mitra</span><p class="font-medium" x-text="partners[selected]?.partner_name"></p></div>
                            <div><span class="text-slate-500">Brand</span><p class="font-medium" x-text="partners[selected]?.brand"></p></div>
                            <div><span class="text-slate-500">Kode Ruangan</span><p class="font-medium" x-text="partners[selected]?.room_code"></p></div>
                            <div><span class="text-slate-500">Kategori</span><p class="font-medium" x-text="partners[selected]?.category"></p></div>
                            <div><span class="text-slate-500">Terminal</span><p class="font-medium" x-text="partners[selected]?.terminal"></p></div>
                            <div><span class="text-slate-500">Lokasi</span><p class="font-medium" x-text="partners[selected]?.location"></p></div>
                            <div class="md:col-span-2">
                                <span class="text-slate-500">Masa kontrak</span>
                                <p class="font-medium">
                                    <span x-text="partners[selected]?.contract"></span>
                                    (<span x-text="partners[selected]?.status"></span>)
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- INFORMASI INSPEKSI --}}
                <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-200 bg-[#17365D] px-6 py-4">
                        <h3 class="font-semibold text-white">2. Informasi Inspeksi</h3>
                        <p class="mt-1 text-sm text-blue-100">Checklist 10 bagian akan terbentuk otomatis. Tinggal dinilai.</p>
                    </div>

                    <div class="grid grid-cols-1 gap-5 p-6 md:grid-cols-2">
                        <div>
                            <label for="inspection_type" class="{{ $label }}">Jenis Inspeksi <span class="text-red-500">*</span></label>
                            <input type="text" id="inspection_type" name="inspection_type" required maxlength="100"
                                   value="{{ old('inspection_type', 'Inspeksi Rutin Bulanan') }}" class="{{ $input }}">
                        </div>

                        <div>
                            <label class="{{ $label }}">Bulan Inspeksi</label>
                            <input type="text" value="{{ $periods[$period] }}" readonly
                                   class="w-full rounded-lg border-gray-300 bg-gray-100 text-sm text-gray-600 shadow-sm">
                        </div>

                        <div>
                            <label class="{{ $label }}">Tanggal Inspeksi</label>
                            <input type="text" value="{{ now()->format('d/m/Y') }}" readonly
                                   class="w-full rounded-lg border-gray-300 bg-gray-100 text-sm text-gray-600 shadow-sm">
                        </div>

                        <div>
                            <label class="{{ $label }}">Waktu Inspeksi</label>
                            <input type="text" value="{{ now()->format('H:i') }}" readonly
                                   class="w-full rounded-lg border-gray-300 bg-gray-100 text-sm text-gray-600 shadow-sm">
                        </div>

                        <div>
                            <label for="inspector_name" class="{{ $label }}">Nama Inspektor <span class="text-red-500">*</span></label>
                            <input type="text" id="inspector_name" name="inspector_name" required maxlength="255"
                                   value="{{ old('inspector_name', auth()->user()->name) }}" class="{{ $input }}">
                            <p class="mt-1 text-xs text-gray-500">Terisi dari akun Anda. Ubah bila perlu.</p>
                        </div>

                        <div>
                            <label for="inspector_position" class="{{ $label }}">Jabatan Petugas</label>
                            <input type="text" id="inspector_position" name="inspector_position" maxlength="255"
                                   value="{{ old('inspector_position') }}" class="{{ $input }}">
                        </div>

                        <div class="md:col-span-2">
                            <label for="notes" class="{{ $label }}">Catatan Umum</label>
                            <textarea id="notes" name="notes" rows="3" class="{{ $input }}">{{ old('notes') }}</textarea>
                        </div>
                    </div>
                </div>

                <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <a href="{{ route('inspections.index') }}"
                       class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-5 py-2.5 text-sm font-semibold text-gray-700 transition hover:bg-gray-50">
                        Batal
                    </a>

                    <button type="submit"
                            class="inline-flex items-center justify-center rounded-lg bg-[#17365D] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#102844] focus:outline-none focus:ring-2 focus:ring-[#17365D] focus:ring-offset-2">
                        Mulai Inspeksi
                    </button>
                </div>

                <p class="text-right text-xs text-gray-500"><span class="text-red-500">*</span> Wajib diisi</p>
            </form>
        </div>
    </div>
</x-app-layout>
