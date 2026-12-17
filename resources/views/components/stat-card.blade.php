@props(['label', 'value', 'icon' => 'chart-line', 'hint' => null, 'tone' => 'forest'])

@php
    $tones = [
        'forest' => 'bg-forest text-ivory',
        'sage' => 'bg-sage text-forest',
        'amber' => 'bg-amber/20 text-amber-600',
    ];
@endphp

<div class="card reveal p-5">
    <div class="flex items-start justify-between gap-3">
        <p class="text-xs font-semibold uppercase tracking-[0.14em] text-muted">{{ $label }}</p>
        <span class="flex h-9 w-9 items-center justify-center rounded-xl {{ $tones[$tone] ?? $tones['forest'] }}">
            <x-icon :name="$icon" class="h-4 w-4" />
        </span>
    </div>
    <p class="mt-3 font-serif text-2xl text-forest sm:text-[28px]">{{ $value }}</p>
    @if ($hint)
        <p class="mt-1 text-xs text-muted">{{ $hint }}</p>
    @endif
</div>
