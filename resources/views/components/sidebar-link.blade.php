@props(['route', 'icon', 'active' => null, 'parameters' => [], 'badge' => null, 'badgeTone' => 'amber'])

@php
    $patterns = $active ? array_map('trim', explode(',', $active)) : [$route];
    $isActive = request()->routeIs($patterns);
    $badgeClass = match ($badgeTone) {
        'red' => 'bg-red-100 text-red-700',
        'forest' => 'bg-forest text-ivory',
        default => 'bg-amber/20 text-amber-600',
    };
@endphp

<a href="{{ route($route, $parameters) }}" class="{{ $isActive ? 'bg-sage text-forest' : 'text-charcoal/70 hover:bg-forest/5 hover:text-forest' }} flex items-center gap-3 rounded-xl px-3.5 py-2.5 text-sm font-medium transition-colors" @if ($isActive) aria-current="page" @endif>
    <x-icon :name="$icon" class="h-[18px] w-[18px] shrink-0" />
    <span class="min-w-0 flex-1 truncate">{{ $slot }}</span>
    @if ($badge !== null && (int) $badge > 0)
        <span class="inline-flex h-5 min-w-5 items-center justify-center rounded-full px-1.5 text-[10px] font-bold {{ $badgeClass }}">
            {{ (int) $badge > 99 ? '99+' : (int) $badge }}
        </span>
    @endif
</a>
