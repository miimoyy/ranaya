@extends('layouts.app')

@section('title', $product->name.' — RANAYA')
@section('description', \Illuminate\Support\Str::limit(strip_tags($product->description ?: $product->name), 150))

@section('content')
    @php
        $imageUrls = $product->images->map(fn ($image) => Storage::disk('public')->url($image->path))->values();
        $variants = $product->activeVariants;
        $firstVariant = $variants->first(fn ($variant) => $variant->stock > 0) ?? $variants->first();
        $discountPercent = $product->discountPercent();
        // Rating produk hanya dari ulasan produk ini (dihitung controller).
        $ratingAvg = (float) ($productRatingAvg ?? 0);
        $reviewsCount = (int) ($reviewsTotal ?? 0);
    @endphp

    <div class="container-page py-8 sm:py-10">
        <nav class="mb-6 flex flex-wrap items-center gap-2 text-xs text-muted" aria-label="Breadcrumb">
            <a href="{{ route('home') }}" class="hover:text-forest">Beranda</a>
            <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('catalog.index') }}" class="hover:text-forest">Katalog</a>
            <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('catalog.index', ['kategori' => $product->category->slug]) }}" class="hover:text-forest">{{ $product->category->name }}</a>
            <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-medium text-charcoal">{{ $product->name }}</span>
        </nav>

        <div class="grid gap-10 lg:grid-cols-[1.05fr_0.95fr]">
            <div x-data="{ active: 0, zoom: false, images: @js($imageUrls) }" class="space-y-3 lg:sticky lg:top-24 lg:self-start">
                <div class="group relative aspect-[4/3] overflow-hidden rounded-3xl border border-line bg-white shadow-soft">
                    @if ($imageUrls->isEmpty())
                        <div class="flex h-full w-full items-center justify-center bg-sage/60 text-forest/40">
                            <x-icon name="image" class="h-14 w-14" />
                        </div>
                    @else
                        <button type="button" @click="zoom = true" class="block h-full w-full cursor-zoom-in" aria-label="Perbesar foto produk">
                            <img :src="images[active]" alt="{{ $product->name }}" class="h-full w-full object-cover transition duration-500 group-hover:scale-[1.02]">
                        </button>
                    @endif

                    <span class="absolute left-4 top-4 rounded-full bg-ivory/95 px-3 py-1.5 text-xs font-semibold text-forest shadow-sm">{{ $product->category->name }}</span>
                    @if ($discountPercent)
                        <span class="absolute right-4 top-4 rounded-full bg-red-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm">Hemat {{ $discountPercent }}%</span>
                    @endif
                </div>

                @if ($imageUrls->count() > 1)
                    <div class="flex gap-3 overflow-x-auto pb-1">
                        <template x-for="(image, index) in images" :key="index">
                            <button type="button" @click="active = index" :class="active === index ? 'border-forest ring-2 ring-forest/20' : 'border-line hover:border-forest/40'" class="h-20 w-20 shrink-0 overflow-hidden rounded-2xl border-2 bg-white transition">
                                <img :src="image" alt="Foto {{ $product->name }}" class="h-full w-full object-cover">
                            </button>
                        </template>
                    </div>
                @endif

                <div x-cloak x-show="zoom" @click="zoom = false" x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-forest-800/80 p-4 backdrop-blur-sm">
                    <div @click.stop class="relative max-h-[85vh] max-w-3xl overflow-hidden rounded-3xl bg-white p-2 shadow-2xl">
                        <button type="button" @click="zoom = false" class="absolute right-4 top-4 flex h-9 w-9 items-center justify-center rounded-full bg-ivory text-forest shadow"><x-icon name="x" class="h-4 w-4" /></button>
                        <img :src="images[active]" alt="{{ $product->name }}" class="max-h-[80vh] w-full rounded-2xl object-contain">
                    </div>
                </div>
            </div>

            <div class="space-y-6" x-data="{
                variants: @js($variants->map(fn ($v) => ['id' => $v->id, 'name' => $v->name, 'price' => (float) $v->price, 'stock' => (int) $v->stock])->values()),
                selectedId: @js($firstVariant?->id),
                basePrice: {{ (float) $product->price }},
                baseStock: {{ (int) $product->stock }},
                get activeVariant() { return this.variants.find((v) => v.id === Number(this.selectedId)) || null; },
                get displayPrice() { return this.activeVariant ? this.activeVariant.price : this.basePrice; },
                get displayStock() { return this.activeVariant ? this.activeVariant.stock : this.baseStock; },
                fmt(v) { return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(v)); },
            }">
                <div>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <a href="{{ route('businesses.show', $product->business) }}" class="inline-flex items-center gap-1.5 rounded-full bg-sage/70 px-3 py-1 text-xs font-semibold text-forest hover:bg-sage">
                            <x-icon name="badge-check" class="h-3.5 w-3.5" /> {{ $product->business->name }} · {{ $product->business->city }}
                        </a>
                        @if ($product->sold_count > 0)
                            <span class="text-xs font-medium text-muted">{{ $product->sold_count }} terjual</span>
                        @endif
                    </div>

                    <h1 class="mt-3 font-serif text-3xl leading-tight text-forest sm:text-4xl">{{ $product->name }}</h1>

                    <div class="mt-2.5 flex flex-wrap items-center gap-4 text-xs text-muted">
                        @if ($reviewsCount > 0)
                            <a href="#ulasan-pembeli" class="inline-flex items-center gap-1 font-semibold text-charcoal hover:text-forest">
                                <x-icon name="star" class="h-3.5 w-3.5 text-amber" />
                                {{ number_format($ratingAvg, 1, ',', '.') }} ({{ $reviewsCount }} ulasan &amp; komentar)
                            </a>
                        @else
                            <a href="#ulasan-pembeli" class="inline-flex items-center gap-1 hover:text-forest">Belum ada ulasan untuk produk ini</a>
                        @endif
                    </div>

                    <div class="mt-5 flex flex-wrap items-end gap-3 border-y border-line py-4">
                        <div>
                            @if ($discountPercent)
                                <p class="text-xs text-muted line-through" x-show="variants.length === 0">{{ rupiah($product->compare_at_price) }}</p>
                            @endif
                            <p class="font-serif text-3xl text-forest" x-text="fmt(displayPrice)">{{ rupiah($firstVariant?->price ?? $product->price) }}</p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 pb-1">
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
                    </div>
                </div>

                @if ($variants->isNotEmpty())
                    <div>
                        <p class="label">Pilih varian</p>
                        <div class="mt-2 flex flex-wrap gap-2">
                            @foreach ($variants as $variant)
                                <button
                                    type="button"
                                    @click="selectedId = {{ $variant->id }}"
                                    :class="Number(selectedId) === {{ $variant->id }} ? 'border-forest bg-sage/75 text-forest font-semibold ring-1 ring-forest/20' : 'border-line bg-white text-charcoal hover:border-forest/40'"
                                    class="{{ $variant->stock === 0 ? 'opacity-55 line-through' : '' }} rounded-xl border px-3.5 py-2 text-xs transition-colors"
                                >
                                    {{ $variant->name }} · {{ rupiah($variant->price) }}{{ $variant->stock === 0 ? ' (Habis)' : '' }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="card p-5 sm:p-6">
                    @if ($product->business->is_on_holiday)
                        <div class="rounded-xl border border-amber/40 bg-amber/10 p-4 text-sm text-amber-700">
                            <p class="font-semibold">Toko sedang libur sementara</p>
                            <p class="mt-1 text-xs">{{ $product->business->holiday_note ?: 'UMKM sedang tidak menerima pesanan baru untuk sementara.' }}</p>
                        </div>
                    @elseif (auth()->check() && auth()->user()->isCustomer())
                        <form method="POST" action="{{ route('cart.store', $product) }}" class="space-y-4">
                            @csrf
                            <input type="hidden" name="variant_id" :value="selectedId">
                            <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                                <div class="w-36 shrink-0">
                                    <label for="quantity" class="label">Jumlah</label>
                                    <div x-data="{ qty: 1 }" class="flex items-center rounded-xl border border-line bg-ivory">
                                        <button type="button" @click="qty = Math.max(1, qty - 1)" class="flex h-11 w-11 items-center justify-center text-forest hover:text-forest-600" aria-label="Kurangi jumlah"><x-icon name="minus" class="h-4 w-4" /></button>
                                        <input id="quantity" name="quantity" type="number" x-model.number="qty" min="1" :max="Math.max(1, displayStock)" class="h-11 w-14 border-x border-line bg-transparent text-center text-sm font-semibold focus:outline-none">
                                        <button type="button" @click="qty = Math.min(Math.max(1, displayStock), qty + 1)" class="flex h-11 w-11 items-center justify-center text-forest hover:text-forest-600" aria-label="Tambah jumlah"><x-icon name="plus" class="h-4 w-4" /></button>
                                    </div>
                                    @error('quantity')<p class="error-text">{{ $message }}</p>@enderror
                                </div>
                                <div class="grid flex-1 gap-2 sm:grid-cols-2">
                                    <button type="submit" class="btn-outline px-4 py-3 text-xs" :disabled="displayStock === 0">
                                        <x-icon name="shopping-bag" class="h-4 w-4" />
                                        <span x-text="displayStock === 0 ? 'Stok habis' : 'Simpan ke keranjang'">Simpan ke keranjang</span>
                                    </button>
                                    <button type="submit" name="buy_now" value="1" class="btn-primary px-4 py-3 text-xs" :disabled="displayStock === 0">
                                        Beli sekarang <x-icon name="arrow-right" class="h-4 w-4" />
                                    </button>
                                </div>
                            </div>
                            <p x-show="displayStock === 0" class="text-xs text-red-600">Varian/produk ini sedang habis. Pilih varian lain jika tersedia.</p>
                            <p class="flex items-center gap-1.5 text-xs text-muted"><x-icon name="shield-check" class="h-3.5 w-3.5 text-forest" /> Pembelian fokus 1 produk, bayar langsung ke UMKM dan dilindungi fitur komplain RANAYA.</p>
                        </form>

                        <div class="mt-4 flex flex-wrap gap-2 border-t border-line pt-4" x-data="{ copied: false }">
                            <form method="POST" action="{{ route('wishlist.toggle', $product) }}">
                                @csrf
                                <button type="submit" aria-pressed="{{ $isWishlisted ? 'true' : 'false' }}" class="{{ $isWishlisted ? 'border-red-200 bg-red-50 text-red-600' : '' }} btn-outline px-3 py-2 text-xs">
                                    <x-icon name="heart" class="h-3.5 w-3.5 {{ $isWishlisted ? 'fill-current' : '' }}" />
                                    {{ $isWishlisted ? 'Tersimpan di favorit' : 'Simpan ke favorit' }}
                                </button>
                            </form>
                            <form method="POST" action="{{ route('chat.start', $product->business) }}">
                                @csrf
                                <input type="hidden" name="product_id" value="{{ $product->id }}">
                                <button type="submit" class="btn-outline px-3 py-2 text-xs"><x-icon name="message-square" class="h-3.5 w-3.5" /> Tanya UMKM</button>
                            </form>
                            <button type="button" @click="navigator.clipboard?.writeText(window.location.href); copied = true; setTimeout(() => copied = false, 2000)" class="btn-ghost px-3 py-2 text-xs">
                                <span x-text="copied ? 'Tautan disalin' : 'Salin tautan'">Salin tautan</span>
                            </button>
                        </div>
                    @elseif (auth()->check())
                        <p class="text-sm text-muted">Akun UMKM dan admin tidak bisa berbelanja. Gunakan akun pembeli untuk memesan produk ini.</p>
                        <a href="{{ auth()->user()->isUmkm() ? route('umkm.dashboard') : route('admin.dashboard') }}" class="btn-outline mt-3">Kembali ke dashboard</a>
                    @else
                        <p class="text-sm text-muted">Masuk sebagai pembeli untuk membeli langsung, menyimpan ke keranjang, atau menulis ulasan &amp; komentar produk.</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <a href="{{ route('login') }}" class="btn-primary">Masuk</a>
                            <a href="{{ route('register') }}" class="btn-outline">Daftar</a>
                        </div>
                    @endif
                </div>

                <div class="rounded-2xl border border-amber/40 bg-amber/10 p-5">
                    <p class="text-sm font-semibold text-forest">Butuh dalam jumlah besar atau paket isi banyak produk?</p>
                    <p class="mt-1 text-xs leading-relaxed text-charcoal/75">Gunakan fitur <strong>Permintaan</strong> untuk mencantumkan daftar produk berbeda beserta budget &amp; deadline agar UMKM menawar.</p>
                    <x-demand-link class="link mt-2 inline-flex items-center gap-1 text-xs" icon="arrow-right" />
                </div>

                <div class="card p-5">
                    <div class="flex items-center gap-3">
                        <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-sage font-serif text-xl text-forest">{{ mb_strtoupper(mb_substr($product->business->name, 0, 1)) }}</span>
                        <div class="min-w-0">
                            <p class="truncate font-semibold text-forest">{{ $product->business->name }}</p>
                            <p class="mt-0.5 flex items-center gap-1 text-xs text-muted"><x-icon name="map-pin" class="h-3.5 w-3.5" /> {{ $product->business->city }}</p>
                            @if ($product->business->reviewsCount() > 0)
                                <p class="mt-1 flex items-center gap-1 text-xs text-muted"><x-stars :rating="$product->business->averageRating()" class="h-3 w-3" /> {{ number_format($product->business->averageRating(), 1, ',', '.') }} ({{ $product->business->reviewsCount() }})</p>
                            @endif
                        </div>
                        <a href="{{ route('businesses.show', $product->business) }}" class="btn-outline ml-auto px-3 py-1.5 text-xs">Kunjungi toko</a>
                    </div>
                </div>
            </div>
        </div>

        <section class="mt-12 grid gap-6 lg:grid-cols-3">
            <div class="card p-6 lg:col-span-3">
                <p class="eyebrow">Detail Produk</p>
                <h2 class="mt-1 font-serif text-2xl text-forest">Deskripsi &amp; informasi penting</h2>
                <div class="mt-4 whitespace-pre-line text-sm leading-relaxed text-charcoal/80">{{ $product->description ?: 'Belum ada deskripsi produk.' }}</div>
            </div>
        </section>

        <section id="ulasan-pembeli" class="mt-12 scroll-mt-24">
            <div class="card p-6 sm:p-8">
                <div class="flex flex-col justify-between gap-4 border-b border-line pb-6 sm:flex-row sm:items-end">
                    <div>
                        <p class="eyebrow">Ulasan &amp; Komentar Terverifikasi</p>
                        <h2 class="mt-1 font-serif text-2xl text-forest sm:text-3xl">Rating &amp; Komentar Pembeli</h2>
                    </div>

                    <div id="pdp-review-pills" class="flex flex-wrap gap-1.5">
                        <a href="{{ route('products.show', $product) }}" data-realtime-link="#pdp-reviews-panel,#pdp-review-pills" class="{{ ! $ratingFilter && ! $withPhotoOnly ? 'pill-filter-active' : 'pill-filter' }}">Semua ({{ $reviewsTotal }})</a>
                        <a href="{{ route('products.show', ['product' => $product, 'ulasan_foto' => 1]) }}" data-realtime-link="#pdp-reviews-panel,#pdp-review-pills" class="{{ $withPhotoOnly ? 'pill-filter-active' : 'pill-filter' }}">Dengan foto</a>
                        @foreach ([5, 4, 3, 2, 1] as $star)
                            <a href="{{ route('products.show', ['product' => $product, 'ulasan_rating' => $star]) }}" data-realtime-link="#pdp-reviews-panel,#pdp-review-pills" class="{{ $ratingFilter === $star ? 'pill-filter-active' : 'pill-filter' }}">{{ $star }} ★ ({{ $starBreakdown[$star] ?? 0 }})</a>
                        @endforeach
                    </div>
                </div>

                <div class="mt-6 grid gap-8 lg:grid-cols-[18rem_1fr]">
                    <div class="space-y-4 rounded-2xl border border-line bg-ivory/70 p-5 h-fit">
                        <div>
                            @if ($reviewsCount > 0)
                                <p class="font-serif text-4xl text-forest">{{ number_format($ratingAvg, 1, ',', '.') }}</p>
                                <div class="mt-1 flex items-center gap-2">
                                    <x-stars :rating="$ratingAvg" class="h-4 w-4" />
                                    <span class="text-xs text-muted">{{ $reviewsTotal }} ulasan produk ini</span>
                                </div>
                            @else
                                <p class="font-serif text-2xl text-forest">Belum ada ulasan</p>
                                <p class="mt-1 text-xs text-muted">Produk ini belum memiliki ulasan pembeli.</p>
                            @endif
                        </div>

                        <div class="space-y-1.5">
                            @foreach ([5, 4, 3, 2, 1] as $star)
                                @php
                                    $cnt = $starBreakdown[$star] ?? 0;
                                    $pct = $reviewsTotal > 0 ? round(($cnt / $reviewsTotal) * 100) : 0;
                                @endphp
                                <div class="flex items-center gap-2 text-xs">
                                    <span class="w-8 font-medium text-charcoal">{{ $star }} ★</span>
                                    <div class="h-2 flex-1 overflow-hidden rounded-full bg-line">
                                        <div class="h-full rounded-full bg-amber transition-all duration-500" style="width: {{ $pct }}%"></div>
                                    </div>
                                    <span class="w-6 text-right text-muted">{{ $cnt }}</span>
                                </div>
                            @endforeach
                        </div>

                        @if ($canReviewProduct)
                            <form method="POST" action="{{ route('products.reviews.store', $product) }}" enctype="multipart/form-data" class="space-y-3 border-t border-line pt-4">
                                @csrf
                                <p class="text-xs font-semibold uppercase tracking-wider text-forest">Tulis rating &amp; komentar</p>
                                <div>
                                    <label for="pdp-rating" class="label text-xs">Rating</label>
                                    <select id="pdp-rating" name="rating" class="input bg-white py-2 text-xs" required>
                                        <option value="">Pilih bintang</option>
                                        @for ($s = 5; $s >= 1; $s--)
                                            <option value="{{ $s }}" @selected(old('rating') == $s)>{{ $s }} bintang</option>
                                        @endfor
                                    </select>
                                    @error('rating')<p class="error-text">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="pdp-review-comment" class="label text-xs">Komentar ulasan</label>
                                    <textarea id="pdp-review-comment" name="comment" rows="3" maxlength="500" class="input bg-white text-xs" placeholder="Bagaimana kualitas dan pengiriman produk ini?">{{ old('comment') }}</textarea>
                                    @error('comment')<p class="error-text">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="pdp-review-photo" class="label text-xs">Foto (opsional)</label>
                                    <input id="pdp-review-photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="input bg-white py-1.5 text-xs">
                                    @error('photo')<p class="error-text">{{ $message }}</p>@enderror
                                </div>
                                <button type="submit" class="btn-primary w-full py-2 text-xs">Kirim rating &amp; komentar</button>
                            </form>
                        @elseif (auth()->check() && auth()->user()->isCustomer())
                            <p class="border-t border-line pt-3 text-xs leading-relaxed text-muted">
                                Selesaikan pembelian produk ini untuk menulis rating dan komentar terverifikasi, atau gunakan tombol <strong>Tanya UMKM</strong> untuk chat langsung.
                            </p>
                        @endif
                    </div>

                    <div id="pdp-reviews-panel">
                        @if ($reviews->isEmpty())
                            <x-empty-state icon="star" title="Belum ada ulasan" description="Belum ada ulasan pembeli yang cocok dengan filter ini." />
                        @else
                            <div class="grid gap-4 md:grid-cols-2">
                                @foreach ($reviews as $review)
                                    <article class="flex flex-col justify-between rounded-2xl border border-line bg-white p-5 transition hover:border-forest/25">
                                        <div>
                                            <div class="flex items-center justify-between gap-2">
                                                <p class="text-sm font-semibold text-forest">{{ $review->customer?->name ?? 'Pembeli' }}</p>
                                                <span class="text-[11px] text-muted">{{ $review->created_at->translatedFormat('d M Y') }}</span>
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
                                                <p class="font-semibold text-forest">Balasan {{ $product->business->name }}</p>
                                                <p class="mt-1 text-charcoal/80">{{ $review->seller_reply }}</p>
                                            </div>
                                        @endif
                                    </article>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </section>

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
