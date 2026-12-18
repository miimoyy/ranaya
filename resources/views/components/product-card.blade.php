@props(['product'])

@php
    $effectiveStock = $product->totalStock();
    $discountPercent = $product->discountPercent();
    $ratingAvg = (float) ($product->business?->rating_avg ?: ($product->business?->averageRating() ?? 0));
    $reviewsCount = (int) ($product->business?->reviews_count ?: ($product->business?->reviewsCount() ?? 0));
@endphp

<article class="reveal group flex h-full flex-col overflow-hidden rounded-2xl border border-line bg-white shadow-soft transition duration-300 hover:-translate-y-0.5 hover:border-forest/20">
    <div class="relative aspect-[4/3] overflow-hidden bg-sage/40">
        <a href="{{ route('products.show', $product) }}" class="block h-full w-full">
            <x-product-image :product="$product" class="h-full w-full object-cover transition duration-500 group-hover:scale-[1.03]" />
        </a>

        <div class="pointer-events-none absolute left-3 top-3 flex flex-wrap gap-1.5">
            @if ($discountPercent)
                <span class="rounded-full bg-red-600 px-2.5 py-1 text-[11px] font-semibold text-white">-{{ $discountPercent }}%</span>
            @endif
            @if ($product->is_preorder)
                <span class="rounded-full bg-forest/90 px-2.5 py-1 text-[11px] font-semibold text-ivory">Pre-order {{ $product->preorder_days }}h</span>
            @elseif ($effectiveStock <= 5 && $effectiveStock > 0)
                <span class="rounded-full bg-ivory/95 px-2.5 py-1 text-[11px] font-semibold text-amber-600">Stok terbatas</span>
            @elseif ($effectiveStock === 0)
                <span class="rounded-full bg-ivory/95 px-2.5 py-1 text-[11px] font-semibold text-red-600">Stok habis</span>
            @endif
        </div>

        @auth
            @if (auth()->user()->isCustomer())
                <form method="POST" action="{{ route('wishlist.toggle', $product) }}" class="absolute right-3 top-3">
                    @csrf
                    <button type="submit" class="flex h-8 w-8 items-center justify-center rounded-full bg-ivory/90 text-forest shadow-sm transition hover:bg-white hover:text-red-600" aria-label="Simpan {{ $product->name }} ke favorit">
                        <x-icon name="heart" class="h-4 w-4" />
                    </button>
                </form>
            @endif
        @endauth
    </div>

    <div class="flex flex-1 flex-col gap-2.5 p-4">
        <div class="flex items-center justify-between gap-2">
            <span class="text-[11px] font-semibold uppercase tracking-[0.14em] text-muted">{{ $product->category?->name }}</span>
            <a href="{{ route('businesses.show', $product->business) }}" class="truncate text-[11px] font-medium text-forest/70 hover:text-forest">{{ $product->business->name }}</a>
        </div>

        <h3 class="font-serif text-lg leading-snug text-forest">
            <a href="{{ route('products.show', $product) }}" class="hover:underline hover:decoration-forest/30 hover:underline-offset-4">{{ $product->name }}</a>
        </h3>

        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-muted">
            <span class="inline-flex items-center gap-1"><x-icon name="map-pin" class="h-3 w-3" /> {{ $product->business->city }}</span>
            @if ($reviewsCount > 0 && $ratingAvg > 0)
                <span class="inline-flex items-center gap-1 text-charcoal/80"><x-icon name="star" class="h-3 w-3 text-amber" /> {{ number_format($ratingAvg, 1, ',', '.') }} ({{ $reviewsCount }})</span>
            @endif
            @if ($product->sold_count > 0)
                <span>{{ $product->sold_count }} terjual</span>
            @endif
        </div>

        <div class="mt-auto flex items-end justify-between gap-3 pt-1">
            <div>
                @if ($discountPercent)
                    <p class="text-[11px] text-muted line-through">{{ rupiah($product->compare_at_price) }}</p>
                @endif
                <p class="text-base font-semibold text-charcoal">{{ rupiah($product->price) }}</p>
            </div>
            <a href="{{ route('products.show', $product) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-forest" aria-label="Lihat {{ $product->name }}">
                Lihat <x-icon name="arrow-right" class="h-4 w-4" />
            </a>
        </div>
    </div>
</article>
