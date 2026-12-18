@extends('layouts.app')

@section('title', 'Peta UMKM Bogor — RANAYA')
@section('description', 'Temukan UMKM lokal Bogor di sekitar Anda lewat peta interaktif RANAYA.')

@push('styles')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
@endpush

@section('content')
    <div class="border-b border-line bg-white">
        <div class="container-page py-8 sm:py-10">
            <p class="eyebrow">Jelajahi sekitar</p>
            <h1 class="mt-2 font-serif text-3xl text-forest sm:text-4xl">Peta UMKM Bogor</h1>
            <p class="mt-2 max-w-2xl text-sm leading-relaxed text-muted">Filter kategori, status buka, atau nama toko—peta dan daftar UMKM diperbarui seketika.</p>
        </div>
    </div>

    <div class="container-page py-8">
        <form
            method="GET"
            action="{{ route('map.index') }}"
            data-realtime-filter
            data-realtime-target="#map-pills,#map-directory,#map-data"
            data-realtime-sync="true"
            class="mb-6 flex flex-col gap-3 rounded-2xl border border-line bg-white p-4 shadow-soft lg:flex-row lg:items-center lg:justify-between"
        >
            <div id="map-pills" class="flex flex-wrap gap-2">
                <a href="{{ route('map.index', array_filter(['q' => $search ?: null, 'buka' => $openOnly ? 1 : null])) }}" data-realtime-link="#map-pills,#map-directory,#map-data" class="{{ ! $selectedCategory ? 'pill-filter-active' : 'pill-filter' }}">Semua kategori</a>
                @foreach ($categories as $category)
                    <a href="{{ route('map.index', array_filter(['kategori' => $category->slug, 'q' => $search ?: null, 'buka' => $openOnly ? 1 : null])) }}" data-realtime-link="#map-pills,#map-directory,#map-data" class="{{ $selectedCategory?->id === $category->id ? 'pill-filter-active' : 'pill-filter' }}">{{ $category->name }}</a>
                @endforeach
            </div>

            <div class="flex flex-wrap items-center gap-3">
                @if ($selectedCategory)
                    <input type="hidden" name="kategori" value="{{ $selectedCategory->slug }}">
                @endif
                <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-line bg-ivory px-3 py-2 text-xs font-medium text-charcoal">
                    <input type="checkbox" name="buka" value="1" class="h-4 w-4 rounded border-line text-forest focus:ring-forest/30" @checked($openOnly)>
                    Buka sekarang
                </label>
                <div class="relative">
                    <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-muted" />
                    <input id="map-search-input" type="search" name="q" value="{{ $search }}" placeholder="Cari toko atau kota..." class="input w-56 py-2 pl-9 text-xs" aria-label="Cari UMKM di peta">
                </div>
            </div>
        </form>

        <div class="grid gap-6 lg:grid-cols-[1.25fr_0.75fr]">
            <div class="overflow-hidden rounded-3xl border border-line bg-white shadow-soft">
                <div id="umkm-map" class="h-[24rem] w-full sm:h-[34rem]" role="application" aria-label="Peta UMKM Bogor"></div>
            </div>

            <div id="map-directory" class="card flex h-[34rem] flex-col overflow-hidden">
                <div class="border-b border-line px-5 py-4">
                    <h2 class="font-serif text-xl text-forest">{{ $businesses->count() }} UMKM ditemukan</h2>
                    <p class="text-xs text-muted">Klik kartu untuk mengunjungi halaman toko.</p>
                </div>

                @if ($businesses->isEmpty())
                    <div class="flex flex-1 items-center justify-center p-6">
                        <x-empty-state icon="map-pin" title="Tidak ada UMKM cocok" description="Coba ubah kata kunci atau pilih semua kategori." />
                    </div>
                @else
                    <div class="flex-1 divide-y divide-line/70 overflow-y-auto">
                        @foreach ($businesses as $business)
                            <a href="{{ route('businesses.show', $business) }}" class="flex items-start gap-3 p-4 transition-colors hover:bg-ivory/80">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-sage font-serif text-lg text-forest">{{ mb_strtoupper(mb_substr($business->name, 0, 1)) }}</span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <p class="truncate text-sm font-semibold text-forest">{{ $business->name }}</p>
                                        @if ($business->is_on_holiday)
                                            <span class="rounded-full bg-amber/15 px-2 py-0.5 text-[10px] font-semibold text-amber-700">Libur</span>
                                        @endif
                                    </div>
                                    <p class="mt-0.5 text-xs text-muted">{{ $business->category?->name }} · {{ $business->city }} · {{ $business->products_count }} produk</p>
                                    @if ($business->address)
                                        <p class="mt-1 line-clamp-1 text-xs text-muted">{{ $business->address }}</p>
                                    @endif
                                    @if ($business->averageRating())
                                        <p class="mt-1 flex items-center gap-1 text-xs text-muted"><x-stars :rating="$business->averageRating()" class="h-3 w-3" /> {{ number_format($business->averageRating(), 1, ',', '.') }} ({{ $business->reviewsCount() }})</p>
                                    @endif
                                </div>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <script id="map-data" type="application/json">@json($markers)</script>
    </div>
@endsection

@push('scripts')
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const mapElement = document.getElementById('umkm-map');
            if (!mapElement || typeof L === 'undefined') return;

            const map = L.map(mapElement).setView([-6.595038, 106.816635], 12);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
            }).addTo(map);

            const layer = L.layerGroup().addTo(map);

            const renderMarkers = () => {
                layer.clearLayers();
                const dataEl = document.getElementById('map-data');
                const markers = dataEl ? JSON.parse(dataEl.textContent || '[]') : [];
                const bounds = [];

                markers.forEach((marker) => {
                    const popup = document.createElement('div');
                    popup.className = 'space-y-1';

                    const title = document.createElement('a');
                    title.href = marker.url;
                    title.textContent = marker.name;
                    title.className = 'font-semibold text-forest underline';
                    popup.appendChild(title);

                    const meta = document.createElement('p');
                    meta.className = 'text-xs text-muted';
                    meta.textContent = [marker.category, marker.city].filter(Boolean).join(' · ');
                    popup.appendChild(meta);

                    if (marker.address) {
                        const address = document.createElement('p');
                        address.className = 'text-xs';
                        address.textContent = marker.address;
                        popup.appendChild(address);
                    }

                    if (marker.rating) {
                        const rating = document.createElement('p');
                        rating.className = 'text-xs';
                        rating.textContent = `${marker.rating} / 5 (${marker.reviews} ulasan)`;
                        popup.appendChild(rating);
                    }

                    L.marker([marker.lat, marker.lng]).addTo(layer).bindPopup(popup);
                    bounds.push([marker.lat, marker.lng]);
                });

                if (bounds.length > 1) {
                    map.fitBounds(bounds, { padding: [40, 40], maxZoom: 14 });
                } else if (bounds.length === 1) {
                    map.setView(bounds[0], 15);
                }
            };

            renderMarkers();
            window.addEventListener('ranaya:realtime-updated', renderMarkers);
        });
    </script>
@endpush
