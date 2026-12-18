@extends('layouts.auth')

@section('title', 'Lupa Kata Sandi')

@section('content')
    <div>
        <p class="eyebrow">Pemulihan akun</p>
        <h1 class="mt-3 font-serif text-3xl text-forest">Lupa kata sandi?</h1>
        <p class="mt-2 text-sm leading-relaxed text-muted">Masukkan email akun Anda untuk mendapatkan tautan atur ulang kata sandi.</p>
    </div>

    @if (session('status'))
        <div class="mt-6 rounded-xl border border-forest/20 bg-sage/60 p-4 text-sm text-forest">
            <p class="font-medium">{{ session('status') }}</p>
            @if (session('demo_reset_url'))
                <a href="{{ session('demo_reset_url') }}" class="btn-primary mt-3 inline-flex px-3.5 py-2 text-xs">Buka tautan reset kata sandi</a>
            @endif
        </div>
    @endif

    <form method="POST" action="{{ route('password.email') }}" class="mt-6 space-y-4">
        @csrf

        <div>
            <label for="email" class="label">Email terdaftar</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus class="input" placeholder="nama@email.com">
            @error('email')<p class="error-text">{{ $message }}</p>@enderror
        </div>

        <button type="submit" class="btn-primary w-full">Kirim tautan reset</button>
    </form>

    <p class="mt-6 text-center text-sm text-muted">
        Ingat kata sandi?
        <a href="{{ route('login') }}" class="link">Kembali ke halaman masuk</a>
    </p>
@endsection
