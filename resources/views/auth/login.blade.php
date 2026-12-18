@extends('layouts.auth')

@section('title', 'Masuk')
@section('container_width', 'max-w-[27.5rem]')

@section('content')
    <div x-data="{
        showPass: false,
        submitting: false,
        selectedDemo: '',
        email: @js(old('email', '')),
        password: '',
        fillDemo(role, e, autoSubmit = true) {
            this.selectedDemo = role;
            this.email = e;
            this.password = 'password';
            if (autoSubmit && this.$refs.loginForm) {
                this.submitting = true;
                this.$nextTick(() => this.$refs.loginForm.submit());
            }
        }
    }">
        {{-- Top Auth Mode Switcher --}}
        <div class="grid grid-cols-2 rounded-2xl border border-line bg-ivory p-1 text-xs font-semibold">
            <a href="{{ route('login') }}" class="rounded-xl bg-white py-2 text-center text-forest shadow-sm transition">
                Masuk
            </a>
            <a href="{{ route('register') }}" class="rounded-xl py-2 text-center text-muted transition hover:text-forest">
                Daftar Akun
            </a>
        </div>

        <div class="mt-6">
            <p class="eyebrow">Selamat Datang Kembali</p>
            <h1 class="mt-1.5 font-serif text-3xl text-forest">Masuk ke RANAYA</h1>
            <p class="mt-1.5 text-sm leading-relaxed text-muted">Lanjutkan belanja produk lokal, lacak pengiriman, atau kelola toko UMKM Anda.</p>
        </div>

        <form x-ref="loginForm" method="POST" action="{{ route('login') }}" @submit="submitting = true" class="mt-6 space-y-4">
            @csrf

            <div>
                <label for="email" class="label">Alamat Email</label>
                <div class="relative">
                    <x-icon name="mail" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
                    <input id="email" name="email" type="email" x-model="email" required autofocus autocomplete="email" class="input rounded-xl bg-ivory/40 py-3 pl-10 transition focus:bg-white" placeholder="nama@email.com">
                </div>
                @error('email')
                    <p class="error-text">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <div class="mb-1.5 flex items-center justify-between gap-2">
                    <label for="password" class="label mb-0">Kata Sandi</label>
                    <a href="{{ route('password.request') }}" class="link text-xs font-semibold">Lupa kata sandi?</a>
                </div>
                <div class="relative">
                    <x-icon name="lock" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
                    <input id="password" name="password" :type="showPass ? 'text' : 'password'" x-model="password" required autocomplete="current-password" class="input rounded-xl bg-ivory/40 py-3 pl-10 pr-20 transition focus:bg-white" placeholder="Minimal 8 karakter">
                    <button type="button" @click="showPass = !showPass" class="absolute right-3 top-1/2 inline-flex -translate-y-1/2 items-center gap-1 rounded-lg px-2 py-1 text-xs font-semibold text-forest transition hover:bg-sage/50">
                        <span x-text="showPass ? 'Sembunyi' : 'Lihat'">Lihat</span>
                    </button>
                </div>
                @error('password')
                    <p class="error-text">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex items-center justify-between pt-0.5">
                <label class="flex cursor-pointer items-center gap-2 text-xs font-medium text-charcoal/80">
                    <input type="checkbox" name="remember" value="1" class="h-4 w-4 rounded border-line text-forest focus:ring-forest/30">
                    Ingat sesi masuk saya
                </label>
            </div>

            <button type="submit" :class="submitting ? 'pointer-events-none opacity-80' : ''" class="btn-primary w-full rounded-xl py-3 text-sm shadow-sm transition hover:shadow">
                <span x-text="submitting ? 'Memverifikasi akun...' : 'Masuk ke Akun'">Masuk ke Akun</span>
                <x-icon name="arrow-right" class="h-4 w-4" />
            </button>
        </form>

        <p class="mt-5 text-center text-xs text-muted">
            Belum bergabung bersama kami?
            <a href="{{ route('register') }}" class="link font-semibold">Daftar sekarang</a>
        </p>

        {{-- 1-Click Demo Access Cards (4 Akun Uji Coba) --}}
        <div class="mt-6 rounded-2xl border border-line bg-ivory/75 p-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-[0.14em] text-forest">
                    <x-icon name="sparkles" class="h-3.5 w-3.5 text-amber" /> Akses Cepat Akun Demo
                </p>
                <span class="rounded-full bg-white px-2.5 py-0.5 font-mono text-[10px] font-semibold text-muted ring-1 ring-line">Sandi: <strong class="text-forest">password</strong></span>
            </div>
            <p class="mt-1 text-[11px] text-muted">Klik kartu di bawah untuk mengisi email &amp; sandi lalu masuk otomatis.</p>

            <div class="mt-3 grid gap-2 sm:grid-cols-2">
                @foreach ([
                    ['key' => 'customer', 'label' => 'Pembeli — Bu Ani', 'email' => 'customer@ranaya.id', 'badge' => 'Customer'],
                    ['key' => 'umkm1', 'label' => 'UMKM 1 — Rina Hampers', 'email' => 'umkm@ranaya.id', 'badge' => 'UMKM 1'],
                    ['key' => 'umkm2', 'label' => 'UMKM 2 — Kopi & Kue Cipaku', 'email' => 'umkm2@ranaya.id', 'badge' => 'UMKM 2'],
                    ['key' => 'admin', 'label' => 'Admin — Admin RANAYA', 'email' => 'admin@ranaya.id', 'badge' => 'Admin'],
                ] as $demo)
                    <button
                        type="button"
                        @click="fillDemo('{{ $demo['key'] }}', '{{ $demo['email'] }}')"
                        :class="selectedDemo === '{{ $demo['key'] }}' ? 'border-forest bg-forest text-ivory shadow-sm' : 'border-line bg-white text-charcoal hover:border-forest/40 hover:bg-sage/35'"
                        class="flex flex-col items-start gap-1 rounded-xl border p-2.5 text-left transition"
                    >
                        <span class="flex w-full items-center justify-between gap-1.5">
                            <span class="truncate text-xs font-bold" :class="selectedDemo === '{{ $demo['key'] }}' ? 'text-white' : 'text-forest'">{{ $demo['label'] }}</span>
                            <span class="shrink-0 rounded-full px-1.5 py-0.5 text-[9px] font-bold uppercase" :class="selectedDemo === '{{ $demo['key'] }}' ? 'bg-amber text-forest-800' : 'bg-sage/70 text-forest'">{{ $demo['badge'] }}</span>
                        </span>
                        <span class="w-full truncate font-mono text-[10px]" :class="selectedDemo === '{{ $demo['key'] }}' ? 'text-ivory/80' : 'text-muted'">{{ $demo['email'] }} · password</span>
                    </button>
                @endforeach
            </div>
        </div>
    </div>
@endsection
