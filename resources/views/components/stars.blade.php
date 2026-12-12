@props(['rating' => 0, 'class' => 'h-4 w-4'])

@php
    $rounded = (int) round((float) $rating);
@endphp

<span class="inline-flex items-center gap-0.5 text-amber" aria-label="Rating {{ number_format((float) $rating, 1, ',', '.') }} dari 5">
    @for ($i = 1; $i <= 5; $i++)
        <svg class="{{ $class }}" viewBox="0 0 24 24" fill="{{ $i <= $rounded ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M11.48 3.5a.56.56 0 0 1 1.04 0l2.13 4.32 4.77.69c.5.07.7.69.34 1.04l-3.45 3.37.81 4.75c.09.5-.44.88-.89.64L12 16.07l-4.27 2.24c-.45.24-.98-.14-.89-.64l.81-4.75-3.45-3.37a.56.56 0 0 1 .34-1.04l4.77-.69 2.13-4.32Z" />
        </svg>
    @endfor
</span>
