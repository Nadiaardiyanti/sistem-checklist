<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-xl font-semibold text-gray-800">Tambah Mitra</h2>
            <p class="mt-1 text-sm text-gray-500">
                @if ($company ?? null)
                    Menambah brand / gerai baru untuk <strong>{{ $company->name }}</strong>.
                @else
                    Satu baris = satu gerai (satu kode ruangan). PT yang sama bisa punya banyak brand dan gerai.
                @endif
            </p>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-5xl space-y-6 px-4 sm:px-6 lg:px-8">
            @include('partners._flash')

            <form action="{{ route('partners.store') }}" method="POST" class="space-y-6">
                @csrf
                

                <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-200 bg-[#17365D] px-6 py-4">
                        <h3 class="font-semibold text-white">Identitas Mitra dan Masa Kontrak</h3>
                    </div>

                    @include('partners._form')
                </div>

                <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <a href="{{ route('partners.index') }}"
                       class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-5 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Batal
                    </a>
                    <button type="submit"
                            class="inline-flex items-center justify-center rounded-lg bg-[#17365D] px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-[#102844]">
                        Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
