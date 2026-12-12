@extends('layouts.app')

@section('title', 'Halaman tidak ditemukan — RANAYA')

@section('content')
    <div class="container-page py-20">
        <div class="mx-auto max-w-lg text-center">
            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-sage text-forest">
                <x-icon name="search" class="h-6 w-6" />
            </span>
            <p class="mt-6 text-xs font-semibold uppercase tracking-[0.2em] text-muted">404 · Tidak ditemukan</p>
            <h1 class="mt-3 font-serif text-4xl text-forest">Yang Anda cari sudah tidak ada.</h1>
            <p class="mt-4 text-sm leading-relaxed text-muted">Produk, toko, atau halaman ini mungkin sudah dihapus atau alamatnya berubah.</p>
            <div class="mt-8 flex flex-wrap justify-center gap-3">
                <a href="{{ route('catalog.index') }}" class="btn-primary">Jelajahi katalog</a>
                <a href="{{ route('home') }}" class="btn-outline">Beranda RANAYA</a>
            </div>
        </div>
    </div>
@endsection
