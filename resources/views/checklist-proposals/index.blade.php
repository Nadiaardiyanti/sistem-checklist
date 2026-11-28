<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-2xl font-bold tracking-tight text-slate-800">Usulan Checklist</h2>
            <p class="mt-1 text-sm text-slate-500">
                @if (auth()->user()->isAdmin())
                    Setujui atau tolak usulan penambahan kriteria dan bagian checklist dari Inspector.
                @else
                    Status usulan penambahan checklist yang Anda kirim.
                @endif
            </p>
        </div>
    </x-slot>

    <div class="space-y-6 lg:space-y-8">
        @include('partners._flash')

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('checklist-proposals.index') }}"
               class="rounded-full px-4 py-1.5 text-sm font-semibold ring-1 ring-inset {{ $status ? 'bg-white text-slate-700 ring-slate-300' : 'bg-[#17365D] text-white ring-[#17365D]' }}">
                Semua
            </a>
            @foreach (\App\Models\ChecklistProposal::STATUS_LABELS as $key => $label)
                <a href="{{ route('checklist-proposals.index', ['status' => $key]) }}"
                   class="rounded-full px-4 py-1.5 text-sm font-semibold ring-1 ring-inset {{ $status === $key ? 'bg-[#17365D] text-white ring-[#17365D]' : \App\Models\ChecklistProposal::STATUS_BADGES[$key] }}">
                    {{ $label }}@if ($key === 'menunggu') ({{ $pending }})@endif
                </a>
            @endforeach
        </div>

        @if (auth()->user()->isAdmin() && $removals->isNotEmpty())
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 bg-slate-50 px-5 py-4">
                    <h3 class="font-bold text-slate-800">Kriteria / Bagian Standar yang Disembunyikan</h3>
                    <p class="mt-1 text-xs text-slate-500">
                        Tidak muncul di inspeksi baru. Pulihkan bila dihapus karena salah.
                    </p>
                </div>
                <ul class="divide-y divide-slate-100">
                    @foreach ($removals as $removal)
                        <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-sm">
                            <span class="text-slate-700">{{ $removal->label }}</span>
                            <form method="POST" action="{{ route('checklist-template-removals.restore', $removal) }}">
                                @csrf
                                <button class="rounded-md border border-slate-300 px-3 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50">Pulihkan</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if (auth()->user()->isAdmin() && $templateItems->isNotEmpty())
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 bg-slate-50 px-5 py-4">
                    <h3 class="font-bold text-slate-800">Kriteria Tambahan di Template</h3>
                    <p class="mt-1 text-xs text-slate-500">
                        Kriteria ini ikut masuk ke setiap inspeksi baru. Menghapusnya dari sini hanya menghilangkannya dari inspeksi yang dibuat setelahnya; inspeksi yang sudah ada tidak berubah. Kriteria standar tidak bisa dihapus.
                    </p>
                </div>
                <ul class="divide-y divide-slate-100">
                    @foreach ($templateItems as $templateItem)
                        <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-sm">
                            <span class="text-slate-700">
                                <span class="mr-2 rounded-md bg-slate-100 px-2 py-0.5 text-xs font-semibold">{{ $templateItem->code }}</span>
                                <span class="text-xs text-slate-400">{{ $templateItem->section_name }}</span><br>
                                {{ $templateItem->criteria }}
                            </span>
                            <form method="POST" action="{{ route('checklist-template-items.destroy', $templateItem) }}"
                                  onsubmit="return confirm('Hapus kriteria ini dari template? Inspeksi baru tidak akan memuatnya lagi. Inspeksi yang sudah ada tidak berubah.')">
                                @csrf @method('DELETE')
                                <button class="rounded-md border border-rose-300 px-3 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-50">Hapus dari template</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <div class="space-y-4">
            @forelse ($proposals as $proposal)
                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset {{ \App\Models\ChecklistProposal::STATUS_BADGES[$proposal->status] }}">
                            {{ \App\Models\ChecklistProposal::STATUS_LABELS[$proposal->status] }}
                        </span>
                        <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">
                            {{ $proposal->type === 'section' ? 'Bagian baru' : 'Kriteria baru' }}
                        </span>
                        <span class="text-sm text-slate-500">
                            · {{ $proposal->proposer?->name ?? '-' }} · {{ $proposal->created_at->format('d/m/Y H:i') }}
                        </span>
                    </div>

                    <p class="mt-3 text-sm font-semibold text-slate-800">
                        Bagian {{ $proposal->section_code }} — {{ $proposal->section_name }}
                    </p>
                    <p class="mt-1 text-sm text-slate-700">{{ $proposal->criteria }}</p>

                    @if ($proposal->reason)
                        <p class="mt-2 text-xs text-slate-500">Alasan: {{ $proposal->reason }}</p>
                    @endif

                    @if ($proposal->inspection)
                        <p class="mt-2 text-xs text-slate-500">
                            Dari inspeksi
                            <a href="{{ route('inspections.show', $proposal->inspection) }}" class="font-semibold text-[#17365D] hover:underline">
                                {{ $proposal->inspection->inspection_number }}
                            </a>
                        </p>
                    @endif

                    @if (! $proposal->isPending())
                        <p class="mt-3 text-xs text-slate-500">
                            Diputuskan oleh {{ $proposal->decider?->name ?? '-' }} pada {{ $proposal->decided_at?->format('d/m/Y H:i') }}
                            @if ($proposal->decision_note) · {{ $proposal->decision_note }} @endif
                        </p>
                    @elseif (auth()->user()->isAdmin())
                        <div class="mt-4 grid gap-3 border-t border-slate-100 pt-4 md:grid-cols-2">
                            <form method="POST" action="{{ route('checklist-proposals.approve', $proposal) }}" class="flex gap-2">
                                @csrf
                                <input type="text" name="decision_note" maxlength="1000" placeholder="Catatan (opsional)"
                                       class="w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-[#17365D] focus:ring-[#17365D]">
                                <button class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Setujui</button>
                            </form>

                            <form method="POST" action="{{ route('checklist-proposals.reject', $proposal) }}" class="flex gap-2">
                                @csrf
                                <input type="text" name="decision_note" required maxlength="1000" placeholder="Alasan penolakan (wajib)"
                                       class="w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-[#17365D] focus:ring-[#17365D]">
                                <button class="rounded-lg bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700">Tolak</button>
                            </form>
                        </div>
                    @endif
                </article>
            @empty
                <div class="rounded-2xl border border-slate-200 bg-white p-10 text-center text-sm text-slate-500">
                    Belum ada usulan.
                </div>
            @endforelse
        </div>

        {{ $proposals->links() }}
    </div>
</x-app-layout>
