@props(['route', 'icon', 'active' => null, 'parameters' => []])

@php
    $isActive = $active ? request()->routeIs($active) : request()->routeIs($route);
@endphp

<a href="{{ route($route, $parameters) }}" class="{{ $isActive ? 'bg-sage text-forest' : 'text-charcoal/70 hover:bg-forest/5 hover:text-forest' }} flex items-center gap-3 rounded-xl px-3.5 py-2.5 text-sm font-medium transition-colors" @if ($isActive) aria-current="page" @endif>
    <x-icon :name="$icon" class="h-[18px] w-[18px]" />
    {{ $slot }}
</a>
