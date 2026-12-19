@extends('layouts.app')

@section('title', 'Katalog Produk UMKM Bogor — RANAYA')

@section('content')
    <div class="border-b border-line bg-white">
        <div class="container-page py-8 sm:py-10">
            <div class="flex flex-col justify-between gap-4 lg:flex-row lg:items-end">
                <div>
                    <p class="eyebrow">Katalog</p>
                    <h1 class="mt-2 font-serif text-3xl text-forest sm:text-4xl">Produk lokal Bogor</h1>
                    <p class="mt-2 max-w-xl text-sm text-muted">Filter berjalan otomatis secara langsung. Klik produk untuk melihat varian, ulasan, diskusi, atau langsung checkout.</p>
                </div>
                <x-demand-link class="btn-outline self-start lg:self-auto" />
            </div>

            @if (! empty($cms['event_section_enabled']) && isset($activeEvents) && $activeEvents->isNotEmpty())
                <div class="mt-5 grid gap-3 md:grid-cols-2">
                    @foreach ($activeEvents as $event)
                        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber/40 bg-gradient-to-r from-amber/15 to-ivory px-4 py-3" x-data="{ copied: false }">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="badge-amber text-[10px]">{{ $event->event_badge ?: 'Event Tahunan' }}</span>
                                    <span class="text-[11px] font-semibold text-forest">{{ $event->participating_businesses_count }} UMKM berpartisipasi</span>
                                </div>
                                <p class="mt-1 truncate text-sm font-bold text-forest">{{ $event->event_title ?: $event->name }}</p>
                            </div>
                            <button
                                type="button"
                                @click="navigator.clipboard?.writeText('{{ $event->code }}'); copied = true; setTimeout(() => copied = false, 2000)"
                                class="inline-flex items-center gap-2 rounded-xl bg-forest px-3 py-1.5 font-mono text-xs font-bold text-ivory hover:bg-forest-dark"
                            >
                                <span x-show="!copied">{{ $event->code }} · Salin</span>
                                <span x-show="copied" x-cloak>Kode Disalin!</span>
                            </button>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    @php
        $advancedCount = collect([
            $selectedCity !== '' ? 1 : null,
            $minPrice !== null ? 1 : null,
            $maxPrice !== null ? 1 : null,
            $minRating !== null ? 1 : null,
            $inStockOnly ? 1 : null,
            $promoOnly ? 1 : null,
            $preorderOnly ? 1 : null,
        ])->filter()->count();
    @endphp

    <div class="container-page py-8" x-data="{ mobileFilter: false }">
        <form
            id="catalog-filter-form"
            method="GET"
            action="{{ route('catalog.index') }}"
            data-realtime-filter
            data-realtime-target="#catalog-results,#catalog-active-pills"
            data-realtime-sync="true"
            class="grid gap-8 lg:grid-cols-[17rem_1fr]"
        >
            <div x-cloak x-show="mobileFilter" @click="mobileFilter = false" x-transition.opacity class="fixed inset-0 z-40 bg-forest/40 lg:hidden"></div>

            <aside
                :class="mobileFilter ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
                class="fixed inset-y-0 left-0 z-50 w-72 overflow-y-auto border-r border-line bg-ivory p-5 transition-transform duration-300 lg:static lg:z-auto lg:w-auto lg:overflow-visible lg:border-0 lg:bg-transparent lg:p-0"
            >
                <div class="mb-4 flex items-center justify-between lg:hidden">
                    <h2 class="font-serif text-xl text-forest">Filter Katalog</h2>
                    <button type="button" @click="mobileFilter = false" class="flex h-9 w-9 items-center justify-center rounded-lg border border-line bg-white text-forest">
                        <x-icon name="x" class="h-4 w-4" />
                    </button>
                </div>

                <div class="card sticky top-24 space-y-5 p-5">
                    <div class="flex items-center justify-between">
                        <p class="text-xs font-semibold uppercase tracking-[0.18em] text-forest">Filter Realtime</p>
                        <a href="{{ route('catalog.index') }}" data-realtime-link="#catalog-results,#catalog-active-pills" class="text-xs font-semibold text-muted hover:text-forest">Reset</a>
                    </div>

                    <div>
                        <label for="cat-select" class="label text-xs">Kategori</label>
                        <select id="cat-select" name="kategori" class="input py-2 text-xs">
                            <option value="">Semua kategori</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->slug }}" @selected($selectedCategory?->id === $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="city-select" class="label text-xs">Kota UMKM</label>
                        <select id="city-select" name="kota" class="input py-2 text-xs">
                            <option value="">Semua kota</option>
                            @foreach ($cities as $cityOption)
                                <option value="{{ $cityOption }}" @selected($selectedCity === $cityOption)>{{ $cityOption }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <p class="label text-xs">Rentang Harga (Rp)</p>
                        <div class="grid grid-cols-2 gap-2">
                            <input id="filter-min-price" type="number" name="harga_min" value="{{ $minPrice }}" min="0" step="1000" class="input py-2 text-xs" placeholder="Min" aria-label="Harga minimal">
                            <input id="filter-max-price" type="number" name="harga_max" value="{{ $maxPrice }}" min="0" step="1000" class="input py-2 text-xs" placeholder="Maks" aria-label="Harga maksimal">
                        </div>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            <a href="{{ route('catalog.index', array_merge(request()->except('page', 'harga_min'), ['harga_max' => 50000])) }}" data-realtime-link="#catalog-results,#catalog-active-pills" class="rounded-lg border border-line bg-ivory px-2 py-1 text-[11px] text-charcoal hover:border-forest">&lt; 50rb</a>
                            <a href="{{ route('catalog.index', array_merge(request()->except('page'), ['harga_min' => 50000, 'harga_max' => 150000])) }}" data-realtime-link="#catalog-results,#catalog-active-pills" class="rounded-lg border border-line bg-ivory px-2 py-1 text-[11px] text-charcoal hover:border-forest">50–150rb</a>
                            <a href="{{ route('catalog.index', array_merge(request()->except('page', 'harga_max'), ['harga_min' => 150000])) }}" data-realtime-link="#catalog-results,#catalog-active-pills" class="rounded-lg border border-line bg-ivory px-2 py-1 text-[11px] text-charcoal hover:border-forest">&gt; 150rb</a>
                        </div>
                    </div>

                    <div>
                        <label for="rating-select" class="label text-xs">Rating minimal toko</label>
                        <select id="rating-select" name="rating" class="input py-2 text-xs">
                            <option value="">Semua rating</option>
                            <option value="4" @selected($minRating == 4)>Rating ≥ 4,0 ★</option>
                            <option value="4.5" @selected($minRating == 4.5)>Rating ≥ 4,5 ★</option>
                        </select>
                    </div>

                    <div class="space-y-2 border-t border-line pt-4">
                        <p class="text-[11px] font-semibold uppercase tracking-wider text-muted">Preferensi</p>
                        <label class="flex cursor-pointer items-center gap-2 text-xs text-charcoal">
                            <input type="checkbox" name="stok" value="1" class="h-4 w-4 rounded border-line text-forest focus:ring-forest/30" @checked($inStockOnly)>
                            Stok tersedia saja
                        </label>
                        <label class="flex cursor-pointer items-center gap-2 text-xs text-charcoal">
                            <input type="checkbox" name="promo" value="1" class="h-4 w-4 rounded border-line text-forest focus:ring-forest/30" @checked($promoOnly)>
                            Sedang diskon / promo
                        </label>
                        <label class="flex cursor-pointer items-center gap-2 text-xs text-charcoal">
                            <input type="checkbox" name="po" value="1" class="h-4 w-4 rounded border-line text-forest focus:ring-forest/30" @checked($preorderOnly)>
                            Produk Pre-order
                        </label>
                    </div>
                </div>
            </aside>

            <div class="min-w-0 space-y-5">
                <div class="card flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
                    <div class="relative flex-1">
                        <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
                        <input id="catalog-search-input" type="search" name="q" value="{{ $search }}" placeholder="Ketik nama produk, deskripsi, atau toko (filter otomatis)..." class="input py-2.5 pl-10 text-sm" aria-label="Cari produk">
                    </div>

                    <div class="flex items-center gap-2">
                        <select name="urut" class="input py-2.5 text-xs sm:w-44" aria-label="Urutkan produk">
                            <option value="terbaru" @selected($sort === 'terbaru' || $sort === '')>Urutkan: Terbaru</option>
                            <option value="terlaris" @selected($sort === 'terlaris')>Urutkan: Terlaris</option>
                            <option value="rating" @selected($sort === 'rating')>Urutkan: Rating tertinggi</option>
                            <option value="harga-rendah" @selected($sort === 'harga-rendah')>Harga: Termurah</option>
                            <option value="harga-tinggi" @selected($sort === 'harga-tinggi')>Harga: Termahal</option>
                        </select>

                        <button type="button" @click="mobileFilter = true" class="btn-outline px-3.5 py-2.5 text-xs lg:hidden">
                            <x-icon name="sliders-horizontal" class="h-4 w-4" />
                            <span>Filter</span>
                            @if ($advancedCount > 0)
                                <span class="rounded-full bg-forest px-1.5 py-0.5 text-[10px] font-bold text-ivory">{{ $advancedCount }}</span>
                            @endif
                        </button>
                    </div>
                </div>

                <div id="catalog-active-pills" class="space-y-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('catalog.index') }}" data-realtime-link="#catalog-results,#catalog-active-pills" class="{{ ! $selectedCategory && ! $promoOnly && ! $preorderOnly ? 'pill-filter-active' : 'pill-filter' }}">Semua</a>
                        <a href="{{ route('catalog.index', array_merge(request()->except('page'), ['promo' => $promoOnly ? null : 1])) }}" data-realtime-link="#catalog-results,#catalog-active-pills" class="{{ $promoOnly ? 'rounded-full border border-red-600 bg-red-600 px-3.5 py-1.5 text-xs font-semibold text-white' : 'pill-filter text-red-600' }}">Promo Diskon</a>
                        <a href="{{ route('catalog.index', array_merge(request()->except('page'), ['po' => $preorderOnly ? null : 1])) }}" data-realtime-link="#catalog-results,#catalog-active-pills" class="{{ $preorderOnly ? 'rounded-full border border-amber-600 bg-amber-600 px-3.5 py-1.5 text-xs font-semibold text-white' : 'pill-filter text-amber-600' }}">Pre-order</a>
                        @foreach ($categories as $category)
                            <a href="{{ route('catalog.index', array_filter(['kategori' => $category->slug, 'q' => $search ?: null, 'kota' => $selectedCity ?: null, 'urut' => $sort ?: null])) }}" data-realtime-link="#catalog-results,#catalog-active-pills" class="{{ $selectedCategory?->id === $category->id ? 'pill-filter-active' : 'pill-filter' }}">{{ $category->name }}</a>
                        @endforeach
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-muted">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-medium text-charcoal">{{ $products->total() }} produk ditemukan{{ $search ? ' untuk “'.$search.'”' : '' }}</span>
                            @if ($selectedCity)
                                <a href="{{ route('catalog.index', request()->except('kota')) }}" data-realtime-link="#catalog-results,#catalog-active-pills" class="pill-filter py-1 text-[11px]">Kota: {{ $selectedCity }} <x-icon name="x" class="h-3 w-3" /></a>
                            @endif
                            @if ($minPrice)
                                <a href="{{ route('catalog.index', request()->except('harga_min')) }}" data-realtime-link="#catalog-results,#catalog-active-pills" class="pill-filter py-1 text-[11px]">Min: {{ rupiah($minPrice) }} <x-icon name="x" class="h-3 w-3" /></a>
                            @endif
                            @if ($maxPrice)
                                <a href="{{ route('catalog.index', request()->except('harga_max')) }}" data-realtime-link="#catalog-results,#catalog-active-pills" class="pill-filter py-1 text-[11px]">Maks: {{ rupiah($maxPrice) }} <x-icon name="x" class="h-3 w-3" /></a>
                            @endif
                            @if ($minRating)
                                <a href="{{ route('catalog.index', request()->except('rating')) }}" data-realtime-link="#catalog-results,#catalog-active-pills" class="pill-filter py-1 text-[11px]">Rating ≥ {{ number_format($minRating, 1, ',', '.') }} <x-icon name="x" class="h-3 w-3" /></a>
                            @endif
                            @if ($inStockOnly)
                                <a href="{{ route('catalog.index', request()->except('stok')) }}" data-realtime-link="#catalog-results,#catalog-active-pills" class="pill-filter py-1 text-[11px]">Stok tersedia <x-icon name="x" class="h-3 w-3" /></a>
                            @endif
                        </div>

                        @if ($search || $selectedCategory || $selectedCity || $minPrice || $maxPrice || $inStockOnly || $promoOnly || $preorderOnly || $minRating)
                            <a href="{{ route('catalog.index') }}" data-realtime-link="#catalog-results,#catalog-active-pills" class="link inline-flex items-center gap-1">Reset semua <x-icon name="x" class="h-3 w-3" /></a>
                        @endif
                    </div>
                </div>

                <div id="catalog-results">
                    @if (isset($bundles) && $bundles->isNotEmpty())
                        <section class="mb-8">
                            <div class="flex items-end justify-between gap-2">
                                <div>
                                    <p class="eyebrow">Paket bundling</p>
                                    <h2 class="mt-1 font-serif text-2xl text-forest">{{ $bundles->count() }} paket cocok dengan pencarian</h2>
                                </div>
                            </div>
                            <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                                @foreach ($bundles as $bundle)
                                    @php $normalPrice = $bundle->normalPrice(); @endphp
                                    <article class="card flex flex-col justify-between p-5">
                                        <div>
                                            <div class="flex items-center justify-between gap-2">
                                                <x-badge tone="amber">Paket hemat</x-badge>
                                                @if ($bundle->partnerBusiness)
                                                    <span class="text-[11px] font-medium text-forest">Kolaborasi × {{ $bundle->partnerBusiness->name }}</span>
                                                @endif
                                            </div>
                                            <h3 class="mt-2 font-serif text-xl text-forest">{{ $bundle->name }}</h3>
                                            <p class="mt-1 text-xs text-muted">{{ $bundle->business->name }} · {{ $bundle->business->city }}</p>
                                            @if ($bundle->description)
                                                <p class="mt-1 text-xs leading-relaxed text-muted">{{ $bundle->description }}</p>
                                            @endif
                                            <ul class="mt-3 space-y-1 border-t border-line pt-3 text-xs text-charcoal/80">
                                                @foreach ($bundle->items as $bItem)
                                                    <li>· {{ $bItem->product?->name }} × {{ $bItem->quantity }}</li>
                                                @endforeach
                                            </ul>
                                        </div>
                                        <div class="mt-4 flex items-center justify-between gap-3 border-t border-line pt-3">
                                            <div>
                                                @if ($normalPrice > (float) $bundle->bundle_price)
                                                    <p class="text-[11px] text-muted line-through">{{ rupiah($normalPrice) }}</p>
                                                @endif
                                                <p class="text-base font-semibold text-forest">{{ rupiah($bundle->bundle_price) }}</p>
                                            </div>
                                            <a href="{{ route('businesses.show', $bundle->business) }}" class="btn-outline px-3 py-2 text-xs">Lihat paket</a>
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        </section>
                    @endif

                    @if ($products->isEmpty())
                        @if (! isset($bundles) || $bundles->isEmpty())
                            <x-empty-state icon="search" title="Produk tidak ditemukan" description="Coba ubah kata kunci atau filter untuk melihat produk UMKM lainnya.">
                                <x-slot:action>
                                    <a href="{{ route('catalog.index') }}" data-realtime-link="#catalog-results,#catalog-active-pills" class="btn-outline">Lihat semua produk</a>
                                </x-slot:action>
                            </x-empty-state>
                        @endif
                    @else
                        <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                            @foreach ($products as $product)
                                <x-product-card :product="$product" />
                            @endforeach
                        </div>

                        <div class="mt-10">
                            {{ $products->links('pagination.indonesia') }}
                        </div>
                    @endif
                </div>
            </div>
        </form>
    </div>
@endsection
