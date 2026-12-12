@props(['product', 'alt' => null, 'class' => ''])

@php
    $path = $product->primaryImage?->path;
@endphp

@if ($path)
    <img src="{{ Storage::disk('public')->url($path) }}" alt="{{ $alt ?? $product->name }}" loading="lazy" class="{{ $class }}">
@else
    <div class="{{ $class }} flex items-center justify-center bg-sage/70 text-forest/40">
        <x-icon name="image" class="h-8 w-8" />
    </div>
@endif
