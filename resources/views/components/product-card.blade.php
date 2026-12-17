@props(['product'])

<article class="reveal group flex h-full flex-col overflow-hidden rounded-2xl border border-line bg-white shadow-soft transition duration-300 hover:-translate-y-0.5 hover:border-forest/20">
    <a href="{{ route('products.show', $product) }}" class="relative block aspect-[4/3] overflow-hidden bg-sage/40">
        <x-product-image :product="$product" class="h-full w-full object-cover transition duration-500 group-hover:scale-[1.03]" />

        @if ($product->stock <= 5 && $product->stock > 0)
            <span class="absolute left-3 top-3 rounded-full bg-ivory/95 px-2.5 py-1 text-[11px] font-semibold text-amber-600">Stok terbatas</span>
        @elseif ($product->stock === 0)
            <span class="absolute left-3 top-3 rounded-full bg-ivory/95 px-2.5 py-1 text-[11px] font-semibold text-red-600">Stok habis</span>
        @endif
    </a>

    <div class="flex flex-1 flex-col gap-3 p-4">
        <div class="flex items-center justify-between gap-2">
            <span class="text-[11px] font-semibold uppercase tracking-[0.14em] text-muted">{{ $product->category?->name }}</span>
            <a href="{{ route('businesses.show', $product->business) }}" class="truncate text-[11px] font-medium text-forest/70 hover:text-forest">{{ $product->business->name }}</a>
        </div>

        <h3 class="font-serif text-lg leading-snug text-forest">
            <a href="{{ route('products.show', $product) }}" class="hover:underline hover:decoration-forest/30 hover:underline-offset-4">{{ $product->name }}</a>
        </h3>

        <div class="mt-auto flex items-end justify-between gap-3 pt-1">
            <p class="text-base font-semibold text-charcoal">{{ rupiah($product->price) }}</p>
            <a href="{{ route('products.show', $product) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-forest" aria-label="Lihat {{ $product->name }}">
                Lihat <x-icon name="arrow-right" class="h-4 w-4" />
            </a>
        </div>
    </div>
</article>
