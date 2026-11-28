@php
    // $m = status satu bulan dari Partner::monthStates(); $inspection = inspeksi bulan itu (jika ada); $partner
    $styles = [
        'sudah' => ['bg-green-500 text-white', '✓'],
        'terlewat' => ['bg-red-100 text-red-700 ring-1 ring-inset ring-red-300', '✗'],
        'berjalan' => ['bg-yellow-100 text-yellow-800 ring-1 ring-inset ring-yellow-400', '•'],
        'akan' => ['bg-white text-slate-400 ring-1 ring-inset ring-slate-200', '·'],
        'luar' => ['bg-slate-100 text-slate-300', '–'],
    ];
    [$class, $symbol] = $styles[$m['state']];
    $title = $m['name'] . ': ' . \App\Models\Partner::MONTH_LABELS[$m['state']];
@endphp

@if ($m['state'] === 'sudah' && ($inspection ?? null))
    <a href="{{ route('inspections.show', $inspection) }}" title="{{ $title }}"
       class="inline-flex h-8 w-8 items-center justify-center rounded-md text-sm font-bold {{ $class }} hover:opacity-80">{{ $symbol }}</a>
@elseif (in_array($m['state'], ['terlewat', 'berjalan'], true) && ! $partner->isArchived())
    <a href="{{ route('inspections.create', ['period' => $m['period']]) }}" title="{{ $title }} — klik untuk mulai"
       class="inline-flex h-8 w-8 items-center justify-center rounded-md text-sm font-bold {{ $class }} hover:opacity-80">{{ $symbol }}</a>
@else
    <span title="{{ $title }}"
          class="inline-flex h-8 w-8 items-center justify-center rounded-md text-sm font-bold {{ $class }}">{{ $symbol }}</span>
@endif
