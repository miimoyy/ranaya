@extends('layouts.app')

@section('title', 'Profil & Buku Alamat — RANAYA')

@section('content')
    <div class="container-page py-10">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="eyebrow">Akun saya</p>
                <h1 class="mt-2 font-serif text-4xl text-forest">Profil &amp; pengaturan</h1>
                <p class="mt-2 text-sm text-muted">Kelola informasi akun, verifikasi email, kata sandi, dan buku alamat pengiriman.</p>
            </div>
            @if ($user->isCustomer())
                <a href="{{ route('wishlist.index') }}" class="btn-outline">
                    <x-icon name="heart" class="h-4 w-4" /> Favorit ({{ $wishlistCount }}) · Toko diikuti ({{ $followedCount }})
                </a>
            @endif
        </div>

        <div class="mt-8 grid gap-6 lg:grid-cols-2">
            <div class="space-y-6">
                <section class="card p-6">
                    <h2 class="font-serif text-xl text-forest">Informasi akun</h2>
                    <div class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-xl bg-ivory px-4 py-3 text-xs">
                        <div>
                            <span class="text-muted">Status email ({{ $user->email }}):</span>
                            @if ($user->email_verified_at)
                                <x-badge tone="forest" class="ml-1">Terverifikasi</x-badge>
                            @else
                                <x-badge tone="amber" class="ml-1">Belum terverifikasi</x-badge>
                            @endif
                        </div>
                        @if (! $user->email_verified_at)
                            <form method="POST" action="{{ route('verification.send') }}">
                                @csrf
                                <button type="submit" class="link text-xs">Kirim tautan verifikasi</button>
                            </form>
                        @endif
                    </div>

                    @if (session('demo_verify_url'))
                        <div class="mt-3 rounded-xl border border-forest/20 bg-sage/50 p-3 text-xs text-forest">
                            <p class="font-medium">Mode demo/lokal: klik tombol ini untuk memverifikasi email.</p>
                            <a href="{{ session('demo_verify_url') }}" class="btn-primary mt-2 inline-flex px-3 py-1.5 text-xs">Verifikasi email sekarang</a>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('profile.update') }}" class="mt-5 space-y-4">
                        @csrf
                        @method('PATCH')

                        <div>
                            <label for="name" class="label">Nama lengkap</label>
                            <input id="name" name="name" type="text" value="{{ old('name', $user->name) }}" class="input" required>
                            @error('name')<p class="error-text">{{ $message }}</p>@enderror
                        </div>

                        <div>
                            <label for="phone" class="label">Nomor HP / WhatsApp</label>
                            <input id="phone" name="phone" type="tel" value="{{ old('phone', $user->phone) }}" class="input" placeholder="0812xxxxxxxx">
                            @error('phone')<p class="error-text">{{ $message }}</p>@enderror
                        </div>

                        <div>
                            <label for="default_address" class="label">Alamat cepat (opsional)</label>
                            <textarea id="default_address" name="default_address" rows="2" class="input" placeholder="Dipakai otomatis jika belum memilih dari buku alamat">{{ old('default_address', $user->default_address) }}</textarea>
                            @error('default_address')<p class="error-text">{{ $message }}</p>@enderror
                        </div>

                        <button type="submit" class="btn-primary">Simpan profil</button>
                    </form>
                </section>

                <section class="card reveal p-6">
                    <h2 class="font-serif text-xl text-forest">Ubah kata sandi</h2>
                    <form method="POST" action="{{ route('profile.password') }}" class="mt-4 space-y-4" x-data="{ showPw: false }">
                        @csrf
                        @method('PATCH')

                        <div>
                            <label for="current_password" class="label">Kata sandi saat ini</label>
                            <div class="relative">
                                <input id="current_password" name="current_password" :type="showPw ? 'text' : 'password'" class="input pr-16" required>
                                <button type="button" @click="showPw = !showPw" class="absolute right-3 top-1/2 -translate-y-1/2 text-xs font-semibold text-forest hover:underline" x-text="showPw ? 'Sembunyi' : 'Lihat'">Lihat</button>
                            </div>
                            @error('current_password')<p class="error-text">{{ $message }}</p>@enderror
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="password" class="label">Kata sandi baru</label>
                                <input id="password" name="password" :type="showPw ? 'text' : 'password'" class="input" required placeholder="Minimal 8 karakter">
                                @error('password')<p class="error-text">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="password_confirmation" class="label">Konfirmasi kata sandi</label>
                                <input id="password_confirmation" name="password_confirmation" :type="showPw ? 'text' : 'password'" class="input" required>
                            </div>
                        </div>

                        <button type="submit" class="btn-outline">Perbarui kata sandi</button>
                    </form>
                </section>
            </div>

            @if ($user->isCustomer())
                <div class="space-y-6">
                    <section class="card p-6">
                        <h2 class="font-serif text-xl text-forest">Buku alamat pengiriman</h2>
                        <p class="mt-1 text-xs text-muted">Alamat dengan pin lokasi peta otomatis menghitung ongkos kirim berbasis jarak saat checkout.</p>

                        @if ($addresses->isEmpty())
                            <p class="mt-4 rounded-xl bg-ivory p-4 text-sm text-muted">Belum ada alamat tersimpan.</p>
                        @else
                            <div class="mt-4 space-y-3">
                                @foreach ($addresses as $address)
                                    <div class="rounded-xl border {{ $address->is_default ? 'border-forest bg-sage/30' : 'border-line' }} p-4" x-data="{ editing: {{ old('editing_address') == $address->id ? 'true' : 'false' }} }">
                                        <div class="flex flex-wrap items-start justify-between gap-2">
                                            <div>
                                                <div class="flex items-center gap-2">
                                                    <span class="text-sm font-semibold text-forest">{{ $address->label }}</span>
                                                    @if ($address->is_default)
                                                        <x-badge tone="forest">Utama</x-badge>
                                                    @endif
                                                    @if ($address->latitude && $address->longitude)
                                                        <x-badge tone="sage">Titik peta tersimpan</x-badge>
                                                    @endif
                                                </div>
                                                <p class="mt-1 text-sm font-medium text-charcoal">{{ $address->recipient_name }} · {{ $address->phone }}</p>
                                                <p class="mt-0.5 text-xs leading-relaxed text-muted">{{ $address->address }}, {{ $address->city }}</p>
                                            </div>

                                            <div class="flex items-center gap-2">
                                                <button type="button" @click="editing = !editing" class="btn-ghost px-2.5 py-1.5 text-xs" x-text="editing ? 'Batal edit' : 'Edit'">Edit</button>
                                                @if (! $address->is_default)
                                                    <form method="POST" action="{{ route('addresses.default', $address) }}">
                                                        @csrf
                                                        @method('PATCH')
                                                        <button type="submit" class="btn-ghost px-2.5 py-1.5 text-xs">Jadikan utama</button>
                                                    </form>
                                                @endif
                                                <x-confirm-action
                                                    :action="route('addresses.destroy', $address)"
                                                    method="DELETE"
                                                    :title="'Hapus alamat '.$address->label.'?'"
                                                    description="Alamat ini akan dihapus dari buku alamat Anda."
                                                    confirm-label="Ya, hapus"
                                                    cancel-label="Batal"
                                                    tone="danger"
                                                    class="btn-ghost px-2.5 py-1.5 text-xs text-red-600 hover:bg-red-50"
                                                >
                                                    Hapus
                                                </x-confirm-action>
                                            </div>
                                        </div>

                                        <form x-show="editing" x-cloak method="POST" action="{{ route('addresses.update', $address) }}" class="mt-4 space-y-3 border-t border-line pt-4">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="editing_address" value="{{ $address->id }}">
                                            <div class="grid gap-3 sm:grid-cols-2">
                                                <div>
                                                    <label for="edit_label_{{ $address->id }}" class="label text-xs">Label alamat</label>
                                                    <input id="edit_label_{{ $address->id }}" name="label" type="text" value="{{ old('editing_address') == $address->id ? old('label') : $address->label }}" class="input py-2 text-xs" required>
                                                </div>
                                                <div>
                                                    <label for="edit_city_{{ $address->id }}" class="label text-xs">Kota</label>
                                                    <input id="edit_city_{{ $address->id }}" name="city" type="text" value="{{ old('editing_address') == $address->id ? old('city') : $address->city }}" class="input py-2 text-xs" required>
                                                </div>
                                                <div>
                                                    <label for="edit_recipient_{{ $address->id }}" class="label text-xs">Nama penerima</label>
                                                    <input id="edit_recipient_{{ $address->id }}" name="recipient_name" type="text" value="{{ old('editing_address') == $address->id ? old('recipient_name') : $address->recipient_name }}" class="input py-2 text-xs" required>
                                                </div>
                                                <div>
                                                    <label for="edit_phone_{{ $address->id }}" class="label text-xs">HP penerima</label>
                                                    <input id="edit_phone_{{ $address->id }}" name="phone" type="tel" value="{{ old('editing_address') == $address->id ? old('phone') : $address->phone }}" class="input py-2 text-xs" required>
                                                </div>
                                            </div>
                                            <div>
                                                <label for="edit_address_{{ $address->id }}" class="label text-xs">Alamat lengkap</label>
                                                <textarea id="edit_address_{{ $address->id }}" name="address" rows="2" class="input py-2 text-xs" required>{{ old('editing_address') == $address->id ? old('address') : $address->address }}</textarea>
                                            </div>
                                            <div class="grid gap-3 sm:grid-cols-2">
                                                <input name="latitude" type="number" step="0.0000001" value="{{ $address->latitude }}" class="input py-2 text-xs" placeholder="Latitude (opsional)" aria-label="Latitude">
                                                <input name="longitude" type="number" step="0.0000001" value="{{ $address->longitude }}" class="input py-2 text-xs" placeholder="Longitude (opsional)" aria-label="Longitude">
                                            </div>
                                            <label class="flex items-center gap-2 text-xs text-charcoal">
                                                <input type="checkbox" name="is_default" value="1" class="h-4 w-4 rounded border-line text-forest focus:ring-forest/30" @checked($address->is_default)>
                                                Jadikan alamat utama
                                            </label>
                                            <div class="flex flex-wrap gap-2">
                                                <button type="submit" class="btn-primary px-4 py-2 text-xs">Simpan perubahan</button>
                                                <button type="button" @click="editing = false" class="btn-outline px-4 py-2 text-xs">Batal</button>
                                            </div>
                                        </form>
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        <form method="POST" action="{{ route('addresses.store') }}" class="mt-6 space-y-4 border-t border-line pt-5">
                            @csrf
                            <input type="hidden" name="redirect_to" value="{{ request()->query('redirect') }}">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm font-semibold text-forest">Tambah alamat baru</p>
                                @if (request()->query('redirect') === 'checkout')
                                    <span class="badge-sage">Setelah disimpan, kembali ke checkout</span>
                                @endif
                            </div>

                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label for="addr_label" class="label">Label alamat</label>
                                    <input id="addr_label" name="label" type="text" value="{{ old('label', 'Rumah') }}" class="input" placeholder="Rumah / Kantor" required>
                                    @error('label')<p class="error-text">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="addr_city" class="label">Kota</label>
                                    <input id="addr_city" name="city" type="text" value="{{ old('city', 'Bogor') }}" class="input" required>
                                    @error('city')<p class="error-text">{{ $message }}</p>@enderror
                                </div>
                            </div>

                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label for="recipient_name" class="label">Nama penerima</label>
                                    <input id="recipient_name" name="recipient_name" type="text" value="{{ old('recipient_name', $user->name) }}" class="input" required>
                                    @error('recipient_name')<p class="error-text">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="addr_phone" class="label">HP penerima</label>
                                    <input id="addr_phone" name="phone" type="tel" value="{{ old('phone', $user->phone) }}" class="input" required>
                                    @error('phone')<p class="error-text">{{ $message }}</p>@enderror
                                </div>
                            </div>

                            <div>
                                <label for="addr_address" class="label">Alamat lengkap</label>
                                <textarea id="addr_address" name="address" rows="2" class="input" placeholder="Nama jalan, nomor rumah, RT/RW, patokan" required>{{ old('address') }}</textarea>
                                @error('address')<p class="error-text">{{ $message }}</p>@enderror
                            </div>

                            <div>
                                <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                                    <p class="label mb-0">Pin lokasi di peta <span class="font-normal text-muted">(opsional, untuk hitung ongkir jarak)</span></p>
                                    <button type="button" id="use-current-location" class="link inline-flex items-center gap-1 text-xs"><x-icon name="map-pin" class="h-3.5 w-3.5" /> Gunakan lokasi saya</button>
                                </div>
                                <div id="address-map" class="h-44 w-full overflow-hidden rounded-xl border border-line bg-ivory"></div>
                                <div class="mt-2 grid gap-3 sm:grid-cols-2">
                                    <input id="addr_lat" name="latitude" type="number" step="0.0000001" value="{{ old('latitude') }}" class="input text-xs" placeholder="Latitude (klik peta)">
                                    <input id="addr_lng" name="longitude" type="number" step="0.0000001" value="{{ old('longitude') }}" class="input text-xs" placeholder="Longitude (klik peta)">
                                </div>
                            </div>

                            <label class="flex items-center gap-2 text-xs text-charcoal">
                                <input type="checkbox" name="is_default" value="1" class="h-4 w-4 rounded border-line text-forest focus:ring-forest/30" checked>
                                Jadikan alamat utama
                            </label>

                            <button type="submit" class="btn-primary w-full">Simpan alamat baru</button>
                        </form>
                    </section>
                </div>
            @endif
        </div>
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
@endpush

