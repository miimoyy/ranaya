@extends('layouts.dashboard')

@section('title', 'Pengaturan Usaha')
@section('heading', 'Pengaturan usaha')
@section('subheading', 'Profil publik, verifikasi, dan preferensi saran harga.')

@section('actions')
    @if ($business->isApproved())
        <a href="{{ route('businesses.show', $business) }}" class="btn-outline"><x-icon name="store" class="h-4 w-4" /> Lihat toko</a>
    @endif
@endsection

@section('content')
    <div
        class="grid gap-6 xl:grid-cols-[1fr_21rem]"
        x-data="{
            photoPreview: @js($business->photo ? Storage::disk('public')->url($business->photo) : null),
            qrisPreview: @js($business->payment_qris_image ? Storage::disk('public')->url($business->payment_qris_image) : null),
            previewFile(e, key) {
                const file = e.target.files && e.target.files[0];
                if (!file) return;
                if (this[key] && this[key].startsWith('blob:')) URL.revokeObjectURL(this[key]);
                this[key] = URL.createObjectURL(file);
            }
        }"
    >
        <form method="POST" action="{{ route('umkm.settings.update') }}" enctype="multipart/form-data" class="dash-panel space-y-6 p-6">
            @csrf
            @method('PATCH')

            <div class="border-b border-line pb-4">
                <p class="eyebrow">Profil &amp; Identitas Toko</p>
                <h2 class="mt-0.5 font-serif text-xl text-forest">Informasi Usaha &amp; Pemilik</h2>
            </div>

            <div>
                <label for="photo" class="label">Foto usaha <span class="font-normal text-muted">(opsional)</span></label>
                <div class="flex flex-wrap items-center gap-4 rounded-2xl border border-dashed border-forest/25 bg-ivory/60 p-4">
                    <div class="h-16 w-16 shrink-0 overflow-hidden rounded-xl border border-line bg-white">
                        <template x-if="photoPreview">
                            <img :src="photoPreview" alt="{{ $business->name }}" class="h-full w-full object-cover">
                        </template>
                        <template x-if="!photoPreview">
                            <span class="flex h-full w-full items-center justify-center bg-sage font-serif text-2xl text-forest">{{ mb_strtoupper(mb_substr($business->name, 0, 1)) }}</span>
                        </template>
                    </div>
                    <input id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" @change="previewFile($event, 'photoPreview')" class="input flex-1 bg-white file:mr-3 file:rounded-lg file:border-0 file:bg-forest file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-ivory">
                </div>
                @error('photo')<p class="error-text">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="name" class="label">Nama usaha</label>
                <input id="name" name="name" type="text" value="{{ old('name', $business->name) }}" class="input" required>
                @error('name')<p class="error-text">{{ $message }}</p>@enderror
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="owner_name" class="label">Nama pemilik akun <span class="font-normal text-muted">(opsional)</span></label>
                    <input id="owner_name" name="owner_name" type="text" value="{{ old('owner_name', auth()->user()->name) }}" class="input">
                    @error('owner_name')<p class="error-text">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="owner_phone" class="label">HP pemilik akun <span class="font-normal text-muted">(opsional)</span></label>
                    <input id="owner_phone" name="owner_phone" type="tel" value="{{ old('owner_phone', auth()->user()->phone) }}" class="input">
                    @error('owner_phone')<p class="error-text">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="category_id" class="label">Kategori usaha</label>
                    <select id="category_id" name="category_id" class="input" required>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected(old('category_id', $business->category_id) == $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                    <p class="hint">Kategori menentukan permintaan customer yang masuk.</p>
                    @error('category_id')<p class="error-text">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="phone" class="label">Nomor HP</label>
                    <input id="phone" name="phone" type="tel" value="{{ old('phone', $business->phone) }}" class="input" required>
                    @error('phone')<p class="error-text">{{ $message }}</p>@enderror
                </div>
            </div>

            <div>
                <label for="description" class="label">Deskripsi usaha</label>
                <textarea id="description" name="description" rows="4" class="input" placeholder="Ceritakan usaha, produk unggulan, dan keunggulannya.">{{ old('description', $business->description) }}</textarea>
                @error('description')<p class="error-text">{{ $message }}</p>@enderror
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="city" class="label">Kota</label>
                    <input id="city" name="city" type="text" value="{{ old('city', $business->city) }}" class="input" required>
                    @error('city')<p class="error-text">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="address" class="label">Alamat</label>
                    <input id="address" name="address" type="text" value="{{ old('address', $business->address) }}" class="input" placeholder="Alamat lengkap">
                    @error('address')<p class="error-text">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="rounded-xl border border-line bg-ivory p-4">
                <p class="text-sm font-semibold text-charcoal">Tujuan pembayaran</p>
                <p class="mt-1 text-xs leading-relaxed text-muted">Data tujuan pembayaran lama. Pembayaran prabayar kini hanya via simulasi gateway, jadi data ini tidak lagi ditampilkan ke customer untuk pesanan baru.</p>

                <div class="mt-3 grid gap-3 sm:grid-cols-3">
                    <div>
                        <label for="payment_provider" class="label">Bank / e-wallet</label>
                        <input id="payment_provider" name="payment_provider" type="text" value="{{ old('payment_provider', $business->payment_provider) }}" class="input" placeholder="BCA / DANA">
                        @error('payment_provider')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="payment_account_number" class="label">Nomor rekening</label>
                        <input id="payment_account_number" name="payment_account_number" type="text" value="{{ old('payment_account_number', $business->payment_account_number) }}" class="input" placeholder="1234567890">
                        @error('payment_account_number')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="payment_account_holder" class="label">Nama pemilik</label>
                        <input id="payment_account_holder" name="payment_account_holder" type="text" value="{{ old('payment_account_holder', $business->payment_account_holder) }}" class="input" placeholder="Nama sesuai rekening">
                        @error('payment_account_holder')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="mt-3">
                    <label for="payment_qris_image" class="label">Gambar QRIS <span class="font-normal text-muted">(opsional)</span></label>
                    <div class="flex flex-wrap items-center gap-4 rounded-xl border border-dashed border-forest/25 bg-white p-3">
                        <template x-if="qrisPreview">
                            <img :src="qrisPreview" alt="QRIS {{ $business->name }}" class="h-16 w-16 rounded-lg border border-line object-contain bg-ivory p-0.5">
                        </template>
                        <input id="payment_qris_image" name="payment_qris_image" type="file" accept="image/jpeg,image/png,image/webp" @change="previewFile($event, 'qrisPreview')" class="input flex-1 file:mr-3 file:rounded-lg file:border-0 file:bg-forest file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-ivory">
                    </div>
                    <p class="hint">JPG, PNG, atau WebP. Maksimal 2 MB.</p>
                    @error('payment_qris_image')<p class="error-text">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="rounded-xl border border-line bg-ivory p-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-sm font-semibold text-charcoal">Lokasi usaha di peta</p>
                        <p class="mt-1 text-xs leading-relaxed text-muted">Klik peta untuk menandai lokasi usaha. Lokasi membantu customer menemukan Anda di halaman Peta UMKM.</p>
                    </div>
                    <span class="rounded-full bg-white px-2.5 py-1 text-[11px] font-semibold text-muted">OpenStreetMap</span>
                </div>

                <div id="settings-map" class="mt-3 h-56 w-full overflow-hidden rounded-xl border border-line bg-white" aria-label="Peta lokasi usaha"></div>

                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    <div>
                        <label for="latitude" class="label">Latitude</label>
                        <input id="latitude" name="latitude" type="number" step="0.0000001" value="{{ old('latitude', $business->latitude) }}" class="input" placeholder="-6.595038">
                        @error('latitude')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="longitude" class="label">Longitude</label>
                        <input id="longitude" name="longitude" type="number" step="0.0000001" value="{{ old('longitude', $business->longitude) }}" class="input" placeholder="106.816635">
                        @error('longitude')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                </div>
            </div>

            <div class="rounded-xl border border-line bg-ivory p-4" x-data="{ aktif: @js($business->saran_harga_aktif) }">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-sm font-semibold text-charcoal">Saran harga jual</p>
                        <p class="mt-1 text-xs leading-relaxed text-muted">Tampilkan hint harga dari harga beli + target margin saat menambah produk. Saran tidak pernah menimpa harga Anda.</p>
                    </div>
                    <label class="relative inline-flex cursor-pointer items-center">
                        <input type="checkbox" name="saran_harga_aktif" value="1" x-model="aktif" class="peer sr-only" @checked(old('saran_harga_aktif', $business->saran_harga_aktif))>
                        <span class="h-6 w-11 rounded-full bg-line transition-colors peer-checked:bg-forest peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-forest"></span>
                        <span class="absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow transition-transform peer-checked:translate-x-5"></span>
                        <span class="sr-only">Aktifkan saran harga</span>
                    </label>
                </div>

                <div class="mt-4 max-w-xs" x-show="aktif" x-cloak>
                    <label for="target_margin" class="label">Target margin (%)</label>
                    <input id="target_margin" name="target_margin" type="number" min="1" max="100" value="{{ old('target_margin', $business->target_margin) }}" class="input">
                    <p class="hint">Dipakai untuk menghitung saran harga jual.</p>
                    @error('target_margin')<p class="error-text">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="rounded-xl border border-line bg-ivory p-4" x-data="{ libur: @js((bool) old('is_on_holiday', $business->is_on_holiday)) }">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-sm font-semibold text-charcoal">Mode toko libur</p>
                        <p class="mt-1 text-xs leading-relaxed text-muted">Menonaktifkan pembelian produk baru sementara tanpa menghapus katalog Anda.</p>
                    </div>
                    <label class="relative inline-flex cursor-pointer items-center">
                        <input type="checkbox" name="is_on_holiday" value="1" x-model="libur" class="peer sr-only" @checked(old('is_on_holiday', $business->is_on_holiday))>
                        <span class="h-6 w-11 rounded-full bg-line transition-colors peer-checked:bg-amber peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-amber"></span>
                        <span class="absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow transition-transform peer-checked:translate-x-5"></span>
                        <span class="sr-only">Aktifkan mode libur</span>
                    </label>
                </div>

                <div class="mt-4" x-show="libur" x-cloak>
                    <label for="holiday_note" class="label">Catatan libur untuk customer</label>
                    <input id="holiday_note" name="holiday_note" type="text" value="{{ old('holiday_note', $business->holiday_note) }}" class="input bg-white" placeholder="Contoh: Tutup sementara sampai Senin depan">
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-5">
                <p class="text-xs text-muted">Perubahan profil akan disimpan langsung.</p>
                <button type="submit" class="btn-primary">Simpan pengaturan</button>
            </div>
        </form>

        <aside class="space-y-4">
            <div class="card p-5">
                <p class="text-xs font-semibold uppercase tracking-[0.14em] text-muted">Status verifikasi</p>
                <div class="mt-2">
                    <x-badge :tone="match ($business->status) { 'approved' => 'forest', 'rejected' => 'red', default => 'amber' }">{{ $business->statusLabel() }}</x-badge>
                </div>
                @if ($business->status === 'pending')
                    <p class="mt-3 text-xs leading-relaxed text-muted">Admin sedang memeriksa profil usaha Anda. Anda belum bisa menambah produk atau mengirim penawaran.</p>
                @elseif ($business->status === 'rejected')
                    <p class="mt-3 text-xs leading-relaxed text-red-600">{{ $business->rejection_reason }}</p>
                    <p class="mt-2 text-xs leading-relaxed text-muted">Perbaiki profil lalu simpan. Status otomatis kembali menjadi menunggu verifikasi.</p>
                @else
                    <p class="mt-3 text-xs leading-relaxed text-muted">Usaha terverifikasi sejak {{ $business->approved_at?->translatedFormat('d M Y') }}. Anda bisa berjualan penuh.</p>
                @endif
            </div>

            <div class="card p-5">
                <p class="text-sm font-semibold text-forest">Halaman publik</p>
                <p class="mt-1 break-all text-xs text-muted">{{ route('businesses.show', $business) }}</p>
                @if ($business->isApproved())
                    <a href="{{ route('businesses.show', $business) }}" class="link mt-2 inline-flex text-xs">Buka halaman toko</a>
                @else
                    <p class="mt-2 text-xs text-muted">Halaman toko aktif setelah verifikasi.</p>
                @endif
            </div>

            <x-qr-card :business="$business" compact />

            <div class="rounded-2xl bg-forest p-5 text-ivory">
                <p class="text-[11px] font-semibold uppercase tracking-[0.2em] text-amber">Ingat</p>
                <p class="mt-3 text-sm leading-relaxed text-ivory/75">Kategori dan kota usaha menentukan permintaan customer yang masuk. Pastikan keduanya sesuai dengan kemampuan produksi Anda.</p>
            </div>
        </aside>
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
@endpush

@push('scripts')
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const mapElement = document.getElementById('settings-map');
            const latInput = document.getElementById('latitude');
            const lngInput = document.getElementById('longitude');

            if (!mapElement || !latInput || !lngInput || typeof L === 'undefined') {
                return;
            }

            const hasLocation = latInput.value !== '' && lngInput.value !== '';
            const start = hasLocation
                ? [parseFloat(latInput.value), parseFloat(lngInput.value)]
                : [-6.595038, 106.816635];

            const map = L.map(mapElement).setView(start, hasLocation ? 15 : 12);

            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
            }).addTo(map);

            let marker = hasLocation ? L.marker(start, { draggable: true }).addTo(map) : null;

            const setPoint = (lat, lng) => {
                latInput.value = lat.toFixed(7);
                lngInput.value = lng.toFixed(7);
            };

            map.on('click', (event) => {
                const { lat, lng } = event.latlng;

                if (marker) {
                    marker.setLatLng(event.latlng);
                } else {
                    marker = L.marker(event.latlng, { draggable: true }).addTo(map);
                    marker.on('dragend', () => {
                        const point = marker.getLatLng();
                        setPoint(point.lat, point.lng);
                    });
                }

                setPoint(lat, lng);
            });

            if (marker) {
                marker.on('dragend', () => {
                    const point = marker.getLatLng();
                    setPoint(point.lat, point.lng);
                });
            }

            [latInput, lngInput].forEach((input) => {
                input.addEventListener('change', () => {
                    const lat = parseFloat(latInput.value);
                    const lng = parseFloat(lngInput.value);

                    if (Number.isFinite(lat) && Number.isFinite(lng)) {
                        const point = [lat, lng];

                        if (marker) {
                            marker.setLatLng(point);
                        } else {
                            marker = L.marker(point, { draggable: true }).addTo(map);
                        }

                        map.setView(point, 15);
                    }
                });
            });
        });
    </script>
@endpush
