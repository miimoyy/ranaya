@extends('layouts.auth')

@section('title', 'Daftar')
@section('container_width', 'max-w-[32rem]')

@section('content')
    <div x-data="{
        role: '{{ old('role', $selectedRole) }}',
        showPass: false,
        submitting: false,
        password: '',
        passwordConfirm: '',
        strength() {
            let score = 0;
            if (this.password.length >= 8) score++;
            if (/[A-Z]/.test(this.password) || /[0-9]/.test(this.password)) score++;
            if (/[^A-Za-z0-9]/.test(this.password) || this.password.length >= 12) score++;
            return score;
        },
        strengthLabel() {
            const s = this.strength();
            if (s === 0) return 'Terlalu pendek';
            if (s === 1) return 'Cukup';
            if (s === 2) return 'Baik';
            return 'Kuat';
        }
    }">
        {{-- Top Auth Mode Switcher --}}
        <div class="grid grid-cols-2 rounded-2xl border border-line bg-ivory p-1 text-xs font-semibold">
            <a href="{{ route('login') }}" class="rounded-xl py-2 text-center text-muted transition hover:text-forest">
                Masuk
            </a>
            <a href="{{ route('register') }}" class="rounded-xl bg-white py-2 text-center text-forest shadow-sm transition">
                Daftar Akun
            </a>
        </div>

        <div class="mt-6">
            <p class="eyebrow">Bergabung dengan RANAYA</p>
            <h1 class="mt-1.5 font-serif text-3xl text-forest">Buat akun baru</h1>
            <p class="mt-1.5 text-sm leading-relaxed text-muted">Pilih peran Anda. Akun pembeli aktif seketika; akun UMKM melalui verifikasi admin.</p>
        </div>

        {{-- Interactive Role Cards --}}
        <div class="mt-5 grid grid-cols-2 gap-3">
            <button
                type="button"
                @click="role = 'customer'"
                :class="role === 'customer' ? 'border-forest bg-sage/65 ring-2 ring-forest/15 shadow-sm' : 'border-line bg-ivory/50 hover:border-forest/35 hover:bg-white'"
                class="group relative rounded-2xl border p-4 text-left transition-all duration-200"
            >
                <div class="flex items-center justify-between">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-white text-forest shadow-sm transition group-hover:scale-105">
                        <x-icon name="shopping-bag" class="h-4 w-4" />
                    </span>
                    <span x-show="role === 'customer'" class="flex h-5 w-5 items-center justify-center rounded-full bg-forest text-ivory">
                        <x-icon name="check" class="h-3 w-3" />
                    </span>
                </div>
                <p class="mt-3 text-sm font-semibold text-forest">Saya pembeli</p>
                <p class="mt-0.5 text-[11px] leading-relaxed text-muted">Belanja, ulas produk &amp; buat permintaan.</p>
            </button>

            <button
                type="button"
                @click="role = 'umkm'"
                :class="role === 'umkm' ? 'border-forest bg-sage/65 ring-2 ring-forest/15 shadow-sm' : 'border-line bg-ivory/50 hover:border-forest/35 hover:bg-white'"
                class="group relative rounded-2xl border p-4 text-left transition-all duration-200"
            >
                <div class="flex items-center justify-between">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-white text-forest shadow-sm transition group-hover:scale-105">
                        <x-icon name="store" class="h-4 w-4" />
                    </span>
                    <span x-show="role === 'umkm'" x-cloak class="flex h-5 w-5 items-center justify-center rounded-full bg-forest text-ivory">
                        <x-icon name="check" class="h-3 w-3" />
                    </span>
                </div>
                <p class="mt-3 text-sm font-semibold text-forest">Saya UMKM</p>
                <p class="mt-0.5 text-[11px] leading-relaxed text-muted">Jual produk &amp; tawar permintaan.</p>
            </button>
        </div>

        <form method="POST" action="{{ route('register') }}" @submit="submitting = true" class="mt-5 space-y-4">
            @csrf
            <input type="hidden" name="role" :value="role">

            <div class="grid gap-3.5 sm:grid-cols-2">
                <div>
                    <label for="name" class="label">Nama lengkap</label>
                    <input id="name" name="name" type="text" value="{{ old('name') }}" required autofocus autocomplete="name" class="input rounded-xl bg-ivory/40 py-2.5 transition focus:bg-white" placeholder="Nama lengkap Anda">
                    @error('name')<p class="error-text">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="phone" class="label">Nomor HP <span class="font-normal text-muted">(opsional)</span></label>
                    <input id="phone" name="phone" type="tel" value="{{ old('phone') }}" autocomplete="tel" class="input rounded-xl bg-ivory/40 py-2.5 transition focus:bg-white" placeholder="08xxxxxxxxxx">
                    @error('phone')<p class="error-text">{{ $message }}</p>@enderror
                </div>
            </div>

            <div>
                <label for="email" class="label">Alamat Email</label>
                <div class="relative">
                    <x-icon name="mail" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
                    <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email" class="input rounded-xl bg-ivory/40 py-2.5 pl-10 transition focus:bg-white" placeholder="nama@email.com">
                </div>
                @error('email')<p class="error-text">{{ $message }}</p>@enderror
            </div>

            <div class="grid gap-3.5 sm:grid-cols-2">
                <div>
                    <label for="password" class="label">Kata sandi</label>
                    <div class="relative">
                        <input id="password" name="password" :type="showPass ? 'text' : 'password'" x-model="password" required autocomplete="new-password" class="input rounded-xl bg-ivory/40 py-2.5 pr-16 transition focus:bg-white" placeholder="Min. 8 karakter">
                        <button type="button" @click="showPass = !showPass" class="absolute right-3 top-1/2 -translate-y-1/2 text-[11px] font-semibold text-forest hover:underline" x-text="showPass ? 'Sembunyi' : 'Lihat'">Lihat</button>
                    </div>
                    <div x-show="password.length > 0" x-cloak class="mt-2">
                        <div class="flex items-center gap-1.5">
                            <span class="h-1 flex-1 rounded-full transition-colors" :class="strength() >= 1 ? 'bg-amber' : 'bg-line'"></span>
                            <span class="h-1 flex-1 rounded-full transition-colors" :class="strength() >= 2 ? 'bg-forest-600' : 'bg-line'"></span>
                            <span class="h-1 flex-1 rounded-full transition-colors" :class="strength() >= 3 ? 'bg-forest' : 'bg-line'"></span>
                        </div>
                        <p class="mt-1 text-[10px] font-medium text-muted">Kekuatan: <span class="font-semibold text-forest" x-text="strengthLabel()"></span></p>
                    </div>
                    @error('password')<p class="error-text">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="password_confirmation" class="label">Ulangi kata sandi</label>
                    <input id="password_confirmation" name="password_confirmation" :type="showPass ? 'text' : 'password'" x-model="passwordConfirm" required autocomplete="new-password" class="input rounded-xl bg-ivory/40 py-2.5 transition focus:bg-white" placeholder="Ulangi sandi">
                    <p x-show="passwordConfirm.length > 0" x-cloak class="mt-1.5 text-[10px] font-semibold" :class="password === passwordConfirm ? 'text-forest' : 'text-red-600'" x-text="password === passwordConfirm ? 'Kata sandi cocok' : 'Belum cocok dengan kata sandi'"></p>
                </div>
            </div>

            {{-- Expandable UMKM Profile Setup --}}
            <div x-cloak x-show="role === 'umkm'" x-transition class="space-y-3.5 rounded-2xl border border-forest/20 bg-sage/25 p-4">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-forest">
                        <x-icon name="store" class="h-4 w-4" /> Profil Usaha UMKM
                    </div>
                    <span class="rounded-full bg-white px-2.5 py-0.5 text-[10px] font-semibold text-forest">Wajib untuk UMKM</span>
                </div>

                <div>
                    <label for="business_name" class="label">Nama usaha</label>
                    <input id="business_name" name="business_name" type="text" value="{{ old('business_name') }}" class="input rounded-xl bg-white py-2.5" placeholder="Contoh: Dapur Hampers Bu Rina">
                    @error('business_name')<p class="error-text">{{ $message }}</p>@enderror
                </div>

                <div class="grid gap-3.5 sm:grid-cols-2">
                    <div>
                        <label for="business_category_id" class="label">Kategori usaha</label>
                        <select id="business_category_id" name="business_category_id" class="input rounded-xl bg-white py-2.5">
                            <option value="">Pilih kategori</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected(old('business_category_id') == $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                        @error('business_category_id')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="business_city" class="label">Kota</label>
                        <input id="business_city" name="business_city" type="text" value="{{ old('business_city', 'Bogor') }}" class="input rounded-xl bg-white py-2.5">
                        @error('business_city')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div>
                    <label for="business_address" class="label">Alamat usaha</label>
                    <input id="business_address" name="business_address" type="text" value="{{ old('business_address') }}" class="input rounded-xl bg-white py-2.5" placeholder="Alamat lengkap di Bogor">
                    @error('business_address')<p class="error-text">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="business_description" class="label">Deskripsi singkat</label>
                    <textarea id="business_description" name="business_description" rows="2" class="input rounded-xl bg-white py-2.5" placeholder="Apa yang Anda jual dan apa keunggulannya?">{{ old('business_description') }}</textarea>
                    @error('business_description')<p class="error-text">{{ $message }}</p>@enderror
                </div>
            </div>

            <button type="submit" :class="submitting ? 'pointer-events-none opacity-80' : ''" class="btn-primary w-full rounded-xl py-3 text-sm shadow-sm transition hover:shadow">
                <span x-text="submitting ? 'Mendaftarkan akun...' : 'Buat akun sekarang'">Buat akun sekarang</span>
                <x-icon name="arrow-right" class="h-4 w-4" />
            </button>
        </form>

        <p class="mt-5 text-center text-xs text-muted">
            Sudah punya akun?
            <a href="{{ route('login') }}" class="link font-semibold">Masuk sekarang</a>
        </p>
    </div>
@endsection
