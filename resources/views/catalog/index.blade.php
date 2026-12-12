@extends('layouts.app')

@section('title', 'Katalog Produk UMKM Bogor — RANAYA')

@section('content')
    <div class="border-b border-line bg-white">
        <div class="container-page py-10 sm:py-12">
            <p class="eyebrow">Katalog</p>
            <div class="mt-2 flex flex-col justify-between gap-4 lg:flex-row lg:items-end">
                <div>
                    <h1 class="font-serif text-4xl text-forest sm:text-5xl">Produk lokal Bogor</h1>
                    <p class="mt-3 max-w-xl text-sm leading-relaxed text-muted">Cari produk, filter kategori, dan lihat detail usaha sebelum membeli.</p>
                </div>
                <a href="{{ route('demands.create') }}" class="btn-outline self-start lg:self-auto">
                    <x-icon name="clipboard-list" class="h-4 w-4" /> Butuh jumlah besar?
                </a>
            </div>

            <form method="GET" action="{{ route('catalog.index') }}" class="mt-8 grid gap-3 lg:grid-cols-[1fr_14rem_12rem_auto]">
                <div class="relative">
                    <x-icon name="search" class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
                    <input type="search" name="q" value="{{ $search }}" placeholder="Cari nama produk atau deskripsi..." class="input pl-11" aria-label="Cari produk">
                </div>

                <select name="kategori" class="input" aria-label="Filter kategori">
                    <option value="">Semua kategori</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->slug }}" @selected($selectedCategory?->id === $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>

                <select name="urut" class="input" aria-label="Urutkan produk">
                    <option value="terbaru" @selected($sort === 'terbaru')>Terbaru</option>
                    <option value="harga-rendah" @selected($sort === 'harga-rendah')>Harga terendah</option>
                    <option value="harga-tinggi" @selected($sort === 'harga-tinggi')>Harga tertinggi</option>
                </select>

                <button type="submit" class="btn-primary">Terapkan</button>
            </form>
        </div>
    </div>

    <div class="container-page py-8 sm:py-10">
        <div class="mb-6 flex flex-wrap items-center gap-2">
            <a href="{{ route('catalog.index') }}" class="{{ $selectedCategory ? 'border-line bg-white text-charcoal/70 hover:border-forest/30' : 'border-forest bg-forest text-ivory' }} rounded-full border px-3.5 py-1.5 text-xs font-semibold transition-colors">Semua</a>
            @foreach ($categories as $category)
                <a href="{{ route('catalog.index', ['kategori' => $category->slug, 'q' => $search ?: null]) }}" class="{{ $selectedCategory?->id === $category->id ? 'border-forest bg-forest text-ivory' : 'border-line bg-white text-charcoal/70 hover:border-forest/30' }} rounded-full border px-3.5 py-1.5 text-xs font-semibold transition-colors">{{ $category->name }}</a>
            @endforeach
        </div>

        <div class="mb-5 flex items-center justify-between gap-3 text-sm text-muted">
            <p>{{ $products->total() }} produk ditemukan{{ $search ? ' untuk “'.$search.'”' : '' }}</p>
            @if ($search || $selectedCategory)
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
