{{-- Penanda kriteria tambahan + tombol hapus (hanya Admin; berlaku untuk kriteria standar maupun tambahan).
     Form-nya satu saja di bagian bawah halaman (form tidak boleh bersarang); alamat tujuan lewat formaction. --}}
@if ($item->is_addition)
    <span class="inline-flex h-fit rounded-full bg-amber-50 px-2 py-1 text-xs font-medium text-amber-800 ring-1 ring-inset ring-amber-600/20">
        Tambahan (disetujui Admin)
    </span>
@endif

@if (auth()->user()->isAdmin())
    <div class="mt-1 flex flex-wrap gap-2">
        <button type="submit" form="hapus-kriteria" name="scope" value="inspection"
                formaction="{{ route('inspections.checklist-items.destroy', [$inspection, $item]) }}"
                onclick="return confirm('Hapus kriteria {{ $item->code }} dari inspeksi ini saja? Template dan inspeksi lain tidak berubah.')"
                class="rounded-md border border-rose-300 px-2.5 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-50">
            Hapus dari inspeksi ini
        </button>
        <button type="submit" form="hapus-kriteria" name="scope" value="template"
                formaction="{{ route('inspections.checklist-items.destroy', [$inspection, $item]) }}"
                onclick="return confirm('Hapus kriteria {{ $item->code }} dari TEMPLATE juga? Inspeksi baru tidak akan memuatnya lagi. Inspeksi lama tetap utuh.')"
                class="rounded-md border border-rose-300 bg-rose-50 px-2.5 py-1 text-xs font-semibold text-rose-800 hover:bg-rose-100">
            Hapus dari template
        </button>
    </div>
@endif
