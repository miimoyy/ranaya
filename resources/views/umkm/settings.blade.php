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
    <div class="grid gap-6 xl:grid-cols-[1fr_21rem]">
        <form method="POST" action="{{ route('umkm.settings.update') }}" enctype="multipart/form-data" class="card space-y-5 p-6">
            @csrf
            @method('PATCH')

            <div>
                <label for="photo" class="label">Foto usaha <span class="font-normal text-muted">(opsional)</span></label>
                <div class="flex items-center gap-4">
                    @if ($business->photo)
                        <img src="{{ Storage::disk('public')->url($business->photo) }}" alt="{{ $business->name }}" class="h-16 w-16 rounded-xl border border-line object-cover">
                    @else
                        <span class="flex h-16 w-16 items-center justify-center rounded-xl bg-sage font-serif text-2xl text-forest">{{ mb_strtoupper(mb_substr($business->name, 0, 1)) }}</span>
                    @endif
                    <input id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" class="input file:mr-3 file:rounded-lg file:border-0 file:bg-forest file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-ivory">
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

            <div class="rounded-2xl bg-forest p-5 text-ivory">
                <p class="text-[11px] font-semibold uppercase tracking-[0.2em] text-amber">Ingat</p>
                <p class="mt-3 text-sm leading-relaxed text-ivory/75">Kategori dan kota usaha menentukan permintaan customer yang masuk. Pastikan keduanya sesuai dengan kemampuan produksi Anda.</p>
            </div>
        </aside>
    </div>
@endsection
