@extends('layouts.auth')

@section('title', 'Masuk')

@section('content')
    <div>
        <p class="eyebrow">Selamat datang kembali</p>
        <h1 class="mt-3 font-serif text-3xl text-forest">Masuk ke RANAYA</h1>
        <p class="mt-2 text-sm leading-relaxed text-muted">Lanjutkan belanja, kelola usaha, atau pantau platform.</p>
    </div>

    <form method="POST" action="{{ route('login') }}" class="mt-8 space-y-4">
        @csrf

        <div>
            <label for="email" class="label">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="email" class="input" placeholder="nama@email.com">
            @error('email')
                <p class="error-text">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="password" class="label">Kata sandi</label>
            <input id="password" name="password" type="password" required autocomplete="current-password" class="input" placeholder="Minimal 8 karakter">
            @error('password')
                <p class="error-text">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex items-center justify-between pt-1">
            <label class="flex items-center gap-2 text-sm text-charcoal/80">
                <input type="checkbox" name="remember" value="1" class="h-4 w-4 rounded border-line text-forest focus:ring-forest/30">
                Ingat saya
            </label>
            <a href="{{ route('password.request') }}" class="link text-xs">Lupa kata sandi?</a>
        </div>

        <button type="submit" class="btn-primary w-full">Masuk</button>
    </form>

    <p class="mt-6 text-center text-sm text-muted">
        Belum punya akun?
        <a href="{{ route('register') }}" class="link">Daftar sekarang</a>
    </p>

    <div class="mt-8 rounded-xl border border-line bg-white p-4">
        <p class="flex items-center gap-2 text-xs font-semibold uppercase tracking-[0.14em] text-muted">
            <x-icon name="info" class="h-4 w-4" /> Akun demo
        </p>
        <dl class="mt-3 grid gap-2 text-xs text-charcoal/75">
            <div class="flex items-center justify-between gap-3"><dt>Customer</dt><dd class="font-mono">customer@ranaya.id</dd></div>
            <div class="flex items-center justify-between gap-3"><dt>UMKM</dt><dd class="font-mono">umkm@ranaya.id</dd></div>
            <div class="flex items-center justify-between gap-3"><dt>Admin</dt><dd class="font-mono">admin@ranaya.id</dd></div>
            <div class="flex items-center justify-between gap-3 border-t border-line pt-2"><dt>Kata sandi</dt><dd class="font-mono">password</dd></div>
        </dl>
    </div>
@endsection
