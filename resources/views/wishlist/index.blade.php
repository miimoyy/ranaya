@extends('layouts.app')

@section('title', 'Favorit & Toko Diikuti — RANAYA')

@section('content')
    <div class="container-page py-10">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="eyebrow">Koleksi tersimpan</p>
                <h1 class="mt-2 font-serif text-3xl text-forest sm:text-4xl">Produk favorit &amp; toko diikuti</h1>
            </div>
            <a href="{{ route('catalog.index') }}" class="btn-outline text-xs">Jelajahi katalog</a>
        </div>

        <form
            method="GET"
            action="{{ route('wishlist.index') }}"
            data-realtime-filter
            data-realtime-target="#wishlist-sections"
            class="mt-6 max-w-md"
        >
            <div class="relative">
                <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
                <input id="wishlist-search-input" type="search" name="q" value="{{ $search ?? '' }}" placeholder="Cari di produk favorit atau toko diikuti..." class="input py-2.5 pl-10 text-xs" aria-label="Cari favorit">
            </div>
        </form>

        <div id="wishlist-sections" class="mt-8 space-y-12">
            <section>
                <h2 class="font-serif text-2xl text-forest">Produk favorit ({{ $wishlists->total() }})</h2>
                @if ($wishlists->isEmpty())
                    <div class="mt-4">
                        <x-empty-state icon="heart" title="Belum ada produk favorit" description="Ketuk ikon hati pada produk yang Anda sukai untuk menyimpannya di sini." />
                    </div>
                @else
                    <div class="mt-4 grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                        @foreach ($wishlists as $wishlist)
                            @if ($wishlist->product)
                                <x-product-card :product="$wishlist->product" />
                            @endif
                        @endforeach
                    </div>
                    <div class="mt-8">{{ $wishlists->links() }}</div>
                @endif
            </section>

            <section class="border-t border-line pt-8">
                <h2 class="font-serif text-2xl text-forest">UMKM yang diikuti ({{ $followedBusinesses->count() }})</h2>
                @if ($followedBusinesses->isEmpty())
                    <p class="mt-3 text-sm text-muted">Belum ada toko yang diikuti. Buka halaman toko UMKM untuk mengikutinya.</p>
                @else
                    <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($followedBusinesses as $business)
                            <div class="card flex flex-col justify-between gap-3 p-4">
                                <div class="flex items-start gap-3">
                                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-sage font-serif text-lg text-forest">{{ mb_strtoupper(mb_substr($business->name, 0, 1)) }}</span>
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center justify-between gap-2">
                                            <a href="{{ route('businesses.show', $business) }}" class="truncate font-semibold text-forest hover:underline">{{ $business->name }}</a>
                                            @if ($business->is_on_holiday)
                                                <span class="badge-amber shrink-0">Libur</span>
                                            @endif
                                        </div>
                                        <p class="mt-0.5 text-xs text-muted">{{ $business->category?->name }} · {{ $business->city }}</p>
                                        <p class="mt-1 text-xs text-muted">{{ $business->products_count }} produk · {{ $business->followers_count }} pengikut</p>
                                    </div>
                                </div>

                                <div class="flex items-center justify-between gap-2 border-t border-line pt-3">
                                    <form method="POST" action="{{ route('chat.start', $business) }}">
                                        @csrf
                                        <button type="submit" class="btn-outline px-3 py-1.5 text-xs"><x-icon name="message-square" class="h-3.5 w-3.5" /> Chat toko</button>
                                    </form>
                                    <form method="POST" action="{{ route('businesses.follow', $business) }}">
                                        @csrf
                                        <button type="submit" class="btn-ghost px-3 py-1.5 text-xs text-muted hover:text-red-600">Berhenti ikuti</button>
                                    </form>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>
    </div>
@endsection
