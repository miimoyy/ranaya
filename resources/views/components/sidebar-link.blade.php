@props(['route', 'icon', 'active' => null, 'parameters' => [], 'badge' => null, 'badgeTone' => 'amber'])

@php
    $patterns = $active ? array_map('trim', explode(',', $active)) : [$route];
    $isActive = request()->routeIs($patterns);
    $badgeClass = $isActive
        ? 'bg-amber text-forest-800'
        : match ($badgeTone) {
            'red' => 'bg-red-100 text-red-700',
            'forest' => 'bg-forest text-ivory',
            default => 'bg-amber/20 text-amber-700',
        };
@endphp

<a
    href="{{ route($route, $parameters) }}"
    class="{{ $isActive ? 'bg-forest text-ivory shadow-sm' : 'text-charcoal/75 hover:bg-sage/55 hover:text-forest' }} group flex items-center gap-3 rounded-xl px-3.5 py-2.5 text-sm font-medium transition-all duration-150"
    @if ($isActive) aria-current="page" @endif
>
    <x-icon :name="$icon" class="h-[18px] w-[18px] shrink-0 transition-transform duration-150 {{ $isActive ? 'text-amber-300' : 'text-forest/70 group-hover:scale-105 group-hover:text-forest' }}" />
    <span class="min-w-0 flex-1 truncate">{{ $slot }}</span>
    @if ($badge !== null && (int) $badge > 0)
        <span class="inline-flex h-5 min-w-5 items-center justify-center rounded-full px-1.5 text-[10px] font-bold tabular-nums {{ $badgeClass }}">
            {{ (int) $badge > 99 ? '99+' : (int) $badge }}
        </span>
    @endif
</a>
