@extends('layouts.app')

@section('title', 'Favorit & Toko Diikuti — RANAYA')

@section('content')
    <div class="container-page py-10">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="eyebrow">Koleksi tersimpan</p>
                <h1 class="mt-2 font-serif text-4xl text-forest">Produk favorit &amp; toko diikuti</h1>
            </div>
            <a href="{{ route('catalog.index') }}" class="btn-outline">Jelajahi katalog</a>
        </div>

        <section class="mt-8">
            <h2 class="font-serif text-2xl text-forest">Produk favorit</h2>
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

        <section class="mt-12 border-t border-line pt-8">
            <h2 class="font-serif text-2xl text-forest">UMKM yang diikuti</h2>
            @if ($followedBusinesses->isEmpty())
                <p class="mt-3 text-sm text-muted">Belum ada toko yang diikuti. Buka halaman toko UMKM untuk mengikutinya.</p>
            @else
                <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($followedBusinesses as $business)
                        <div class="card flex items-center justify-between gap-3 p-4">
                            <div class="min-w-0">
                                <a href="{{ route('businesses.show', $business) }}" class="truncate font-semibold text-forest hover:underline">{{ $business->name }}</a>
                                <p class="mt-0.5 text-xs text-muted">{{ $business->category?->name }} · {{ $business->city }}</p>
                            </div>
                            <form method="POST" action="{{ route('businesses.follow', $business) }}">
                                @csrf
                                <button type="submit" class="btn-outline px-3 py-1.5 text-xs">Diikuti</button>
                            </form>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
@endsection
