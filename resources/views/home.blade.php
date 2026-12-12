@extends('layouts.app')

@section('title', 'RANAYA — Local Roots. Greater Possibilities.')
@section('description', 'Platform UMKM Bogor: temukan produk lokal, ajukan permintaan dalam jumlah besar, dan kelola usaha dalam satu dashboard.')

@section('content')
    <section class="border-b border-line">
        <div class="container-page grid items-center gap-12 py-14 lg:grid-cols-[1.05fr_0.95fr] lg:py-20">
            <div class="animate-rise">
                <span class="inline-flex items-center gap-2 rounded-full border border-forest/15 bg-white px-3.5 py-1.5 text-xs font-semibold text-forest">
                    <span class="h-1.5 w-1.5 rounded-full bg-amber"></span>
                    UMKM lokal Bogor · Demand-to-Production Matching
                </span>

                <h1 class="mt-6 font-serif text-4xl leading-[1.08] text-forest sm:text-5xl xl:text-6xl">
                    Dari Bogor,<br>
                    untuk <span class="text-amber-600">tumbuh</span> bersama.
                </h1>

                <p class="mt-6 max-w-xl text-base leading-relaxed text-charcoal/75 sm:text-lg">
                    RANAYA menghubungkan pelaku usaha, konsumen, dan komunitas. Belanja produk lokal, ajukan kebutuhan dalam jumlah besar, lalu biarkan UMKM yang tepat menawar.
                </p>

                <div class="mt-8 flex flex-wrap gap-3">
                    <a href="{{ route('catalog.index') }}" class="btn-primary">
                        <x-icon name="shopping-bag" class="h-4 w-4" /> Jelajahi katalog
                    </a>
                    <a href="{{ route('demands.create') }}" class="btn-outline">
                        <x-icon name="clipboard-list" class="h-4 w-4" /> Ajukan permintaan
                    </a>
                </div>

                <dl class="mt-10 grid max-w-lg grid-cols-3 gap-6 border-t border-line pt-6">
                    <div>
                        <dt class="text-xs text-muted">UMKM terverifikasi</dt>
                        <dd class="mt-1 font-serif text-2xl text-forest">{{ $approvedBusinessCount }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted">Produk aktif</dt>
                        <dd class="mt-1 font-serif text-2xl text-forest">{{ $activeProductCount }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted">Permintaan terbuka</dt>
                        <dd class="mt-1 font-serif text-2xl text-forest">{{ $openDemandCount }}</dd>
                    </div>
                </dl>
            </div>

            <div class="relative animate-rise">
                <div class="absolute -inset-4 rounded-[32px] bg-sage/50" aria-hidden="true"></div>

                <div class="relative overflow-hidden rounded-3xl bg-forest p-6 text-ivory sm:p-8">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-[11px] font-semibold uppercase tracking-[0.2em] text-amber">Ilustrasi alur</p>
                            <h2 class="mt-2 font-serif text-2xl leading-snug sm:text-3xl">100 hampers untuk acara kantor</h2>
                        </div>
                        <span class="rounded-full bg-ivory/10 px-2.5 py-1 text-[11px] font-semibold text-ivory/80">Terbuka</span>
                    </div>

                    <dl class="mt-6 grid grid-cols-3 gap-3 border-y border-ivory/15 py-4 text-sm">
                        <div>
                            <dt class="text-[11px] uppercase tracking-wide text-ivory/50">Jumlah</dt>
                            <dd class="mt-1 font-semibold">100 kotak</dd>
                        </div>
                        <div>
                            <dt class="text-[11px] uppercase tracking-wide text-ivory/50">Deadline</dt>
                            <dd class="mt-1 font-semibold">7 hari</dd>
                        </div>
                        <div>
                            <dt class="text-[11px] uppercase tracking-wide text-ivory/50">Kota</dt>
                            <dd class="mt-1 font-semibold">Bogor</dd>
                        </div>
                    </dl>

                    <ol class="mt-5 space-y-3 text-sm text-ivory/75">
                        <li class="flex items-start gap-3">
                            <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-amber/20 text-[10px] font-bold text-amber">1</span>
                            Customer mengajukan permintaan dengan budget dan deadline.
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-amber/20 text-[10px] font-bold text-amber">2</span>
                            UMKM dengan kategori dan kota yang cocok mengirim penawaran.
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-amber/20 text-[10px] font-bold text-amber">3</span>
                            Penawaran terpilih otomatis menjadi pesanan. Produksi baru dimulai.
                        </li>
                    </ol>
                </div>

                <div class="absolute -bottom-6 -left-2 hidden w-56 rounded-2xl border border-line bg-white p-4 shadow-soft sm:block">
                    <p class="text-[10px] font-semibold uppercase tracking-[0.16em] text-muted">Satu checkout</p>
                    <p class="mt-1 text-sm font-semibold text-forest">Balon + kue + konsumsi</p>
                    <p class="mt-1 text-xs leading-relaxed text-muted">Pesanan gabungan dari beberapa UMKM, satu pembayaran.</p>
                </div>
            </div>
        </div>
    </section>

    <section class="container-page py-14 sm:py-16">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            <div>
                <p class="eyebrow">Kategori lokal</p>
                <h2 class="section-title mt-2">Mulai dari kebutuhan Anda</h2>
            </div>
            <a href="{{ route('catalog.index') }}" class="link inline-flex items-center gap-1 text-sm">Lihat semua produk <x-icon name="arrow-right" class="h-4 w-4" /></a>
        </div>

        <div class="mt-8 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            @foreach ($categories as $category)
                <a href="{{ route('catalog.index', ['kategori' => $category->slug]) }}" class="group flex flex-col gap-3 rounded-2xl border border-line bg-white p-4 transition-colors hover:border-forest/25 hover:bg-sage/30">
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-sage text-forest transition-colors group-hover:bg-forest group-hover:text-ivory">
                        <x-icon :name="$category->icon ?? 'package'" class="h-5 w-5" />
                    </span>
                    <span>
                        <span class="block text-sm font-semibold text-charcoal">{{ $category->name }}</span>
                        <span class="mt-0.5 block text-xs text-muted">{{ $category->products_count }} produk</span>
                    </span>
                </a>
            @endforeach
        </div>
    </section>

    <section class="container-page pb-14 sm:pb-16">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            <div>
                <p class="eyebrow">Pilihan minggu ini</p>
                <h2 class="section-title mt-2">Produk dari UMKM Bogor</h2>
            </div>
            <a href="{{ route('catalog.index') }}" class="link inline-flex items-center gap-1 text-sm">Katalog lengkap <x-icon name="arrow-right" class="h-4 w-4" /></a>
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

    <section class="border-y border-line bg-white">
        <div class="container-page grid gap-10 py-14 md:grid-cols-3">
            <div>
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-sage text-forest"><x-icon name="search" class="h-5 w-5" /></span>
                <h3 class="mt-4 font-serif text-xl text-forest">Discover</h3>
                <p class="mt-2 text-sm leading-relaxed text-muted">Temukan produk lokal lewat katalog yang bisa dicari dan difilter. Lihat profil usaha sebelum membeli.</p>
            </div>
            <div>
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-sage text-forest"><x-icon name="layout-dashboard" class="h-5 w-5" /></span>
                <h3 class="mt-4 font-serif text-xl text-forest">Manage</h3>
                <p class="mt-2 text-sm leading-relaxed text-muted">Kelola produk, stok, pesanan, dan catatan keuangan. Status pesanan per UMKM tetap rapi dalam satu order.</p>
            </div>
            <div>
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-sage text-forest"><x-icon name="trending-up" class="h-5 w-5" /></span>
                <h3 class="mt-4 font-serif text-xl text-forest">Grow</h3>
                <p class="mt-2 text-sm leading-relaxed text-muted">Insight penjualan, prediksi stok, dan permintaan pelanggan membantu keputusan restock dan bundling.</p>
            </div>
        </div>
    </section>

    <section class="container-page py-14 sm:py-16">
        <div class="overflow-hidden rounded-3xl bg-forest px-6 py-10 text-ivory sm:px-10 lg:flex lg:items-center lg:justify-between lg:gap-12">
            <div class="max-w-2xl">
                <p class="text-[11px] font-semibold uppercase tracking-[0.2em] text-amber">Pembeda RANAYA</p>
                <h2 class="mt-3 font-serif text-3xl leading-tight sm:text-4xl">Punya kebutuhan besar? Jangan beli dari stok kosong.</h2>
                <p class="mt-4 text-sm leading-relaxed text-ivory/70 sm:text-base">Ceritakan jumlah, budget, deadline, dan kota Anda. UMKM yang mampu memenuhi akan mengirim penawaran. Anda memilih satu, dan pesanan langsung dibuat.</p>
            </div>
            <div class="mt-7 flex flex-wrap gap-3 lg:mt-0">
                <a href="{{ route('demands.create') }}" class="btn-amber">Ajukan permintaan <x-icon name="arrow-right" class="h-4 w-4" /></a>
                <a href="{{ route('demands.index') }}" class="inline-flex items-center justify-center gap-2 rounded-xl border border-ivory/25 px-5 py-3 text-sm font-semibold text-ivory transition-colors hover:bg-ivory/10">Lihat permintaan saya</a>
            </div>
        </div>
    </section>

    <section class="container-page pb-16">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            <div>
                <p class="eyebrow">Kenalan dengan pelakunya</p>
                <h2 class="section-title mt-2">UMKM yang tumbuh di RANAYA</h2>
            </div>
            <a href="{{ route('register', ['role' => 'umkm']) }}" class="link inline-flex items-center gap-1 text-sm">Gabung sebagai UMKM <x-icon name="arrow-right" class="h-4 w-4" /></a>
        </div>

        @if ($businesses->isEmpty())
            <div class="mt-8">
                <x-empty-state icon="store" title="Belum ada UMKM terverifikasi" description="UMKM yang lolos verifikasi admin akan tampil di sini." />
            </div>
        @else
            <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($businesses as $business)
                    <a href="{{ route('businesses.show', $business) }}" class="card group flex flex-col gap-4 p-5 transition-colors hover:border-forest/25">
                        <div class="flex items-center gap-3">
                            <span class="flex h-11 w-11 items-center justify-center rounded-full bg-sage font-serif text-lg text-forest">{{ mb_strtoupper(mb_substr($business->name, 0, 1)) }}</span>
                            <div class="min-w-0">
                                <p class="truncate font-semibold text-forest">{{ $business->name }}</p>
                                <p class="truncate text-xs text-muted">{{ $business->category?->name }} · {{ $business->city }}</p>
                            </div>
                        </div>
                        <p class="line-clamp-2 text-sm leading-relaxed text-muted">{{ $business->description ?: 'UMKM lokal Bogor yang terverifikasi di RANAYA.' }}</p>
                        <p class="mt-auto flex items-center justify-between text-xs font-semibold text-forest">
                            {{ $business->products_count }} produk
                            <span class="flex items-center gap-1">Kunjungi <x-icon name="arrow-up-right" class="h-3.5 w-3.5" /></span>
                        </p>
                    </a>
                @endforeach
            </div>
        @endif
    </section>
@endsection
