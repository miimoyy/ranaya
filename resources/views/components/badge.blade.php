@props(['tone' => 'neutral'])

@php
    $tones = [
        'forest' => 'badge-forest',
        'sage' => 'badge-forest',
        'amber' => 'badge-amber',
        'red' => 'badge-red',
        'neutral' => 'badge-neutral',
    ];
@endphp

<span {{ $attributes->merge(['class' => $tones[$tone] ?? $tones['neutral']]) }}>{{ $slot }}</span>
