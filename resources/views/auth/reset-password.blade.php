@extends('layouts.auth')

@section('title', 'Atur Ulang Kata Sandi')

@section('content')
    <div>
        <p class="eyebrow">Pemulihan akun</p>
        <h1 class="mt-3 font-serif text-3xl text-forest">Buat kata sandi baru</h1>
        <p class="mt-2 text-sm leading-relaxed text-muted">Masukkan kata sandi baru minimal 8 karakter.</p>
    </div>

    <form method="POST" action="{{ route('password.update') }}" class="mt-6 space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <div>
            <label for="email" class="label">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email', $email) }}" required class="input">
            @error('email')<p class="error-text">{{ $message }}</p>@enderror
        </div>

        <div>
            <label for="password" class="label">Kata sandi baru</label>
            <input id="password" name="password" type="password" required class="input" placeholder="Minimal 8 karakter">
            @error('password')<p class="error-text">{{ $message }}</p>@enderror
        </div>

        <div>
            <label for="password_confirmation" class="label">Konfirmasi kata sandi baru</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required class="input" placeholder="Ulangi kata sandi baru">
        </div>

        <button type="submit" class="btn-primary w-full">Simpan kata sandi baru</button>
    </form>
@endsection
