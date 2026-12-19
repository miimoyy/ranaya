@extends('layouts.app')

@section('title', 'RANAYA — Local Roots. Greater Possibilities.')
@section('description', 'Platform UMKM Bogor: temukan produk lokal, ajukan permintaan dalam jumlah besar, dan tumbuh bersama UMKM lokal.')

@section('content')
    <section class="relative overflow-hidden border-b border-line bg-gradient-to-b from-ivory via-ivory to-white">
        <div class="container-page grid items-center gap-10 py-12 lg:grid-cols-[1.08fr_0.92fr] lg:py-20">
            <div class="animate-rise">
                <span class="inline-flex items-center gap-2 rounded-full border border-forest/15 bg-white px-3.5 py-1.5 text-xs font-semibold text-forest shadow-sm">
                    <span class="h-2 w-2 rounded-full bg-amber"></span>
                    {{ $cms['hero_eyebrow'] }}
                </span>

                <h1 class="mt-6 font-serif text-4xl leading-[1.06] tracking-tight text-forest sm:text-5xl xl:text-6xl">
                    {{ $cms['hero_title'] }} <span class="text-amber-600">{{ $cms['hero_highlight'] }}</span>
                </h1>

                <p class="mt-5 max-w-xl text-base leading-relaxed text-charcoal/75 sm:text-lg">
                    {{ $cms['hero_subtitle'] }}
                </p>

                <form method="GET" action="{{ route('catalog.index') }}" class="mt-7 flex max-w-xl items-center gap-2 rounded-2xl border border-forest/20 bg-white p-2 shadow-soft">
                    <div class="relative flex-1">
                        <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
                        <input type="search" name="q" placeholder="Cari lapis talas, kopi Bogor, hampers, atau nama toko..." class="w-full rounded-xl bg-transparent py-2.5 pl-10 pr-3 text-sm text-charcoal placeholder:text-muted/70 focus:outline-none" aria-label="Cari produk di beranda">
                    </div>
                    <button type="submit" class="btn-primary px-5 py-2.5 text-xs sm:text-sm">Cari</button>
                </form>

                <div class="mt-4 flex flex-wrap items-center gap-2 text-xs">
                    <span class="text-muted">Populer:</span>
                    @foreach ($categories->take(4) as $popularCategory)
                        <a href="{{ route('catalog.index', ['kategori' => $popularCategory->slug]) }}" class="rounded-full border border-line bg-white px-3 py-1 font-medium text-charcoal/80 transition hover:border-forest/35 hover:text-forest">
                            {{ $popularCategory->name }}
                        </a>
                    @endforeach
                </div>

                <div class="mt-7 flex flex-wrap gap-3">
                    <a href="{{ $cms['hero_primary_cta_url'] }}" class="btn-primary">
                        <x-icon name="shopping-bag" class="h-4 w-4" /> {{ $cms['hero_primary_cta_text'] }}
                    </a>
                    @if (! auth()->check() || auth()->user()->isCustomer())
                        <a href="{{ $cms['hero_secondary_cta_url'] }}" class="btn-outline bg-white">
                            <x-icon name="clipboard-list" class="h-4 w-4" /> {{ $cms['hero_secondary_cta_text'] }}
                        </a>
                    @else
                        <x-demand-link class="btn-outline bg-white" />
                    @endif
                </div>

                <dl class="mt-10 grid max-w-lg grid-cols-3 gap-6 border-t border-line pt-6">
                    <div>
                        <dt class="text-xs text-muted">UMKM terverifikasi</dt>
                        <dd class="mt-1 font-serif text-2xl text-forest sm:text-3xl" data-count-up="{{ $approvedBusinessCount }}">{{ $approvedBusinessCount }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted">Produk aktif</dt>
                        <dd class="mt-1 font-serif text-2xl text-forest sm:text-3xl" data-count-up="{{ $activeProductCount }}">{{ $activeProductCount }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted">Permintaan terbuka</dt>
                        <dd class="mt-1 font-serif text-2xl text-forest sm:text-3xl" data-count-up="{{ $openDemandCount }}">{{ $openDemandCount }}</dd>
                    </div>
                </dl>
            </div>

            <div class="relative animate-rise space-y-4">
                <div class="absolute -inset-6 -z-10 rounded-[36px] bg-sage/45 blur-sm" aria-hidden="true"></div>

                @if (! empty($cms['hero_image_path']))
                    <div class="overflow-hidden rounded-3xl border border-line bg-white shadow-soft">
                        <img src="{{ Storage::url($cms['hero_image_path']) }}" alt="{{ $cms['hero_title'] }}" class="h-48 w-full object-cover sm:h-56" />
                    </div>
                @endif

                <div class="overflow-hidden rounded-3xl bg-forest p-6 text-ivory shadow-soft transition-transform duration-300 hover:-translate-y-0.5 sm:p-8">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-[11px] font-semibold uppercase tracking-[0.2em] text-amber">{{ $cms['hero_card_eyebrow'] }}</p>
                            <h2 class="mt-2 font-serif text-2xl leading-snug sm:text-3xl">{{ $cms['hero_card_title'] }}</h2>
                        </div>
                        <span class="shrink-0 rounded-full bg-ivory/15 px-3 py-1 text-[11px] font-semibold text-ivory ring-1 ring-ivory/20">Khusus acara &amp; B2B</span>
                    </div>

                    <p class="mt-3 text-sm leading-relaxed text-ivory/75">
                        {{ $cms['hero_card_desc'] }}
                    </p>

                    <div class="mt-5 grid grid-cols-3 gap-3 rounded-2xl bg-white/10 p-4 text-xs backdrop-blur-sm">
                        <div>
                            <p class="text-ivory/60">{{ $cms['hero_step_1_label'] }}</p>
                            <p class="mt-1 font-semibold">{{ $cms['hero_step_1_value'] }}</p>
                        </div>
                        <div>
                            <p class="text-ivory/60">{{ $cms['hero_step_2_label'] }}</p>
                            <p class="mt-1 font-semibold">{{ $cms['hero_step_2_value'] }}</p>
                        </div>
                        <div>
                            <p class="text-ivory/60">{{ $cms['hero_step_3_label'] }}</p>
                            <p class="mt-1 font-semibold">{{ $cms['hero_step_3_value'] }}</p>
                        </div>
                    </div>

                    <div class="mt-6 flex flex-wrap items-center justify-between gap-3 border-t border-ivory/15 pt-4">
                        <span class="text-xs text-ivory/75">Mulai dari hampers, konsumsi, hingga suvenir</span>
                        <x-demand-link class="inline-flex items-center gap-1.5 rounded-xl bg-amber px-4 py-2 text-xs font-semibold text-forest-800 transition-all hover:bg-amber-600 active:scale-[0.98]" icon="arrow-right" />
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="animate-float rounded-2xl border border-line bg-white p-4 shadow-soft">
                        <div class="flex items-center gap-2 text-xs font-semibold text-forest">
                            <x-icon name="shield-check" class="h-4 w-4 text-amber" />
                            {{ $cms['hero_floating_title'] }}
                        </div>
                        <p class="mt-1.5 text-xs leading-relaxed text-muted">{{ $cms['hero_floating_desc'] }}</p>
                    </div>
                    <div class="animate-float-delayed rounded-2xl border border-line bg-white p-4 shadow-soft">
                        <div class="flex items-center gap-2 text-xs font-semibold text-forest">
                            <x-icon name="store" class="h-4 w-4 text-amber" />
                            Pesanan Multi-UMKM
                        </div>
                        <p class="mt-1.5 text-xs leading-relaxed text-muted">Untuk pesanan lintas toko: satu pesanan, pembayaran per UMKM secara transparan.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    @if (! empty($cms['event_section_enabled']) && isset($activeEvents) && $activeEvents->isNotEmpty())
        <section class="border-b border-amber/30 bg-gradient-to-r from-amber/15 via-ivory to-sage/30">
            <div class="container-page py-8">
                <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                    <div>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-forest px-3 py-1 text-[10px] font-bold uppercase tracking-widest text-amber">
                            <x-icon name="sparkles" class="h-3 w-3" /> Event Tahunan Resmi
                        </span>
                        <h2 class="mt-2 font-serif text-2xl text-forest sm:text-3xl">{{ $cms['event_section_title'] }}</h2>
                        <p class="mt-1 text-sm text-charcoal/75">{{ $cms['event_section_subtitle'] }}</p>
                    </div>
                    <a href="{{ route('catalog.index') }}" class="btn-outline bg-white !py-2 !text-xs self-start sm:self-auto">
                        Belanja Produk Event <x-icon name="arrow-right" class="h-3.5 w-3.5" />
                    </a>
                </div>

                <div class="mt-5 grid gap-4 md:grid-cols-3">
                    @foreach ($activeEvents as $event)
                        <div class="card flex flex-col justify-between gap-3 border-amber/40 bg-white p-5 shadow-xs">
                            <div>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="badge-amber">{{ $event->event_badge ?: 'Event Tahunan' }}</span>
                                    <span class="text-[11px] font-semibold text-forest">{{ $event->participating_businesses_count }} UMKM bergabung</span>
                                </div>
                                <h3 class="mt-3 font-serif text-xl text-forest">{{ $event->event_title ?: $event->name }}</h3>
                                @if ($event->event_tagline)
                                    <p class="mt-1 text-xs leading-relaxed text-muted">{{ $event->event_tagline }}</p>
                                @endif
                            </div>

                            <div class="flex items-center justify-between gap-3 rounded-xl border border-dashed border-forest/25 bg-ivory/70 px-3.5 py-2.5" x-data="{ copied: false }">
                                <div>
                                    <p class="text-[10px] font-semibold uppercase tracking-wider text-muted">
                                        {{ $event->type === 'percent' ? 'Diskon '.number_format((float) $event->value, 0).'%' : 'Potongan Rp'.number_format((float) $event->value, 0, ',', '.') }}
                                        @if ((float) $event->min_order > 0) · Min. Rp{{ number_format((float) $event->min_order, 0, ',', '.') }} @endif
                                    </p>
                                    <p class="font-mono text-sm font-bold tracking-wider text-forest">{{ $event->code }}</p>
                                </div>
                                <button
                                    type="button"
                                    @click="navigator.clipboard?.writeText('{{ $event->code }}'); copied = true; setTimeout(() => copied = false, 2000)"
                                    class="rounded-lg bg-forest px-3 py-1.5 text-[11px] font-semibold text-ivory transition hover:bg-forest-dark"
                                >
                                    <span x-show="!copied">Salin Kode</span>
                                    <span x-show="copied" x-cloak>Tersalin!</span>
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    <section class="container-page reveal py-14 sm:py-16">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            <div>
                <p class="eyebrow">Kategori pilihan</p>
                <h2 class="section-title mt-2">Jelajahi karya lokal Bogor</h2>
            </div>
            <a href="{{ route('catalog.index') }}" class="link inline-flex items-center gap-1 text-sm">Semua kategori <x-icon name="arrow-right" class="h-4 w-4" /></a>
        </div>

        <div class="mt-8 grid grid-cols-2 gap-3.5 sm:grid-cols-3 lg:grid-cols-6">
            @foreach ($categories as $category)
                <a href="{{ route('catalog.index', ['kategori' => $category->slug]) }}" class="group flex flex-col justify-between gap-4 rounded-2xl border border-line bg-white p-4 transition duration-300 hover:-translate-y-0.5 hover:border-forest/30 hover:shadow-soft">
                    <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-sage text-forest transition-colors group-hover:bg-forest group-hover:text-ivory">
                        <x-icon :name="$category->icon ?? 'package'" class="h-5 w-5" />
                    </span>
                    <div>
                        <span class="block text-sm font-semibold text-charcoal group-hover:text-forest">{{ $category->name }}</span>
                        <span class="mt-0.5 block text-xs text-muted">{{ $category->products_count }} produk</span>
                    </div>
                </a>
            @endforeach
        </div>
    </section>

    <section class="container-page reveal pb-14 sm:pb-16">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            <div>
                <p class="eyebrow">Kurasi minggu ini</p>
                <h2 class="section-title mt-2">Produk unggulan UMKM</h2>
                <p class="mt-1.5 text-sm text-muted">Klik produk untuk melihat varian, komentar diskusi, ulasan pembeli, dan beli langsung.</p>
            </div>
            <div class="flex items-center gap-3">
                <a href="{{ route('catalog.index', ['promo' => 1]) }}" class="pill-filter">Promo diskon</a>
                <a href="{{ route('catalog.index') }}" class="link inline-flex items-center gap-1 text-sm">Katalog lengkap <x-icon name="arrow-right" class="h-4 w-4" /></a>
            </div>
        </div>

        @if ($products->isEmpty())
            <div class="mt-8">
                <x-empty-state icon="package" title="Belum ada produk" description="Produk UMKM akan tampil di sini setelah ditambahkan dan diverifikasi." />
            </div>
        @else
            <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($products as $product)
                    <x-product-card :product="$product" />
                @endforeach
            </div>
        @endif
    </section>

    @if ($bundles->isNotEmpty())
        <section class="container-page reveal pb-14 sm:pb-16">
            <div class="rounded-3xl border border-forest/15 bg-sage/40 p-6 sm:p-9">
                <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                    <div>
                        <p class="eyebrow">Kolaborasi UMKM Bogor</p>
                        <h2 class="section-title mt-2">Paket bundling spesial lintas pelaku usaha</h2>
                        <p class="mt-2 max-w-2xl text-sm text-muted">Hampers dan paket hadiah hasil kolaborasi antar-UMKM dengan harga lebih hemat.</p>
                    </div>
                    <a href="{{ route('catalog.index') }}" class="link shrink-0 inline-flex items-center gap-1 text-sm">Jelajahi katalog <x-icon name="arrow-right" class="h-4 w-4" /></a>
                </div>

                <div class="mt-6 grid gap-5 md:grid-cols-3">
                    @foreach ($bundles as $bundle)
                        @php
                            $normalPrice = $bundle->normalPrice();
                            $savings = max(0, $normalPrice - (float) $bundle->bundle_price);
                            $bundleHasHoliday = $bundle->business->is_on_holiday || $bundle->partnerBusiness?->is_on_holiday;
                        @endphp
                        <article class="flex h-full flex-col justify-between rounded-2xl border border-line bg-white p-5 shadow-soft">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="badge-forest">{{ $bundle->business->name }}</span>
                                    @if ($bundle->partnerBusiness)
                                        <span class="badge-sage">+ {{ $bundle->partnerBusiness->name }}</span>
                                    @endif
                                    @if ($savings > 0)
                                        <span class="badge-amber">Hemat {{ rupiah($savings) }}</span>
                                    @endif
                                </div>

                                <h3 class="mt-3 font-serif text-xl text-forest">{{ $bundle->name }}</h3>
                                @if ($bundle->description)
                                    <p class="mt-1.5 line-clamp-2 text-xs leading-relaxed text-muted">{{ $bundle->description }}</p>
                                @endif

                                <ul class="mt-4 space-y-1.5 border-t border-line pt-3 text-xs text-charcoal/80">
                                    @foreach ($bundle->items->take(3) as $bundleItem)
                                        <li class="flex items-center justify-between gap-2">
                                            <span class="truncate">{{ $bundleItem->quantity }}× {{ $bundleItem->product?->name ?? 'Produk' }}</span>
                                            <span class="shrink-0 text-muted">{{ rupiah(($bundleItem->product?->price ?? 0) * $bundleItem->quantity) }}</span>
                                        </li>
                                    @endforeach
                                    @if ($bundle->items->count() > 3)
                                        <li class="text-[11px] text-muted">+{{ $bundle->items->count() - 3 }} produk lainnya</li>
                                    @endif
                                </ul>
                            </div>

                            <div class="mt-5 flex items-end justify-between gap-3 border-t border-line pt-4">
                                <div>
                                    @if ($normalPrice > (float) $bundle->bundle_price)
                                        <p class="text-[11px] text-muted line-through">{{ rupiah($normalPrice) }}</p>
                                    @endif
                                    <p class="text-lg font-semibold text-forest">{{ rupiah($bundle->bundle_price) }}</p>
                                </div>

                                @if (auth()->check() && auth()->user()->isCustomer())
                                    @if ($bundleHasHoliday)
                                        <span class="badge-amber">Toko sedang libur</span>
                                    @else
                                        <form method="POST" action="{{ route('bundles.cart', $bundle) }}">
                                            @csrf
                                            <button type="submit" class="btn-primary px-3.5 py-2 text-xs">
                                                <x-icon name="shopping-bag" class="h-3.5 w-3.5" /> Simpan ke keranjang
                                            </button>
                                        </form>
                                    @endif
                                @else
                                    <a href="{{ route('businesses.show', $bundle->business) }}" class="btn-outline px-3.5 py-2 text-xs">Lihat toko</a>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    <section class="reveal border-y border-line bg-white">
        <div class="container-page grid gap-8 py-14 md:grid-cols-3">
            <div class="rounded-2xl border border-line/70 bg-ivory/60 p-6">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-sage text-forest"><x-icon name="search" class="h-5 w-5" /></span>
                <h3 class="mt-4 font-serif text-xl text-forest">{{ $cms['pillar_1_title'] }}</h3>
                <p class="mt-2 text-sm leading-relaxed text-muted">{{ $cms['pillar_1_desc'] }}</p>
            </div>
            <div class="rounded-2xl border border-line/70 bg-ivory/60 p-6">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-sage text-forest"><x-icon name="clipboard-list" class="h-5 w-5" /></span>
                <h3 class="mt-4 font-serif text-xl text-forest">{{ $cms['pillar_2_title'] }}</h3>
                <p class="mt-2 text-sm leading-relaxed text-muted">{{ $cms['pillar_2_desc'] }}</p>
            </div>
            <div class="rounded-2xl border border-line/70 bg-ivory/60 p-6">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-sage text-forest"><x-icon name="shield-check" class="h-5 w-5" /></span>
                <h3 class="mt-4 font-serif text-xl text-forest">{{ $cms['pillar_3_title'] }}</h3>
                <p class="mt-2 text-sm leading-relaxed text-muted">{{ $cms['pillar_3_desc'] }}</p>
            </div>
        </div>
    </section>

    <section class="container-page reveal py-14 sm:py-16">
        <div class="rounded-3xl border border-line bg-white p-6 sm:p-10">
            <div class="flex flex-col justify-between gap-5 sm:flex-row sm:items-end">
                <div class="max-w-2xl">
                    <p class="eyebrow">Analitik Usaha</p>
                    <h2 class="section-title mt-2">Bukan chat. Keputusan usaha yang lebih jelas.</h2>
                    <p class="mt-3 text-sm leading-relaxed text-muted">Dashboard UMKM menganalisis penjualan, stok, dan permintaan dari data usaha Anda sendiri. Semua saran bersifat membantu—harga dan keputusan final tetap milik pemilik usaha.</p>
                </div>
                @if (auth()->check() && auth()->user()->isUmkm())
                    <a href="{{ route('umkm.dashboard') }}" class="btn-primary shrink-0">Buka Analitik Usaha</a>
                @elseif (! auth()->check())
                    <a href="{{ route('register', ['role' => 'umkm']) }}" class="btn-primary shrink-0">Mulai sebagai UMKM</a>
                @endif
            </div>

            <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-2xl bg-ivory p-5">
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-sage text-forest"><x-icon name="package" class="h-5 w-5" /></span>
                    <h3 class="mt-4 text-sm font-semibold text-forest">Prediksi stok</h3>
                    <p class="mt-1.5 text-xs leading-relaxed text-muted">Perkiraan stok habis dan jumlah restock dari rata-rata penjualan 7–30 hari.</p>
                </div>
                <div class="rounded-2xl bg-ivory p-5">
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-sage text-forest"><x-icon name="trending-up" class="h-5 w-5" /></span>
                    <h3 class="mt-4 text-sm font-semibold text-forest">Laku vs mati</h3>
                    <p class="mt-1.5 text-xs leading-relaxed text-muted">Produk mana yang layak dijual, perlu diskon, atau dihentikan sementara.</p>
                </div>
                <div class="rounded-2xl bg-ivory p-5">
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-sage text-forest"><x-icon name="banknote" class="h-5 w-5" /></span>
                    <h3 class="mt-4 text-sm font-semibold text-forest">Prediksi penjualan</h3>
                    <p class="mt-1.5 text-xs leading-relaxed text-muted">Perkiraan permintaan 7 dan 30 hari ke depan untuk menyiapkan produksi.</p>
                </div>
                <div class="rounded-2xl bg-ivory p-5">
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-sage text-forest"><x-icon name="sparkles" class="h-5 w-5" /></span>
                    <h3 class="mt-4 text-sm font-semibold text-forest">Harga &amp; bundling</h3>
                    <p class="mt-1.5 text-xs leading-relaxed text-muted">Saran harga dari target margin, plus paket produk yang sering dibeli bersama.</p>
                </div>
            </div>

            <p class="mt-6 flex items-start gap-2 text-xs leading-relaxed text-muted"><x-icon name="info" class="mt-0.5 h-3.5 w-3.5 shrink-0" /> Analitik Usaha tidak pernah menimpa harga jual Anda. Saran harga hanya tampil sebagai hint saat menambah atau mengubah produk.</p>
        </div>
    </section>

    <section class="container-page pb-16">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            <div>
                <p class="eyebrow">Kenalan dengan pelakunya</p>
                <h2 class="section-title mt-2">UMKM terverifikasi di RANAYA</h2>
            </div>
            <div class="flex items-center gap-4">
                <a href="{{ route('map.index') }}" class="link inline-flex items-center gap-1 text-sm">Lihat di peta <x-icon name="map-pin" class="h-4 w-4" /></a>
                @guest
                    <a href="{{ route('register', ['role' => 'umkm']) }}" class="link inline-flex items-center gap-1 text-sm">Gabung UMKM <x-icon name="arrow-right" class="h-4 w-4" /></a>
                @endguest
            </div>
        </div>

        @if ($businesses->isEmpty())
            <div class="mt-8">
                <x-empty-state icon="store" title="Belum ada UMKM terverifikasi" description="UMKM yang lolos verifikasi admin akan tampil di sini." />
            </div>
        @else
            <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($businesses as $business)
                    <a href="{{ route('businesses.show', $business) }}" class="card group flex flex-col gap-4 p-5 transition duration-300 hover:-translate-y-0.5 hover:border-forest/25">
                        <div class="flex items-center gap-3">
                            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-sage font-serif text-lg text-forest">{{ mb_strtoupper(mb_substr($business->name, 0, 1)) }}</span>
                            <div class="min-w-0">
                                <p class="truncate font-semibold text-forest">{{ $business->name }}</p>
                                <p class="truncate text-xs text-muted">{{ $business->category?->name }} · {{ $business->city }}</p>
                            </div>
                        </div>
                        <p class="line-clamp-2 text-sm leading-relaxed text-muted">{{ $business->description ?: 'UMKM lokal Bogor yang terverifikasi di RANAYA.' }}</p>
                        @if ($business->reviewsCount() > 0)
                            <p class="flex items-center gap-1 text-xs font-medium text-charcoal"><x-icon name="star" class="h-3 w-3 text-amber" /> {{ number_format($business->averageRating(), 1, ',', '.') }} ({{ $business->reviewsCount() }})</p>
                        @endif
                        <p class="mt-auto flex items-center justify-between text-xs font-semibold text-forest">
                            <span>{{ $business->products_count }} produk</span>
                            <span class="flex items-center gap-1">Kunjungi <x-icon name="arrow-up-right" class="h-3.5 w-3.5" /></span>
                        </p>
                    </a>
                @endforeach
            </div>
        @endif
    </section>
@endsection