@push('scripts')
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const el = document.getElementById('address-map');
            const lat = document.getElementById('addr_lat');
            const lng = document.getElementById('addr_lng');
            const gpsBtn = document.getElementById('use-current-location');
            if (!el || !lat || !lng || typeof L === 'undefined') return;
            const startLat = parseFloat(lat.value) || -6.595038;
            const startLng = parseFloat(lng.value) || 106.816635;
            const map = L.map(el).setView([startLat, startLng], lat.value && lng.value ? 15 : 12);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19 }).addTo(map);
            let marker = (lat.value && lng.value) ? L.marker([startLat, startLng], { draggable: true }).addTo(map) : null;
            const setPoint = (la, ln) => {
                if (marker) marker.setLatLng([la, ln]);
                else marker = L.marker([la, ln], { draggable: true }).addTo(map);
                lat.value = Number(la).toFixed(7);
                lng.value = Number(ln).toFixed(7);
            };
            map.on('click', (e) => setPoint(e.latlng.lat, e.latlng.lng));
            if (gpsBtn && navigator.geolocation) {
                gpsBtn.addEventListener('click', () => {
                    navigator.geolocation.getCurrentPosition((pos) => {
                        setPoint(pos.coords.latitude, pos.coords.longitude);
                        map.setView([pos.coords.latitude, pos.coords.longitude], 15);
                    });
                });
            }
        });
    </script>
@endpush
