@extends('layouts.app')

@section('title', 'Katalog Produk UMKM Bogor — RANAYA')

@section('content')
    <div class="border-b border-line bg-white">
        <div class="container-page py-10 sm:py-12">
            <p class="eyebrow">Katalog</p>
            <div class="mt-2 flex flex-col justify-between gap-4 lg:flex-row lg:items-end">
                <div>
                    <h1 class="font-serif text-4xl text-forest sm:text-5xl">Produk lokal Bogor</h1>
                    <p class="mt-3 max-w-xl text-sm leading-relaxed text-muted">Cari produk, nama toko, filter kota &amp; harga, lalu bandingkan rating sebelum membeli.</p>
                </div>
                <x-demand-link class="btn-outline self-start lg:self-auto" />
            </div>

            @php
                $advancedCount = collect([
                    $selectedCity !== '' ? 1 : null,
                    $minPrice !== null ? 1 : null,
                    $maxPrice !== null ? 1 : null,
                    $minRating !== null ? 1 : null,
                    $inStockOnly ? 1 : null,
                ])->filter()->count();
            @endphp

            <form method="GET" action="{{ route('catalog.index') }}" x-data="{ advancedOpen: @js($advancedCount > 0) }" class="mt-8 space-y-3 animate-fade-in">
                <div class="grid gap-3 lg:grid-cols-[1fr_13rem_11rem_auto_auto]">
                    <div class="relative">
                        <x-icon name="search" class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
                        <input type="search" name="q" value="{{ $search }}" placeholder="Cari nama produk, deskripsi, atau nama toko..." class="input pl-11" aria-label="Cari produk">
                    </div>

                    <select name="kategori" class="input" aria-label="Filter kategori">
                        <option value="">Semua kategori</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->slug }}" @selected($selectedCategory?->id === $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>

                    <select name="urut" class="input" aria-label="Urutkan produk">
                        <option value="terbaru" @selected($sort === 'terbaru' || $sort === '')>Terbaru</option>
                        <option value="terlaris" @selected($sort === 'terlaris')>Terlaris</option>
                        <option value="rating" @selected($sort === 'rating')>Rating tertinggi</option>
                        <option value="harga-rendah" @selected($sort === 'harga-rendah')>Harga terendah</option>
                        <option value="harga-tinggi" @selected($sort === 'harga-tinggi')>Harga tertinggi</option>
                    </select>

                    <button type="button" @click="advancedOpen = !advancedOpen" class="btn-outline justify-center">
                        <x-icon name="sliders-horizontal" class="h-4 w-4" />
                        <span>Filter</span>
                        @if ($advancedCount > 0)
                            <span class="rounded-full bg-forest px-1.5 py-0.5 text-[10px] font-bold text-ivory">{{ $advancedCount }}</span>
                        @endif
                    </button>

                    <button type="submit" class="btn-primary">Terapkan</button>
                </div>

                <div x-show="advancedOpen" x-collapse x-cloak class="grid gap-3 rounded-2xl border border-line bg-ivory/70 p-3.5 sm:grid-cols-2 lg:grid-cols-5">
                    <select name="kota" class="input bg-white text-xs" aria-label="Filter kota">
                        <option value="">Semua kota</option>
                        @foreach ($cities as $cityOption)
                            <option value="{{ $cityOption }}" @selected($selectedCity === $cityOption)>{{ $cityOption }}</option>
                        @endforeach
                    </select>

                    <input type="number" name="harga_min" value="{{ $minPrice }}" min="0" step="1000" class="input bg-white text-xs" placeholder="Harga min (Rp)" aria-label="Harga minimal">
                    <input type="number" name="harga_max" value="{{ $maxPrice }}" min="0" step="1000" class="input bg-white text-xs" placeholder="Harga maks (Rp)" aria-label="Harga maksimal">

                    <select name="rating" class="input bg-white text-xs" aria-label="Filter rating toko">
                        <option value="">Semua rating</option>
                        <option value="4" @selected($minRating == 4)>Rating ≥ 4,0</option>
                        <option value="4.5" @selected($minRating == 4.5)>Rating ≥ 4,5</option>
                    </select>

                    <label class="flex items-center gap-2 rounded-xl border border-line bg-white px-3 py-2 text-xs font-medium text-charcoal">
                        <input type="checkbox" name="stok" value="1" class="h-4 w-4 rounded border-line text-forest focus:ring-forest/30" @checked($inStockOnly)>
                        Stok tersedia saja
                    </label>
                </div>
            </form>
        </div>
    </div>

    <div class="container-page py-8 sm:py-10">
        <div class="mb-6 flex flex-wrap items-center gap-2">
            <a href="{{ route('catalog.index') }}" class="{{ $selectedCategory ? 'border-line bg-white text-charcoal/70 hover:border-forest/30' : 'border-forest bg-forest text-ivory' }} rounded-full border px-3.5 py-1.5 text-xs font-semibold transition-colors">Semua</a>
            @foreach ($categories as $category)
                <a href="{{ route('catalog.index', array_filter(['kategori' => $category->slug, 'q' => $search ?: null, 'kota' => $selectedCity ?: null, 'urut' => $sort ?: null])) }}" class="{{ $selectedCategory?->id === $category->id ? 'border-forest bg-forest text-ivory' : 'border-line bg-white text-charcoal/70 hover:border-forest/30' }} rounded-full border px-3.5 py-1.5 text-xs font-semibold transition-colors">{{ $category->name }}</a>
            @endforeach
        </div>

        <div class="mb-5 flex flex-wrap items-center justify-between gap-3 text-sm text-muted">
            <div class="flex flex-wrap items-center gap-2">
                <p>{{ $products->total() }} produk ditemukan{{ $search ? ' untuk “'.$search.'”' : '' }}</p>
                @if ($selectedCity)
                    <a href="{{ route('catalog.index', request()->except('kota')) }}" class="inline-flex items-center gap-1 rounded-full border border-line bg-white px-2.5 py-1 text-xs text-charcoal hover:border-forest">Kota: {{ $selectedCity }} <x-icon name="x" class="h-3 w-3" /></a>
                @endif
                @if ($minPrice)
                    <a href="{{ route('catalog.index', request()->except('harga_min')) }}" class="inline-flex items-center gap-1 rounded-full border border-line bg-white px-2.5 py-1 text-xs text-charcoal hover:border-forest">Min: {{ rupiah($minPrice) }} <x-icon name="x" class="h-3 w-3" /></a>
                @endif
                @if ($maxPrice)
                    <a href="{{ route('catalog.index', request()->except('harga_max')) }}" class="inline-flex items-center gap-1 rounded-full border border-line bg-white px-2.5 py-1 text-xs text-charcoal hover:border-forest">Maks: {{ rupiah($maxPrice) }} <x-icon name="x" class="h-3 w-3" /></a>
                @endif
                @if ($minRating)
                    <a href="{{ route('catalog.index', request()->except('rating')) }}" class="inline-flex items-center gap-1 rounded-full border border-line bg-white px-2.5 py-1 text-xs text-charcoal hover:border-forest">Rating ≥ {{ number_format($minRating, 1, ',', '.') }} <x-icon name="x" class="h-3 w-3" /></a>
                @endif
                @if ($inStockOnly)
                    <a href="{{ route('catalog.index', request()->except('stok')) }}" class="inline-flex items-center gap-1 rounded-full border border-line bg-white px-2.5 py-1 text-xs text-charcoal hover:border-forest">Stok tersedia <x-icon name="x" class="h-3 w-3" /></a>
                @endif
            </div>
            @if ($search || $selectedCategory || $selectedCity || $minPrice || $maxPrice || $inStockOnly || $minRating)
                <a href="{{ route('catalog.index') }}" class="link inline-flex items-center gap-1 text-xs">Reset filter <x-icon name="x" class="h-3.5 w-3.5" /></a>
            @endif
        </div>

        @if ($products->isEmpty())
            <x-empty-state icon="search" title="Produk tidak ditemukan" description="Coba kata kunci lain atau reset filter untuk melihat semua produk UMKM.">
                <x-slot:action>
                    <a href="{{ route('catalog.index') }}" class="btn-outline">Lihat semua produk</a>
                </x-slot:action>
            </x-empty-state>
        @else
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                @foreach ($products as $product)
                    <x-product-card :product="$product" />
                @endforeach
            </div>

            <div class="mt-10">
                {{ $products->links() }}
            </div>
        @endif
    </div>
@endsection
