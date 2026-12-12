@extends('layouts.app')

@section('title', 'Peta UMKM Bogor — RANAYA')
@section('description', 'Temukan UMKM lokal Bogor di sekitar Anda lewat peta interaktif RANAYA.')

@push('styles')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
@endpush

@section('content')
    <div class="border-b border-line bg-white">
        <div class="container-page py-10">
            <p class="eyebrow">Jelajahi sekitar</p>
            <h1 class="mt-2 font-serif text-4xl text-forest">Peta UMKM Bogor</h1>
            <p class="mt-2 max-w-2xl text-sm leading-relaxed text-muted">Temukan UMKM terverifikasi di sekitar Anda. Klik penanda untuk membuka profil usaha, melihat produk, dan menghubungi penjual.</p>
        </div>
    </div>

    <div class="container-page py-8">
        <div class="mb-5 flex flex-wrap gap-2">
            <a href="{{ route('map.index') }}" class="{{ ! $selectedCategory ? 'border-forest bg-forest text-ivory' : 'border-line bg-white text-charcoal/70 hover:border-forest/30' }} rounded-full border px-3.5 py-1.5 text-xs font-semibold transition-colors">Semua kategori</a>
            @foreach ($categories as $category)
                <a href="{{ route('map.index', ['kategori' => $category->slug]) }}" class="{{ $selectedCategory?->id === $category->id ? 'border-forest bg-forest text-ivory' : 'border-line bg-white text-charcoal/70 hover:border-forest/30' }} rounded-full border px-3.5 py-1.5 text-xs font-semibold transition-colors">{{ $category->name }}</a>
            @endforeach
        </div>

        <div class="overflow-hidden rounded-2xl border border-line bg-white shadow-soft">
            <div id="umkm-map" class="h-[26rem] w-full sm:h-[32rem]" role="application" aria-label="Peta UMKM Bogor"></div>
        </div>

        @if ($businesses->isEmpty())
            <div class="mt-6">
                <x-empty-state icon="map-pin" title="Belum ada UMKM di peta" description="UMKM yang sudah mengisi lokasi dan terverifikasi akan muncul di sini." />
            </div>
        @else
            <section class="mt-8">
                <h2 class="font-serif text-2xl text-forest">{{ $businesses->count() }} UMKM di peta</h2>
                <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($businesses as $business)
                        <a href="{{ route('businesses.show', $business) }}" class="card flex items-start gap-3 p-4 transition-colors hover:border-forest/25">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-sage font-serif text-lg text-forest">{{ mb_strtoupper(mb_substr($business->name, 0, 1)) }}</span>
                            <div class="min-w-0">
                                <p class="truncate font-semibold text-forest">{{ $business->name }}</p>
                                <p class="mt-0.5 text-xs text-muted">{{ $business->category?->name }} · {{ $business->city }}</p>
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
            </section>
        @endif
    </div>
@endsection

@push('scripts')
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const mapElement = document.getElementById('umkm-map');

            if (!mapElement || typeof L === 'undefined') {
                return;
            }

            const markers = @json($markers);
            const map = L.map(mapElement).setView([-6.595038, 106.816635], 12);

            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
            }).addTo(map);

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

                L.marker([marker.lat, marker.lng]).addTo(map).bindPopup(popup);
                bounds.push([marker.lat, marker.lng]);
            });

            if (bounds.length > 1) {
                map.fitBounds(bounds, { padding: [40, 40], maxZoom: 14 });
            } else if (bounds.length === 1) {
                map.setView(bounds[0], 15);
            }
        });
    </script>
@endpush
