@extends('layouts.auth')

@section('title', 'Daftar')

@section('content')
    <div x-data="{ role: '{{ old('role', $selectedRole) }}' }">
        <div>
            <p class="eyebrow">Bergabung dengan RANAYA</p>
            <h1 class="mt-3 font-serif text-3xl text-forest">Buat akun baru</h1>
            <p class="mt-2 text-sm leading-relaxed text-muted">Pilih peran Anda. Akun UMKM perlu verifikasi admin sebelum berjualan.</p>
        </div>

        <div class="mt-6 grid grid-cols-2 gap-3">
            <button type="button" @click="role = 'customer'" :class="role === 'customer' ? 'border-forest bg-sage/70' : 'border-line bg-white'" class="rounded-xl border p-4 text-left transition-colors">
                <x-icon name="shopping-bag" class="h-5 w-5 text-forest" />
                <p class="mt-2 text-sm font-semibold text-forest">Saya pembeli</p>
                <p class="mt-0.5 text-xs leading-relaxed text-muted">Belanja dan ajukan permintaan.</p>
            </button>
            <button type="button" @click="role = 'umkm'" :class="role === 'umkm' ? 'border-forest bg-sage/70' : 'border-line bg-white'" class="rounded-xl border p-4 text-left transition-colors">
                <x-icon name="store" class="h-5 w-5 text-forest" />
                <p class="mt-2 text-sm font-semibold text-forest">Saya UMKM</p>
                <p class="mt-0.5 text-xs leading-relaxed text-muted">Jual produk dan kelola usaha.</p>
            </button>
        </div>

        <form method="POST" action="{{ route('register') }}" class="mt-6 space-y-4">
            @csrf
            <input type="hidden" name="role" :value="role">

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="name" class="label">Nama lengkap</label>
                    <input id="name" name="name" type="text" value="{{ old('name') }}" required autofocus autocomplete="name" class="input" placeholder="Nama Anda">
                    @error('name')<p class="error-text">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="phone" class="label">Nomor HP <span class="font-normal text-muted">(opsional)</span></label>
                    <input id="phone" name="phone" type="tel" value="{{ old('phone') }}" autocomplete="tel" class="input" placeholder="08xxxxxxxxxx">
                    @error('phone')<p class="error-text">{{ $message }}</p>@enderror
                </div>
            </div>

            <div>
                <label for="email" class="label">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email" class="input" placeholder="nama@email.com">
                @error('email')<p class="error-text">{{ $message }}</p>@enderror
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="password" class="label">Kata sandi</label>
                    <input id="password" name="password" type="password" required autocomplete="new-password" class="input" placeholder="Minimal 8 karakter">
                    @error('password')<p class="error-text">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="password_confirmation" class="label">Ulangi kata sandi</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="input" placeholder="Ulangi kata sandi">
                </div>
            </div>

            <div x-cloak x-show="role === 'umkm'" x-transition class="space-y-4 rounded-xl border border-line bg-white p-4">
                <div class="flex items-center gap-2 text-sm font-semibold text-forest">
                    <x-icon name="store" class="h-4 w-4" /> Profil usaha
                </div>

                <div>
                    <label for="business_name" class="label">Nama usaha</label>
                    <input id="business_name" name="business_name" type="text" value="{{ old('business_name') }}" class="input" placeholder="Contoh: Dapur Hampers Bu Rina">
                    @error('business_name')<p class="error-text">{{ $message }}</p>@enderror
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="business_category_id" class="label">Kategori usaha</label>
                        <select id="business_category_id" name="business_category_id" class="input">
                            <option value="">Pilih kategori</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected(old('business_category_id') == $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                        @error('business_category_id')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="business_city" class="label">Kota</label>
                        <input id="business_city" name="business_city" type="text" value="{{ old('business_city', 'Bogor') }}" class="input">
                        @error('business_city')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div>
                    <label for="business_address" class="label">Alamat usaha</label>
                    <input id="business_address" name="business_address" type="text" value="{{ old('business_address') }}" class="input" placeholder="Alamat lengkap di Bogor">
                    @error('business_address')<p class="error-text">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="business_description" class="label">Deskripsi singkat</label>
                    <textarea id="business_description" name="business_description" rows="3" class="input" placeholder="Apa yang Anda jual dan apa keunggulannya?">{{ old('business_description') }}</textarea>
                    @error('business_description')<p class="error-text">{{ $message }}</p>@enderror
                </div>

                <p class="flex items-start gap-2 text-xs leading-relaxed text-muted">
                    <x-icon name="clock" class="mt-0.5 h-4 w-4 shrink-0" />
                    Profil akan berstatus menunggu verifikasi. Admin akan menyetujui atau menolak dengan alasan.
                </p>
            </div>

            <button type="submit" class="btn-primary w-full">Daftar</button>
        </form>

        <p class="mt-6 text-center text-sm text-muted">
            Sudah punya akun?
            <a href="{{ route('login') }}" class="link">Masuk</a>
        </p>
    </div>
@endsection
