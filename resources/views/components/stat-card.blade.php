@props(['label', 'value', 'icon' => 'chart-line', 'hint' => null, 'tone' => 'forest'])

@php
    $tones = [
        'forest' => 'bg-forest text-ivory shadow-sm',
        'sage' => 'bg-sage text-forest ring-1 ring-forest/10',
        'amber' => 'bg-amber/20 text-amber-700 ring-1 ring-amber/25',
        'red' => 'bg-red-50 text-red-600 ring-1 ring-red-200',
    ];
    $accent = match ($tone) {
        'sage' => 'from-emerald-600/40 via-sage to-transparent',
        'amber' => 'from-amber/60 via-amber/20 to-transparent',
        'red' => 'from-red-500/50 via-red-100 to-transparent',
        default => 'from-forest/70 via-forest/20 to-transparent',
    };
@endphp

<div class="dash-panel-hover reveal relative overflow-hidden p-5">
    <div class="pointer-events-none absolute inset-x-0 top-0 h-0.5 bg-gradient-to-r {{ $accent }}"></div>
    <div class="flex items-start justify-between gap-3">
        <p class="text-[11px] font-bold uppercase tracking-[0.14em] text-muted">{{ $label }}</p>
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl {{ $tones[$tone] ?? $tones['forest'] }}">
            <x-icon :name="$icon" class="h-[18px] w-[18px]" />
        </span>
    </div>
    <p class="mt-3 font-serif text-2xl tracking-tight text-forest tabular-nums sm:text-[29px]">{{ $value }}</p>
    @if ($hint)
        <p class="mt-1.5 flex items-center gap-1.5 text-xs text-muted">{{ $hint }}</p>
    @endif
</div>
