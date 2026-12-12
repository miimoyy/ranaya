@extends('layouts.app')

@section('title', 'Akses dibatasi — RANAYA')

@section('content')
    @php
        $user = auth()->user();
        $backUrl = match (true) {
            $user?->isAdmin() => route('admin.dashboard'),
            $user?->isUmkm() => route('umkm.dashboard'),
            $user?->isCustomer() => route('orders.index'),
            default => route('home'),
        };
    @endphp

    <div class="container-page py-20">
        <div class="mx-auto max-w-lg text-center">
            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-sage text-forest">
                <x-icon name="lock" class="h-6 w-6" />
            </span>
            <p class="mt-6 text-xs font-semibold uppercase tracking-[0.2em] text-muted">403 · Akses dibatasi</p>
            <h1 class="mt-3 font-serif text-4xl text-forest">Halaman ini bukan untuk peran akun Anda.</h1>
            <p class="mt-4 text-sm leading-relaxed text-muted">Gunakan menu yang tersedia di dashboard Anda. Kalau Anda merasa ini keliru, keluar lalu masuk dengan akun yang sesuai.</p>
            <div class="mt-8 flex flex-wrap justify-center gap-3">
                <a href="{{ $backUrl }}" class="btn-primary">Kembali ke halaman utama Anda</a>
                <a href="{{ route('home') }}" class="btn-outline">Beranda RANAYA</a>
            </div>
        </div>
    </div>
@endsection
