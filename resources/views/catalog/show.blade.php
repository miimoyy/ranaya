@extends('layouts.app')

@section('title', $product->name.' — RANAYA')
@section('description', \Illuminate\Support\Str::limit(strip_tags($product->description ?: $product->name), 150))

@section('content')
    <div class="container-page py-8 sm:py-10">
        <nav class="mb-6 flex flex-wrap items-center gap-2 text-xs text-muted" aria-label="Breadcrumb">
            <a href="{{ route('home') }}" class="hover:text-forest">Beranda</a>
            <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('catalog.index') }}" class="hover:text-forest">Katalog</a>
            <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('catalog.index', ['kategori' => $product->category->slug]) }}" class="hover:text-forest">{{ $product->category->name }}</a>
            <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="text-charcoal">{{ $product->name }}</span>
        </nav>

        @php
            $imageUrls = $product->images->map(fn ($image) => Storage::disk('public')->url($image->path))->values();
            $variants = $product->activeVariants;
            $firstVariant = $variants->first();
            $discountPercent = $product->discountPercent();
        @endphp

        <div class="grid gap-8 lg:grid-cols-[1.1fr_0.9fr]">
            <div x-data="{ active: 0, images: @js($imageUrls) }" class="space-y-3">
                <div class="relative aspect-[4/3] overflow-hidden rounded-2xl border border-line bg-white">
                    @if ($imageUrls->isEmpty())
                        <div class="flex h-full w-full items-center justify-center bg-sage/60 text-forest/40">
                            <x-icon name="image" class="h-14 w-14" />
                        </div>
                    @else
                        <img :src="images[active]" alt="{{ $product->name }}" class="h-full w-full object-cover">
                    @endif

                    <span class="absolute left-4 top-4 rounded-full bg-ivory/95 px-3 py-1.5 text-xs font-semibold text-forest">{{ $product->category->name }}</span>
                    @if ($discountPercent)
                        <span class="absolute right-4 top-4 rounded-full bg-red-600 px-3 py-1.5 text-xs font-semibold text-white">Hemat {{ $discountPercent }}%</span>
                    @endif
                </div>

                @if ($imageUrls->count() > 1)
                    <div class="flex gap-3">
                        <template x-for="(image, index) in images" :key="index">
                            <button type="button" @click="active = index" :class="active === index ? 'border-forest' : 'border-line hover:border-forest/40'" class="h-20 w-20 overflow-hidden rounded-xl border-2 bg-white transition-colors">
                                <img :src="image" alt="Foto produk {{ $product->name }}" class="h-full w-full object-cover">
                            </button>
                        </template>
                    </div>
                @endif
            </div>

            <div x-data="{
                variants: @js($variants->map(fn ($v) => ['id' => $v->id, 'name' => $v->name, 'price' => (float) $v->price, 'stock' => (int) $v->stock])->values()),
                selectedId: @js($firstVariant?->id),
                basePrice: {{ (float) $product->price }},
                baseStock: {{ (int) $product->stock }},
                get activeVariant() { return this.variants.find((v) => v.id === Number(this.selectedId)) || null; },
                get displayPrice() { return this.activeVariant ? this.activeVariant.price : this.basePrice; },
                get displayStock() { return this.activeVariant ? this.activeVariant.stock : this.baseStock; },
                fmt(v) { return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(v)); },
            }">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="eyebrow">{{ $product->business->name }}</p>
                    @if ($product->sold_count > 0)
                        <span class="text-xs text-muted">{{ $product->sold_count }} terjual</span>
                    @endif
                </div>

                <h1 class="mt-2 font-serif text-3xl leading-tight text-forest sm:text-4xl">{{ $product->name }}</h1>

                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <div>
                        @if ($discountPercent)
                            <p class="text-xs text-muted line-through">{{ rupiah($product->compare_at_price) }}</p>
                        @endif
                        <p class="text-2xl font-semibold text-charcoal" x-text="fmt(displayPrice)">{{ rupiah($firstVariant?->price ?? $product->price) }}</p>
                    </div>

                    <template x-if="displayStock > 5">
                        <span class="badge-forest" x-text="'Stok ' + displayStock">Stok {{ $firstVariant?->stock ?? $product->stock }}</span>
                    </template>
                    <template x-if="displayStock > 0 && displayStock <= 5">
                        <span class="badge-amber" x-text="'Stok terbatas · ' + displayStock">Stok terbatas</span>
                    </template>
                    <template x-if="displayStock === 0">
                        <span class="badge-red">Stok habis</span>
                    </template>

                    @if ($product->is_preorder)
                        <x-badge tone="sage">Pre-order {{ $product->preorder_days }} hari</x-badge>
                    @endif
                </div>

                @if ($variants->isNotEmpty())
                    <div class="mt-5">
                        <p class="label">Pilih varian</p>
                        <div class="mt-2 flex flex-wrap gap-2">
                            @foreach ($variants as $variant)
                                <button type="button" @click="selectedId = {{ $variant->id }}" :class="Number(selectedId) === {{ $variant->id }} ? 'border-forest bg-sage/70 text-forest font-semibold' : 'border-line bg-white text-charcoal hover:border-forest/40'" class="rounded-xl border px-3.5 py-2 text-xs transition-colors">
                                    {{ $variant->name }} · {{ rupiah($variant->price) }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif

                <p class="mt-5 text-sm leading-relaxed text-charcoal/75">{{ $product->description ?: 'Belum ada deskripsi produk.' }}</p>

                <div class="mt-6 rounded-2xl border border-line bg-white p-5">
                    @if ($product->business->is_on_holiday)
                        <div class="rounded-xl border border-amber/40 bg-amber/10 p-3 text-sm text-amber-600">
                            <p class="font-semibold">Toko sedang libur sementara</p>
                            <p class="mt-1 text-xs">{{ $product->business->holiday_note ?: 'UMKM sedang tidak menerima pesanan baru untuk sementara.' }}</p>
                        </div>
                    @elseif (auth()->check() && auth()->user()->isCustomer())
                        <form method="POST" action="{{ route('cart.store', $product) }}" class="space-y-4">
                            @csrf
                            <input type="hidden" name="variant_id" :value="selectedId">
                            <div class="flex flex-wrap items-end gap-3">
                                <div class="flex-1">
                                    <label for="quantity" class="label">Jumlah</label>
                                    <div x-data="{ qty: 1 }" class="flex items-center rounded-xl border border-line bg-ivory">
                                        <button type="button" @click="qty = Math.max(1, qty - 1)" class="flex h-11 w-11 items-center justify-center text-forest hover:text-forest-600" aria-label="Kurangi jumlah"><x-icon name="minus" class="h-4 w-4" /></button>
                                        <input id="quantity" name="quantity" type="number" x-model.number="qty" min="1" :max="Math.max(1, displayStock)" class="h-11 w-14 border-x border-line bg-transparent text-center text-sm font-semibold focus:outline-none">
                                        <button type="button" @click="qty = Math.min(Math.max(1, displayStock), qty + 1)" class="flex h-11 w-11 items-center justify-center text-forest hover:text-forest-600" aria-label="Tambah jumlah"><x-icon name="plus" class="h-4 w-4" /></button>
                                    </div>
                                    @error('quantity')<p class="error-text">{{ $message }}</p>@enderror
                                </div>
                                <button type="submit" class="btn-primary disabled:cursor-not-allowed disabled:opacity-50" :disabled="displayStock === 0">
                                    <x-icon name="shopping-bag" class="h-4 w-4" />
                                    <span x-text="displayStock === 0 ? 'Stok habis' : 'Tambah ke keranjang'">Tambah ke keranjang</span>
                                </button>
                            </div>
                            <p x-show="displayStock === 0" class="text-xs text-red-600">Varian/produk ini sedang habis. Pilih varian lain jika tersedia.</p>
                            <p class="flex items-center gap-1.5 text-xs text-muted"><x-icon name="shield-check" class="h-3.5 w-3.5 text-forest" /> Pembayaran dilindungi RANAYA Escrow hingga pesanan Anda terima.</p>
                        </form>

                        <div class="mt-3 flex flex-wrap gap-2 border-t border-line pt-3">
                            <form method="POST" action="{{ route('wishlist.toggle', $product) }}">
                                @csrf
                                <button type="submit" aria-pressed="{{ $isWishlisted ? 'true' : 'false' }}" class="{{ $isWishlisted ? 'border-red-200 bg-red-50 text-red-600' : '' }} btn-outline px-3 py-2 text-xs">
                                    <x-icon name="heart" class="h-3.5 w-3.5 {{ $isWishlisted ? 'fill-current' : '' }}" />
                                    {{ $isWishlisted ? 'Tersimpan di favorit' : 'Simpan ke favorit' }}
                                </button>
                            </form>
                            <form method="POST" action="{{ route('chat.start', $product->business) }}">
                                @csrf
                                <button type="submit" class="btn-outline px-3 py-2 text-xs"><x-icon name="message-square" class="h-3.5 w-3.5" /> Tanya UMKM</button>
                            </form>
                        </div>
                    @elseif (auth()->check())
                        <p class="text-sm text-muted">Akun UMKM dan admin tidak bisa berbelanja. Gunakan akun pembeli untuk menambahkan produk ke keranjang.</p>
                        <a href="{{ auth()->user()->isUmkm() ? route('umkm.dashboard') : route('admin.dashboard') }}" class="btn-outline mt-3">Kembali ke dashboard</a>
                    @else
                        <p class="text-sm text-muted">Masuk untuk mulai berbelanja dari UMKM lokal.</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <a href="{{ route('login') }}" class="btn-primary">Masuk</a>
                            <a href="{{ route('register') }}" class="btn-outline">Daftar</a>
                        </div>
                    @endif
                </div>

                <div class="mt-4 rounded-2xl border border-amber/40 bg-amber/10 p-5">
                    <p class="text-sm font-semibold text-forest">Butuh dalam jumlah besar?</p>
                    <p class="mt-1 text-sm leading-relaxed text-charcoal/70">Ajukan permintaan dengan jumlah, budget, dan deadline. UMKM yang mampu akan mengirim penawaran.</p>
                    <x-demand-link class="link mt-2 inline-flex items-center gap-1 text-sm" icon="arrow-right" />
                </div>

                <div class="mt-6 rounded-2xl border border-line bg-white p-5">
                    <div class="flex items-center gap-3">
                        <span class="flex h-12 w-12 items-center justify-center rounded-full bg-sage font-serif text-xl text-forest">{{ mb_strtoupper(mb_substr($product->business->name, 0, 1)) }}</span>
                        <div class="min-w-0">
                            <p class="truncate font-semibold text-forest">{{ $product->business->name }}</p>
                            <p class="mt-0.5 flex items-center gap-1 text-xs text-muted"><x-icon name="map-pin" class="h-3.5 w-3.5" /> {{ $product->business->city }}</p>
                            @if ($product->business->reviewsCount() > 0)
                                <p class="mt-1 flex items-center gap-1 text-xs text-muted"><x-stars :rating="$product->business->averageRating()" class="h-3 w-3" /> {{ number_format($product->business->averageRating(), 1, ',', '.') }} ({{ $product->business->reviewsCount() }})</p>
                            @endif
                        </div>
                        <x-badge tone="forest" class="ml-auto"><x-icon name="badge-check" class="h-3.5 w-3.5" /> Terverifikasi</x-badge>
                    </div>
                    <p class="mt-3 line-clamp-3 text-sm leading-relaxed text-muted">{{ $product->business->description ?: 'UMKM lokal terverifikasi di RANAYA.' }}</p>
                    <a href="{{ route('businesses.show', $product->business) }}" class="btn-outline mt-4 w-full">Lihat profil usaha</a>
                </div>
            </div>
        </div>

        @if ($reviews->isNotEmpty())
            <section class="mt-14">
                <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-end">
                    <div>
                        <p class="eyebrow">Kepercayaan pembeli</p>
                        <h2 class="font-serif text-2xl text-forest">Ulasan untuk {{ $product->business->name }}</h2>
                    </div>
                    <a href="{{ route('businesses.show', $product->business) }}" class="link text-xs">Lihat semua ulasan toko ({{ $product->business->reviewsCount() }})</a>
                </div>

                <div class="mt-6 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                    @foreach ($reviews as $review)
                        <article class="card flex flex-col justify-between p-5">
                            <div>
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-sm font-semibold text-forest">{{ $review->customer?->name ?? 'Pembeli' }}</p>
                                    <span class="text-xs text-muted">{{ $review->created_at->translatedFormat('d M Y') }}</span>
                                </div>
                                <div class="mt-1.5 flex items-center gap-2">
                                    <x-stars :rating="$review->rating" class="h-3.5 w-3.5" />
                                    <span class="text-xs font-semibold text-charcoal">{{ $review->rating }}/5</span>
                                </div>
                                @if ($review->comment)
                                    <p class="mt-3 text-sm leading-relaxed text-charcoal/80">{{ $review->comment }}</p>
                                @endif
                                @if ($review->photo_path)
                                    <img src="{{ Storage::disk('public')->url($review->photo_path) }}" alt="Foto ulasan" class="mt-3 h-24 w-24 rounded-xl border border-line object-cover">
                                @endif
                            </div>

                            @if ($review->seller_reply)
                                <div class="mt-4 rounded-xl border border-line bg-sage/40 p-3 text-xs">
                                    <p class="font-semibold text-forest">Balasan penjual</p>
                                    <p class="mt-1 text-charcoal/80">{{ $review->seller_reply }}</p>
                                </div>
                            @endif
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($otherProducts->isNotEmpty())
            <section class="mt-14">
                <h2 class="font-serif text-2xl text-forest">Produk lain dari {{ $product->business->name }}</h2>
                <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($otherProducts as $other)
                        <x-product-card :product="$other" />
                    @endforeach
                </div>
            </section>
        @endif

        @if ($related->isNotEmpty())
            <section class="mt-12">
                <h2 class="font-serif text-2xl text-forest">Produk serupa</h2>
                <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($related as $item)
                        <x-product-card :product="$item" />
                    @endforeach
                </div>
            </section>
        @endif
    </div>
@endsection
