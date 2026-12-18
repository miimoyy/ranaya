@props(['class' => 'relative flex h-10 w-10 items-center justify-center rounded-xl border border-line bg-white text-forest transition-colors hover:border-forest/30'])

@php $cartCount = app(\App\Services\CartService::class)->count(); @endphp

<a
    href="{{ route('cart.index') }}"
    {{ $attributes->merge(['class' => $class]) }}
    aria-label="Keranjang belanja{{ $cartCount > 0 ? ' ('.$cartCount.' item)' : '' }}"
>
    <x-icon name="shopping-bag" class="h-[18px] w-[18px]" />
    @if ($cartCount > 0)
        <span class="absolute -right-1.5 -top-1.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-amber px-1 text-[10px] font-bold text-forest-800">{{ $cartCount }}</span>
    @endif
</a>
