@props(['product'])

@php
    $effectiveStock = $product->totalStock();
    $discountPercent = $product->discountPercent();
    // Rating kartu = rating produk ini sendiri, bukan rating toko,
    // dihitung langsung dari ulasan produk (sumber sama dengan halaman
    // produk) agar tidak menampilkan cache rating_avg yang basi.
    $reviewsCount = $product->productReviewsCount();
    $ratingAvg = $reviewsCount > 0 ? (float) ($product->averageRating() ?? 0) : 0.0;
    $isHoliday = (bool) $product->business?->is_on_holiday;

    $activeVariants = $product->relationLoaded('variants')
        ? $product->variants->where('is_active', true)
        : collect();
    $minVariantPrice = $activeVariants->isNotEmpty() ? (float) $activeVariants->min('price') : null;
    $maxVariantPrice = $activeVariants->isNotEmpty() ? (float) $activeVariants->max('price') : null;
    $hasPriceRange = $minVariantPrice !== null && $maxVariantPrice !== null && $maxVariantPrice > $minVariantPrice;
    $displayPrice = $minVariantPrice ?? (float) $product->price;

    $isWishlisted = false;
    if (auth()->check() && auth()->user()->isCustomer()) {
        if (! request()->attributes->has('_wishlist_ids')) {
            request()->attributes->set(
                '_wishlist_ids',
                \App\Models\Wishlist::query()->where('user_id', auth()->id())->pluck('product_id')->flip()->all()
            );
        }
        $isWishlisted = isset(request()->attributes->get('_wishlist_ids')[$product->id]);
    }
@endphp

<article class="reveal group flex h-full flex-col overflow-hidden rounded-2xl border border-line bg-white shadow-soft transition duration-300 hover:-translate-y-1 hover:border-forest/25">
    <div class="relative aspect-[4/3] overflow-hidden bg-sage/35">
        <a href="{{ route('products.show', $product) }}" class="block h-full w-full">
            <x-product-image :product="$product" class="h-full w-full object-cover transition duration-500 group-hover:scale-[1.04]" />
        </a>

        <div class="pointer-events-none absolute left-3 top-3 flex flex-wrap gap-1.5">
            @if ($isHoliday)
                <span class="rounded-full bg-charcoal/90 px-2.5 py-1 text-[11px] font-semibold text-ivory">Toko libur</span>
            @endif
            @if ($discountPercent)
                <span class="rounded-full bg-red-600 px-2.5 py-1 text-[11px] font-semibold text-white">-{{ $discountPercent }}%</span>
            @endif
            @if ($product->is_preorder)
                <span class="rounded-full bg-forest/90 px-2.5 py-1 text-[11px] font-semibold text-ivory">Pre-order {{ $product->preorder_days }}h</span>
            @elseif ($effectiveStock <= 5 && $effectiveStock > 0)
                <span class="rounded-full bg-ivory/95 px-2.5 py-1 text-[11px] font-semibold text-amber-600">Sisa {{ $effectiveStock }}</span>
            @elseif ($effectiveStock === 0)
                <span class="rounded-full bg-ivory/95 px-2.5 py-1 text-[11px] font-semibold text-red-600">Stok habis</span>
            @endif
        </div>

        @auth
            @if (auth()->user()->isCustomer())
                <form method="POST" action="{{ route('wishlist.toggle', $product) }}" class="absolute right-3 top-3">
                    @csrf
                    <button
                        type="submit"
                        aria-pressed="{{ $isWishlisted ? 'true' : 'false' }}"
                        class="{{ $isWishlisted ? 'bg-red-50 text-red-600 ring-1 ring-red-200' : 'bg-ivory/95 text-forest hover:bg-white hover:text-red-600' }} flex h-8 w-8 items-center justify-center rounded-full shadow-sm transition"
                        aria-label="{{ $isWishlisted ? 'Hapus '.$product->name.' dari favorit' : 'Simpan '.$product->name.' ke favorit' }}"
                    >
                        <x-icon name="heart" class="h-4 w-4 {{ $isWishlisted ? 'fill-current' : '' }}" />
                    </button>
                </form>
            @endif
        @endauth
    </div>

    <div class="flex flex-1 flex-col gap-2 p-4">
        <div class="flex items-center justify-between gap-2 text-[11px]">
            <span class="font-semibold uppercase tracking-[0.12em] text-muted">{{ $product->category?->name }}</span>
            <a href="{{ route('businesses.show', $product->business) }}" class="truncate font-medium text-forest/80 hover:text-forest hover:underline">{{ $product->business->name }}</a>
        </div>

        <h3 class="line-clamp-2 font-serif text-lg leading-snug text-forest">
            <a href="{{ route('products.show', $product) }}" class="hover:underline hover:decoration-forest/30 hover:underline-offset-4">{{ $product->name }}</a>
        </h3>

        <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-[11px] text-muted">
            <span class="inline-flex items-center gap-1"><x-icon name="map-pin" class="h-3 w-3" /> {{ $product->business->city }}</span>
            @if ($reviewsCount > 0 && $ratingAvg > 0)
                <span class="inline-flex items-center gap-1 font-medium text-charcoal"><x-icon name="star" class="h-3 w-3 text-amber" /> {{ number_format($ratingAvg, 1, ',', '.') }} ({{ $reviewsCount }})</span>
            @else
                <span class="inline-flex items-center gap-1">Belum ada ulasan</span>
            @endif
            @if ($product->sold_count > 0)
                <span>· {{ $product->sold_count }} terjual</span>
            @endif
        </div>

        <div class="mt-auto flex items-end justify-between gap-3 border-t border-line/60 pt-3">
            <div>
                @if ($discountPercent)
                    <p class="text-[11px] text-muted line-through">{{ rupiah($product->compare_at_price) }}</p>
                @endif
                <p class="text-base font-bold text-charcoal">
                    @if ($hasPriceRange)
                        <span class="text-[11px] font-normal text-muted">Mulai</span>
                    @endif
                    {{ rupiah($displayPrice) }}
                </p>
            </div>
            <a href="{{ route('products.show', $product) }}" class="inline-flex h-8 items-center gap-1 rounded-lg bg-sage/60 px-2.5 text-xs font-semibold text-forest transition hover:bg-forest hover:text-ivory" aria-label="Lihat {{ $product->name }}">
                Lihat <x-icon name="arrow-right" class="h-3.5 w-3.5" />
            </a>
        </div>
    </div>
</article>
