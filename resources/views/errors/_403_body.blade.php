@php
    $user = auth()->user();
    $routeName = optional(request()->route())->getName() ?? '';
    $roleLabel = $user ? ($user->isAdmin() ? 'Admin' : 'Inspector') : null;

    // Pesan yang menjelaskan alasan, bukan sekadar "Forbidden".
    $custom = isset($exception) ? trim((string) $exception->getMessage()) : '';
    $isDefault = $custom === '' || $custom === 'This action is unauthorized.' || $custom === 'Forbidden';

    if (! $isDefault) {
        $reason = $custom;
    } elseif (str_starts_with($routeName, 'inspections.')) {
        $reason = 'Inspeksi ini dibuat oleh pengguna lain. Inspector hanya dapat mengubah inspeksi yang dibuatnya sendiri. Admin dapat mengubah semua inspeksi.';
    } else {
        $reason = 'Halaman atau tindakan ini tidak termasuk dalam hak akses akun Anda.';
    }

    $adminOnly = str_starts_with($routeName, 'partners.')
        || str_starts_with($routeName, 'security.')
        || in_array($routeName, ['executive.etl', 'checklist-proposals.approve', 'checklist-proposals.reject'], true);

    $back = url()->previous() !== url()->current() ? url()->previous() : (\Illuminate\Support\Facades\Route::has('inspections.index') ? route('inspections.index') : url('/'));
@endphp

<div class="mx-auto max-w-xl px-4 py-16 text-center">
    <div class="mx-auto mb-6 flex h-16 w-16 items-center justify-center rounded-full bg-yellow-100 text-yellow-700">
        <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4"/>
        </svg>
    </div>

    <h1 class="text-2xl font-bold text-slate-800">Anda belum bisa membuka halaman ini</h1>

    <p class="mt-3 text-sm text-slate-600">{{ $reason }}</p>

    @if ($adminOnly)
        <p class="mt-2 text-sm text-slate-600">Fitur ini <strong>khusus Admin</strong>.</p>
    @endif

    @if ($roleLabel)
        <p class="mt-4 text-xs text-slate-500">
            Anda masuk sebagai <strong>{{ $user->name }}</strong> ({{ $roleLabel }}).
            Jika Anda memerlukan akses, hubungi Admin.
        </p>
    @endif

    <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
        <a href="{{ $back }}"
           class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
            Kembali
        </a>
        <a href="{{ url('/dashboard') }}"
           class="inline-flex items-center justify-center rounded-lg bg-[#17365D] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#28558A]">
            Ke Dashboard
        </a>
    </div>

    <p class="mt-8 text-xs text-slate-400">Kode galat 403</p>
</div>
