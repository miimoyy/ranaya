@extends('layouts.app')

@section('title', $business->name.' — UMKM Bogor — RANAYA')

@section('content')
    <div class="border-b border-line bg-white">
        <div class="container-page py-10 sm:py-12">
            <div class="flex flex-col gap-6 sm:flex-row sm:items-center">
                @if ($business->photo)
                    <img src="{{ Storage::disk('public')->url($business->photo) }}" alt="{{ $business->name }}" class="h-20 w-20 rounded-2xl border border-line object-cover">
                @else
                    <span class="flex h-20 w-20 items-center justify-center rounded-2xl bg-sage font-serif text-3xl text-forest">{{ mb_strtoupper(mb_substr($business->name, 0, 1)) }}</span>
                @endif

                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($frozen)
                            <x-badge tone="red"><x-icon name="shield-alert" class="h-3.5 w-3.5" /> Toko dibekukan</x-badge>
                        @else
                            <x-badge tone="forest"><x-icon name="badge-check" class="h-3.5 w-3.5" /> UMKM terverifikasi</x-badge>
                        @endif
                        <span class="text-xs text-muted">{{ $business->category?->name }}</span>
                    </div>
                    <h1 class="mt-2 font-serif text-3xl text-forest sm:text-4xl">{{ $business->name }}</h1>
                    <p class="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-muted">
                        <span class="inline-flex items-center gap-1"><x-icon name="map-pin" class="h-4 w-4" /> {{ $business->city }}</span>
                        @if ($business->phone)
                            <span class="inline-flex items-center gap-1"><x-icon name="phone" class="h-4 w-4" /> {{ $business->phone }}</span>
                        @endif
                        <span class="inline-flex items-center gap-1"><x-icon name="package" class="h-4 w-4" /> {{ $products->total() }} produk</span>
                        @if ($reviewCount > 0)
                            <span class="inline-flex items-center gap-1"><x-stars :rating="$averageRating" class="h-3.5 w-3.5" /> {{ number_format($averageRating, 1, ',', '.') }} ({{ $reviewCount }} ulasan)</span>
                        @endif
                    </p>
                </div>

                <a href="{{ route('catalog.index') }}" class="btn-outline self-start sm:self-auto"><x-icon name="arrow-left" class="h-4 w-4" /> Kembali ke katalog</a>
            </div>

            @if ($business->description)
                <p class="mt-6 max-w-3xl text-sm leading-relaxed text-charcoal/75">{{ $business->description }}</p>
            @endif

            @if ($business->address)
                <p class="mt-3 flex items-start gap-2 text-sm text-muted"><x-icon name="home" class="mt-0.5 h-4 w-4 shrink-0" /> {{ $business->address }}, {{ $business->city }}</p>
            @endif
        </div>
    </div>

    <div class="container-page py-10">
        @if (! $frozen)
            <div class="mb-6">
                <x-report-form :business="$business" />
            </div>
        @endif
        @if ($frozen)
            <div class="flex items-start gap-3 rounded-2xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-700">
                <x-icon name="shield-alert" class="mt-0.5 h-5 w-5 shrink-0" />
                <div>
                    <p class="font-semibold">Toko ini sedang dibekukan.</p>
                    <p class="mt-1 leading-relaxed">Admin RANAYA menangguhkan sementara aktivitas jualan usaha ini. Produk tidak dapat dipesan sampai penangguhan dicabut. Pesanan yang sudah dibuat tetap diproses seperti biasa.</p>
                </div>
            </div>
        @elseif ($products->isEmpty())
            <x-empty-state icon="package" title="Belum ada produk" description="UMKM ini belum menambahkan produk yang aktif." />
        @else
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                @foreach ($products as $product)
                    <x-product-card :product="$product" />
                @endforeach
            </div>
            <div class="mt-10">{{ $products->links() }}</div>
        @endif

        @if ($reviewCount > 0)
            <section class="mt-12 border-t border-line pt-8">                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2 class="font-serif text-2xl text-forest">Ulasan pelanggan</h2>
                        <p class="mt-1 flex items-center gap-2 text-sm text-muted"><x-stars :rating="$averageRating" /> {{ number_format($averageRating, 1, ',', '.') }} dari 5 · {{ $reviewCount }} ulasan</p>
                    </div>
                </div>

                <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($reviews as $review)
                        <article class="card p-5">
                            <div class="flex items-center justify-between gap-3">
                                <x-stars :rating="$review->rating" />
                                <span class="text-[11px] text-muted">{{ $review->created_at->translatedFormat('d M Y') }}</span>
                            </div>
                            @if ($review->comment)
                                <p class="mt-3 text-sm leading-relaxed text-charcoal/80">"{{ $review->comment }}"</p>
                            @else
                                <p class="mt-3 text-sm text-muted">Pelanggan memberi rating tanpa komentar.</p>
                            @endif
                            <p class="mt-3 text-xs font-medium text-forest">{{ $review->customer->name }}</p>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        <div class="mt-10">
            <x-qr-card :business="$business" compact />
        </div>
    </div>
@endsection
