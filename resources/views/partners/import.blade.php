<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-2xl font-bold tracking-tight text-slate-800">Impor Mitra dari CSV</h2>
            <p class="mt-1 text-sm text-slate-500">
                Masukkan banyak mitra sekaligus dari berkas Excel yang disimpan sebagai CSV.
            </p>
        </div>
    </x-slot>

    <div class="mx-auto max-w-4xl space-y-6">
        @include('partners._flash')

        @if (session('import_errors'))
            <div role="alert" class="rounded-2xl border border-rose-200 bg-rose-50 p-5 text-sm text-rose-800">
                <p class="font-semibold">Tidak ada data yang disimpan. Perbaiki baris berikut lalu unggah ulang:</p>
                <ul class="mt-2 list-inside list-disc space-y-1">
                    @foreach (array_slice(session('import_errors'), 0, 50) as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
                @if (count(session('import_errors')) > 50)
                    <p class="mt-2">… dan {{ count(session('import_errors')) - 50 }} kesalahan lainnya.</p>
                @endif
            </div>
        @endif

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h3 class="text-base font-bold text-slate-800">Langkah-langkah</h3>
            <ol class="mt-3 list-inside list-decimal space-y-2 text-sm text-slate-700">
                <li>
                    Unduh templat:
                    <a href="{{ route('partners.import.template') }}" class="font-semibold text-[#17365D] underline">templat-mitra.csv</a>
                    lalu buka di Excel.
                </li>
                <li>Isi satu mitra per baris. Jangan ubah judul kolom (kolom Kategori boleh dikosongkan jika kode ruangan berawalan FB, DF, RT, SV, LO, atau UM).</li>
                <li>Simpan sebagai <strong>CSV (Comma delimited)</strong> atau <strong>CSV UTF-8</strong>.</li>
                <li>Unggah berkas di bawah. Maksimal {{ $maxRows }} baris dan 1 MB per impor.</li>
            </ol>

            <div class="mt-4 overflow-x-auto rounded-lg bg-slate-50 p-4 text-xs text-slate-700">
                <table class="min-w-full">
                    <thead class="text-left font-semibold">
                        <tr>
                            <th class="pr-4">Kolom</th>
                            <th class="pr-4">Isi</th>
                        </tr>
                    </thead>
                    <tbody class="align-top">
                        <tr><td class="pr-4 font-medium">Nama Mitra, Brand, Kode Ruangan, Lokasi</td><td>Teks bebas (wajib)</td></tr>
                        <tr><td class="pr-4 font-medium">Kategori</td><td>F&amp;B, Duty Free, Retail, Services, Lounge, atau UMKM. Jika dikosongkan, ditebak dari awalan kode ruangan (FB, DF, RT, SV, LO, UM)</td></tr>
                        <tr><td class="pr-4 font-medium">Terminal</td><td>International atau Domestic</td></tr>
                        <tr><td class="pr-4 font-medium">Kontrak Mulai, Kontrak Berakhir</td><td>Tanggal, format 31/12/2026 atau 2026-12-31</td></tr>
                    </tbody>
                </table>
            </div>

            <p class="mt-4 text-sm text-slate-600">
                Jika satu baris salah, <strong>tidak ada data yang disimpan</strong> dan semua kesalahan ditampilkan sekaligus.
                Mitra yang sudah ada (nama, brand, dan kode ruangan sama) akan <strong>diperbarui</strong>, jadi unggah ulang
                bisa dipakai untuk memperpanjang kontrak banyak mitra sekaligus.
            </p>
        </section>

        <form action="{{ route('partners.import.store') }}" method="POST" enctype="multipart/form-data"
              class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            @csrf

            <label for="file" class="mb-2 block text-sm font-medium text-slate-700">Berkas CSV</label>
            <input type="file" id="file" name="file" accept=".csv,.txt,text/csv" required
                   class="block w-full text-sm text-slate-700 file:mr-4 file:rounded-lg file:border-0 file:bg-slate-100 file:px-4 file:py-2 file:text-sm file:font-semibold hover:file:bg-slate-200">

            <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                <a href="{{ route('partners.index') }}"
                   class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                    Batal
                </a>
                <button type="submit"
                        class="inline-flex items-center justify-center rounded-lg bg-[#17365D] px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-[#28558A]">
                    Impor
                </button>
            </div>
        </form>
    </div>
</x-app-layout>
