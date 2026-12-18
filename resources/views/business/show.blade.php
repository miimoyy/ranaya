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
                        @if ($business->is_on_holiday)
                            <x-badge tone="amber">Sedang libur</x-badge>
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
                        <span class="inline-flex items-center gap-1"><x-icon name="users" class="h-4 w-4" /> {{ $followersCount }} pengikut</span>
                        @if ($reviewCount > 0)
                            <span class="inline-flex items-center gap-1"><x-stars :rating="$averageRating" class="h-3.5 w-3.5" /> {{ number_format($averageRating, 1, ',', '.') }} ({{ $reviewCount }} ulasan)</span>
                        @endif
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2 self-start sm:self-auto">
                    @if (! $frozen && auth()->check() && auth()->user()->isCustomer())
                        <form method="POST" action="{{ route('businesses.follow', $business) }}">
                            @csrf
                            <button type="submit" class="{{ $isFollowing ? 'btn-primary' : 'btn-outline' }} px-3.5 py-2 text-xs">
                                <x-icon name="heart" class="h-3.5 w-3.5" /> {{ $isFollowing ? 'Mengikuti' : 'Ikuti toko' }}
                            </button>
                        </form>
                        <form method="POST" action="{{ route('chat.start', $business) }}">
                            @csrf
                            <button type="submit" class="btn-outline px-3.5 py-2 text-xs">
                                <x-icon name="message-square" class="h-3.5 w-3.5" /> Chat toko
                            </button>
                        </form>
                    @endif
                    <a href="{{ route('catalog.index') }}" class="btn-outline px-3.5 py-2 text-xs"><x-icon name="arrow-left" class="h-4 w-4" /> Kembali ke katalog</a>
                </div>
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

        @if (! $frozen && $bundles->isNotEmpty())
            <section class="mb-10">
                <h2 class="font-serif text-2xl text-forest">Paket bundling spesial</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($bundles as $bundle)
                        <article class="card flex flex-col justify-between p-5">
                            <div>
                                <div class="flex items-center justify-between gap-2">
                                    <x-badge tone="amber">Paket hemat</x-badge>
                                    @if ($bundle->partnerBusiness)
                                        <span class="text-[11px] font-medium text-forest">Kolaborasi × {{ $bundle->partnerBusiness->name }}</span>
                                    @endif
                                </div>
                                <h3 class="mt-2 font-serif text-xl text-forest">{{ $bundle->name }}</h3>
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
                                    <p class="text-[11px] text-muted line-through">{{ rupiah($bundle->normalPrice()) }}</p>
                                    <p class="text-base font-semibold text-forest">{{ rupiah($bundle->bundle_price) }}</p>
                                </div>
                                @if (auth()->check() && auth()->user()->isCustomer())
                                    <form method="POST" action="{{ route('bundles.cart', $bundle) }}">
                                        @csrf
                                        <button type="submit" class="btn-primary px-3 py-2 text-xs">Tambah paket</button>
                                    </form>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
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
            <section class="mt-12 border-t border-line pt-8">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2 class="font-serif text-2xl text-forest">Ulasan pelanggan</h2>
                        <p class="mt-1 flex items-center gap-2 text-sm text-muted"><x-stars :rating="$averageRating" /> {{ number_format($averageRating, 1, ',', '.') }} dari 5 · {{ $reviewCount }} ulasan</p>
                    </div>
                </div>

                <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($reviews as $review)
                        <article class="card flex flex-col justify-between p-5">
                            <div>
                                <div class="flex items-center justify-between gap-3">
                                    <x-stars :rating="$review->rating" />
                                    <span class="text-[11px] text-muted">{{ $review->created_at->translatedFormat('d M Y') }}</span>
                                </div>
                                @if ($review->comment)
                                    <p class="mt-3 text-sm leading-relaxed text-charcoal/80">"{{ $review->comment }}"</p>
                                @else
                                    <p class="mt-3 text-sm text-muted">Pelanggan memberi rating tanpa komentar.</p>
                                @endif
                                @if ($review->photo_path)
                                    <img src="{{ Storage::disk('public')->url($review->photo_path) }}" alt="Foto ulasan" class="mt-3 h-24 w-24 rounded-xl border border-line object-cover">
                                @endif
                                @if ($review->seller_reply)
                                    <div class="mt-3 rounded-xl bg-ivory p-3 text-xs">
                                        <p class="font-semibold text-forest">Balasan {{ $business->name }}</p>
                                        <p class="mt-1 text-charcoal/80">{{ $review->seller_reply }}</p>
                                    </div>
                                @endif
                            </div>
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
