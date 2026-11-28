@php
    $input = 'w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-[#17365D] focus:ring-[#17365D]';
    $label = 'mb-2 block text-sm font-medium text-gray-700';
    $fmt = fn ($d) => $d ? $d->format('Y-m-d') : '';
@endphp

<div class="grid grid-cols-1 gap-5 p-6 md:grid-cols-2">
    <div>
        <label for="partner_name" class="{{ $label }}">Nama Mitra / PT <span class="text-red-500">*</span></label>
        <input type="text" id="partner_name" name="partner_name" required maxlength="255" list="company-list" autocomplete="off"
               value="{{ old('partner_name', $partner->partner_name) }}" class="{{ $input }}">
        <datalist id="company-list">
            @foreach (\App\Models\Company::orderBy('name')->pluck('name') as $companyName)
                <option value="{{ $companyName }}"></option>
            @endforeach
        </datalist>
        <p class="mt-1 text-xs text-gray-500">Pilih PT yang sudah ada agar brand baru masuk ke PT yang sama, atau ketik nama PT baru.</p>
    </div>

    <div>
        <label for="brand" class="{{ $label }}">Brand <span class="text-red-500">*</span></label>
        <input type="text" id="brand" name="brand" required maxlength="255"
               value="{{ old('brand', $partner->brand) }}" class="{{ $input }}">
    </div>

    <div>
        <label for="room_code" class="{{ $label }}">Kode Ruangan <span class="text-red-500">*</span></label>
        <input type="text" id="room_code" name="room_code" required maxlength="100"
               value="{{ old('room_code', $partner->room_code) }}" class="{{ $input }}">
    </div>

    <div>
        <label for="category" class="{{ $label }}">Kategori <span class="text-red-500">*</span></label>
        <select id="category" name="category" required class="{{ $input }}">
            <option value="">Pilih kategori</option>
            @foreach (\App\Models\Partner::CATEGORIES as $value => $meta)
                <option value="{{ $value }}" data-prefix="{{ $meta['prefix'] }}"
                    @selected(old('category', $partner->category) === $value)>
                    {{ $meta['label'] }} (kode {{ $meta['prefix'] }}-…)
                </option>
            @endforeach
        </select>
        <p class="mt-1 text-xs text-gray-500">Kode ruangan diawali singkatan kategori, misalnya FB-01-02 untuk F&amp;B.</p>
    </div>

    <div>
        <label for="terminal" class="{{ $label }}">Terminal <span class="text-red-500">*</span></label>
        <select id="terminal" name="terminal" required class="{{ $input }}">
            <option value="">Pilih terminal</option>
            @foreach (['International', 'Domestic'] as $t)
                <option value="{{ $t }}" @selected(old('terminal', $partner->terminal) === $t)>{{ $t }}</option>
            @endforeach
        </select>
    </div>

    <div>
        <label for="location" class="{{ $label }}">Lokasi Gerai <span class="text-red-500">*</span></label>
        <input type="text" id="location" name="location" required maxlength="255"
               value="{{ old('location', $partner->location) }}"
               placeholder="Contoh: Area keberangkatan, lantai 2" class="{{ $input }}">
    </div>

    <div>
        <label for="contract_start" class="{{ $label }}">Kontrak Mulai <span class="text-red-500">*</span></label>
        <input type="date" id="contract_start" name="contract_start" required
               value="{{ old('contract_start', $fmt($partner->contract_start)) }}" class="{{ $input }}">
    </div>

    <div>
        <label for="contract_end" class="{{ $label }}">Kontrak Berakhir <span class="text-red-500">*</span></label>
        <input type="date" id="contract_end" name="contract_end" required
               value="{{ old('contract_end', $fmt($partner->contract_end)) }}" class="{{ $input }}">
        <p class="mt-1 text-xs text-gray-500">
            Status mitra (aktif, akan berakhir, berakhir) dihitung otomatis dari dua tanggal ini.
            Untuk perpanjangan kontrak, cukup ubah tanggal berakhir.
        </p>
    </div>
</div>

<script>
    // Isi kategori otomatis dari awalan kode ruangan bila kategori belum dipilih.
    (function () {
        var room = document.getElementById('room_code');
        var cat = document.getElementById('category');
        if (!room || !cat) return;
        room.addEventListener('input', function () {
            if (cat.value !== '') return;
            var prefix = room.value.split('-')[0].trim().toUpperCase();
            Array.prototype.forEach.call(cat.options, function (o) {
                if (o.dataset.prefix && o.dataset.prefix === prefix) cat.value = o.value;
            });
        });
    })();
</script>
