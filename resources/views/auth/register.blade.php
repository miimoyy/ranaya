@extends('layouts.auth')

@section('title', 'Daftar')

@section('content')
    <div x-data="{
        role: '{{ old('role', $selectedRole) }}',
        showPass: false,
        password: '',
        strength() {
            let score = 0;
            if (this.password.length >= 8) score++;
            if (/[A-Z]/.test(this.password) || /[0-9]/.test(this.password)) score++;
            if (/[^A-Za-z0-9]/.test(this.password) || this.password.length >= 12) score++;
            return score;
        }
    }">
        <div>
            <p class="eyebrow">Bergabung dengan RANAYA</p>
            <h1 class="mt-2 font-serif text-3xl text-forest">Buat akun baru</h1>
            <p class="mt-2 text-sm leading-relaxed text-muted">Pilih peran Anda. Akun pembeli aktif seketika; akun UMKM melalui verifikasi admin.</p>
        </div>

        <div class="mt-6 grid grid-cols-2 gap-3">
            <button type="button" @click="role = 'customer'" :class="role === 'customer' ? 'border-forest bg-sage/75 ring-1 ring-forest/20 shadow-sm' : 'border-line bg-ivory/60 hover:border-forest/30'" class="rounded-2xl border p-4 text-left transition-all duration-200">
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-white text-forest shadow-sm">
                    <x-icon name="shopping-bag" class="h-4 w-4" />
                </span>
                <p class="mt-2.5 text-sm font-semibold text-forest">Saya pembeli</p>
                <p class="mt-0.5 text-xs leading-relaxed text-muted">Belanja, ulas produk &amp; buat permintaan.</p>
            </button>
            <button type="button" @click="role = 'umkm'" :class="role === 'umkm' ? 'border-forest bg-sage/75 ring-1 ring-forest/20 shadow-sm' : 'border-line bg-ivory/60 hover:border-forest/30'" class="rounded-2xl border p-4 text-left transition-all duration-200">
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-white text-forest shadow-sm">
                    <x-icon name="store" class="h-4 w-4" />
                </span>
                <p class="mt-2.5 text-sm font-semibold text-forest">Saya UMKM</p>
                <p class="mt-0.5 text-xs leading-relaxed text-muted">Jual produk &amp; tawar permintaan.</p>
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
                    <div class="relative">
                        <input id="password" name="password" :type="showPass ? 'text' : 'password'" x-model="password" required autocomplete="new-password" class="input pr-16" placeholder="Min. 8 karakter">
                        <button type="button" @click="showPass = !showPass" class="absolute right-3 top-1/2 -translate-y-1/2 text-[11px] font-semibold text-forest hover:underline" x-text="showPass ? 'Sembunyi' : 'Lihat'">Lihat</button>
                    </div>
                    <div x-show="password.length > 0" x-cloak class="mt-2 flex items-center gap-1.5">
                        <span class="h-1 flex-1 rounded-full" :class="strength() >= 1 ? 'bg-amber' : 'bg-line'"></span>
                        <span class="h-1 flex-1 rounded-full" :class="strength() >= 2 ? 'bg-forest-600' : 'bg-line'"></span>
                        <span class="h-1 flex-1 rounded-full" :class="strength() >= 3 ? 'bg-forest' : 'bg-line'"></span>
                    </div>
                    @error('password')<p class="error-text">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="password_confirmation" class="label">Ulangi kata sandi</label>
                    <input id="password_confirmation" name="password_confirmation" :type="showPass ? 'text' : 'password'" required autocomplete="new-password" class="input" placeholder="Ulangi sandi">
                </div>
            </div>

            <div x-cloak x-show="role === 'umkm'" x-transition class="space-y-4 rounded-2xl border border-line bg-ivory/70 p-4">
                <div class="flex items-center gap-2 text-sm font-semibold text-forest">
                    <x-icon name="store" class="h-4 w-4" /> Profil usaha
                </div>

                <div>
                    <label for="business_name" class="label">Nama usaha</label>
                    <input id="business_name" name="business_name" type="text" value="{{ old('business_name') }}" class="input bg-white" placeholder="Contoh: Dapur Hampers Bu Rina">
                    @error('business_name')<p class="error-text">{{ $message }}</p>@enderror
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="business_category_id" class="label">Kategori usaha</label>
                        <select id="business_category_id" name="business_category_id" class="input bg-white">
                            <option value="">Pilih kategori</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected(old('business_category_id') == $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                        @error('business_category_id')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="business_city" class="label">Kota</label>
                        <input id="business_city" name="business_city" type="text" value="{{ old('business_city', 'Bogor') }}" class="input bg-white">
                        @error('business_city')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div>
                    <label for="business_address" class="label">Alamat usaha</label>
                    <input id="business_address" name="business_address" type="text" value="{{ old('business_address') }}" class="input bg-white" placeholder="Alamat lengkap di Bogor">
                    @error('business_address')<p class="error-text">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="business_description" class="label">Deskripsi singkat</label>
                    <textarea id="business_description" name="business_description" rows="3" class="input bg-white" placeholder="Apa yang Anda jual dan apa keunggulannya?">{{ old('business_description') }}</textarea>
                    @error('business_description')<p class="error-text">{{ $message }}</p>@enderror
                </div>
            </div>

            <button type="submit" class="btn-primary w-full">
                Buat akun sekarang <x-icon name="arrow-right" class="h-4 w-4" />
            </button>
        </form>

        <p class="mt-6 text-center text-sm text-muted">
            Sudah punya akun?
            <a href="{{ route('login') }}" class="link">Masuk</a>
        </p>
    </div>
@endsection
