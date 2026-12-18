@extends('layouts.auth')

@section('title', 'Masuk')

@section('content')
    <div x-data="{
        showPass: false,
        email: @js(old('email', '')),
        password: '',
        fillDemo(e) {
            this.email = e;
            this.password = 'password';
        }
    }">
        <div>
            <p class="eyebrow">Selamat datang kembali</p>
            <h1 class="mt-2 font-serif text-3xl text-forest">Masuk ke RANAYA</h1>
            <p class="mt-2 text-sm leading-relaxed text-muted">Lanjutkan belanja produk lokal, pantau pesanan, atau kelola usaha Anda.</p>
        </div>

        <form method="POST" action="{{ route('login') }}" class="mt-7 space-y-4">
            @csrf

            <div>
                <label for="email" class="label">Email</label>
                <div class="relative">
                    <x-icon name="mail" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
                    <input id="email" name="email" type="email" x-model="email" required autofocus autocomplete="email" class="input pl-10" placeholder="nama@email.com">
                </div>
                @error('email')
                    <p class="error-text">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <div class="mb-1.5 flex items-center justify-between gap-2">
                    <label for="password" class="label mb-0">Kata sandi</label>
                    <a href="{{ route('password.request') }}" class="link text-xs">Lupa kata sandi?</a>
                </div>
                <div class="relative">
                    <x-icon name="lock" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
                    <input id="password" name="password" :type="showPass ? 'text' : 'password'" x-model="password" required autocomplete="current-password" class="input pl-10 pr-20" placeholder="Minimal 8 karakter">
                    <button type="button" @click="showPass = !showPass" class="absolute right-3 top-1/2 -translate-y-1/2 text-xs font-semibold text-forest hover:underline" x-text="showPass ? 'Sembunyi' : 'Lihat'">Lihat</button>
                </div>
                @error('password')
                    <p class="error-text">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex items-center justify-between pt-1">
                <label class="flex cursor-pointer items-center gap-2 text-sm text-charcoal/80">
                    <input type="checkbox" name="remember" value="1" class="h-4 w-4 rounded border-line text-forest focus:ring-forest/30">
                    Ingat saya di perangkat ini
                </label>
            </div>

            <button type="submit" class="btn-primary w-full">
                Masuk <x-icon name="arrow-right" class="h-4 w-4" />
            </button>
        </form>

        <p class="mt-6 text-center text-sm text-muted">
            Belum punya akun?
            <a href="{{ route('register') }}" class="link">Daftar sekarang</a>
        </p>

        <div class="mt-7 rounded-2xl border border-line bg-ivory/75 p-4">
            <p class="flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.16em] text-muted">
                <x-icon name="info" class="h-4 w-4 text-forest" /> Akun demo (klik untuk isi otomatis)
            </p>
            <div class="mt-3 grid grid-cols-3 gap-2">
                <button type="button" @click="fillDemo('customer@ranaya.id')" class="rounded-xl border border-line bg-white px-2.5 py-2 text-center text-xs font-semibold text-forest transition hover:border-forest/40 hover:bg-sage/40">
                    Customer
                </button>
                <button type="button" @click="fillDemo('umkm@ranaya.id')" class="rounded-xl border border-line bg-white px-2.5 py-2 text-center text-xs font-semibold text-forest transition hover:border-forest/40 hover:bg-sage/40">
                    UMKM
                </button>
                <button type="button" @click="fillDemo('admin@ranaya.id')" class="rounded-xl border border-line bg-white px-2.5 py-2 text-center text-xs font-semibold text-forest transition hover:border-forest/40 hover:bg-sage/40">
                    Admin
                </button>
            </div>
            <dl class="mt-3 grid gap-1.5 text-[11px] text-charcoal/75">
                <div class="flex items-center justify-between gap-3"><dt>Customer</dt><dd class="font-mono">customer@ranaya.id</dd></div>
                <div class="flex items-center justify-between gap-3"><dt>UMKM</dt><dd class="font-mono">umkm@ranaya.id</dd></div>
                <div class="flex items-center justify-between gap-3"><dt>Admin</dt><dd class="font-mono">admin@ranaya.id</dd></div>
                <div class="flex items-center justify-between gap-3 border-t border-line pt-1.5"><dt>Kata sandi</dt><dd class="font-mono">password</dd></div>
            </dl>
        </div>
    </div>
@endsection
