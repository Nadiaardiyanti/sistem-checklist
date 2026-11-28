<div class="flex gap-2">
    <a href="{{ route('inspections.monthly') }}"
       class="rounded-full px-4 py-1.5 text-sm font-semibold ring-1 ring-inset {{ request()->routeIs('inspections.monthly') ? 'bg-[#17365D] text-white ring-[#17365D]' : 'bg-white text-slate-700 ring-slate-300' }}">
        Per bulan
    </a>
    <a href="{{ route('inspections.yearly') }}"
       class="rounded-full px-4 py-1.5 text-sm font-semibold ring-1 ring-inset {{ request()->routeIs('inspections.yearly') ? 'bg-[#17365D] text-white ring-[#17365D]' : 'bg-white text-slate-700 ring-slate-300' }}">
        Per tahun (12 bulan)
    </a>
</div>
