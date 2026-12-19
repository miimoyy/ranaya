@extends('layouts.app')

@section('title', 'Papan Permintaan — RANAYA')
@section('description', 'Lihat permintaan pengadaan terbuka dari pembeli dan penawaran UMKM lokal Bogor di RANAYA.')

@section('content')
    <div class="container-page py-8 sm:py-12">
        <div class="relative overflow-hidden rounded-3xl border border-forest/15 bg-gradient-to-br from-forest via-forest to-forest-700 px-6 py-7 text-ivory shadow-elevated sm:px-8 sm:py-9">
            <div class="pointer-events-none absolute -right-12 -top-12 h-56 w-56 rounded-full bg-amber/20 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-16 left-1/4 h-44 w-44 rounded-full bg-sage/20 blur-2xl"></div>

            <div class="relative flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
                <div class="max-w-2xl">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-[11px] font-semibold uppercase tracking-widest text-amber-300 backdrop-blur">
                        <x-icon name="clipboard-list" class="h-3.5 w-3.5" /> Papan Permintaan Publik
                    </span>
                    <h1 class="mt-3 font-serif text-3xl text-white sm:text-4xl">Permintaan Terbuka dari Pembeli</h1>
                    <p class="mt-2.5 text-sm leading-relaxed text-ivory/80">
                        Pembeli mencantumkan kebutuhan banyak produk sekaligus beserta budget dan deadline. Sebanyak <strong>{{ $marketStats['active_umkm_count'] }} UMKM terverifikasi</strong> menawar langsung, sehingga harga transparan dan kompetitif.
                    </p>
                </div>

                <div class="flex shrink-0 flex-wrap gap-2.5">
                    @auth
                        @if (auth()->user()->isCustomer())
                            <a href="{{ route('demands.create') }}" class="inline-flex items-center gap-2 rounded-full bg-amber px-6 py-3 text-xs font-bold text-forest shadow-sm transition hover:bg-amber-300">
                                <x-icon name="plus" class="h-4 w-4" /> Ajukan permintaan baru
                            </a>
                        @endif
                    @else
                        <a href="{{ route('login') }}" class="inline-flex items-center gap-2 rounded-full bg-amber px-6 py-3 text-xs font-bold text-forest shadow-sm transition hover:bg-amber-300">
                            <x-icon name="plus" class="h-4 w-4" /> Masuk untuk mengajukan permintaan
                        </a>
                    @endauth
                </div>
            </div>
        </div>

        <form
            method="GET"
            action="{{ route('demands.index') }}"
            data-realtime-filter
            data-realtime-target="#demand-board-list"
            data-realtime-sync="true"
            class="mt-6 flex flex-col gap-3 rounded-2xl border border-line bg-white p-4 shadow-soft sm:flex-row sm:items-center sm:p-5"
        >
            <div class="relative flex-1">
                <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
                <input id="demand-board-search" type="search" name="q" value="{{ $search }}" placeholder="Cari judul permintaan..." class="input py-2.5 pl-10 text-xs" aria-label="Cari permintaan">
            </div>
            <select name="kategori" class="input py-2.5 text-xs sm:w-48" aria-label="Filter kategori">
                <option value="">Semua kategori</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->slug }}" @selected($selectedCategory === $category->slug)>{{ $category->name }}</option>
                @endforeach
            </select>
            <select name="kota" class="input py-2.5 text-xs sm:w-44" aria-label="Filter kota tujuan">
                <option value="">Semua kota</option>
                @foreach ($cities as $cityOption)
                    <option value="{{ $cityOption }}" @selected($selectedCity === $cityOption)>{{ $cityOption }}</option>
                @endforeach
            </select>
        </form>

        <div id="demand-board-list" class="mt-6">
            @if ($demands->isEmpty())
                <x-empty-state icon="clipboard-list" title="Belum ada permintaan terbuka" description="Belum ada permintaan yang cocok dengan filter ini. Ajukan permintaan pertama dan biarkan UMKM menawar.">
                    <x-slot:action>
                        @auth
                            <a href="{{ route('demands.create') }}" class="btn-primary">Buat permintaan</a>
                        @else
                            <a href="{{ route('login') }}" class="btn-primary">Masuk untuk membuat permintaan</a>
                        @endauth
                    </x-slot:action>
                </x-empty-state>
            @else
                <div class="space-y-4">
                    @foreach ($demands as $demand)
                        @php
                            $lowestOffer = $demand->offers_min_price !== null ? (float) $demand->offers_min_price : null;
                            $daysLeft = (int) now()->startOfDay()->diffInDays($demand->deadline, false);
                        @endphp
                        <article class="card reveal group overflow-hidden border border-line bg-white transition duration-200 hover:-translate-y-0.5 hover:border-forest/35 hover:shadow-elevated">
                            <a href="{{ route('demands.show', $demand) }}" class="block p-5 sm:p-6">
                                <div class="flex flex-wrap items-start justify-between gap-4">
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <x-badge :tone="match ($demand->status) { 'completed', 'selected' => 'forest', default => 'amber' }">{{ $demand->statusLabel() }}</x-badge>
                                            @if (is_array($demand->items) && count($demand->items) > 1)
                                                <x-badge tone="sage">{{ count($demand->items) }} jenis produk</x-badge>
                                            @endif
                                        </div>
                                        <h2 class="mt-2 font-serif text-xl text-forest transition group-hover:text-forest-600 sm:text-2xl">{{ $demand->title }}</h2>
                                        <p class="mt-1 text-xs text-muted">{{ $demand->category->name }} · {{ $demand->city }} · diajukan {{ $demand->created_at->translatedFormat('d M Y') }}</p>
                                    </div>

                                    <div class="flex items-center gap-4 sm:flex-col sm:items-end sm:gap-1">
                                        <span class="inline-flex items-center gap-1.5 rounded-full border border-forest/20 bg-sage/40 px-3 py-1 text-xs font-bold text-forest">
                                            <x-icon name="message-square" class="h-3.5 w-3.5" /> {{ $demand->offers_count }} penawaran masuk
                                        </span>
                                        <p class="text-xs {{ $daysLeft < 0 ? 'font-semibold text-red-600' : 'text-muted' }}">
                                            Deadline {{ $demand->deadline->translatedFormat('d M Y') }}
                                            @if ($daysLeft >= 0 && $demand->status === 'open')
                                                ({{ $daysLeft === 0 ? 'hari ini' : $daysLeft.' hari lagi' }})
                                            @endif
                                        </p>
                                    </div>
                                </div>

                                <dl class="mt-4 grid grid-cols-2 gap-3 border-t border-line pt-4 text-xs sm:grid-cols-4">
                                    <div>
                                        <dt class="text-muted">Total kebutuhan</dt>
                                        <dd class="mt-0.5 text-sm font-semibold text-charcoal">{{ compact_number($demand->quantity) }} unit</dd>
                                    </div>
                                    <div>
                                        <dt class="text-muted">Budget maksimal</dt>
                                        <dd class="mt-0.5 font-serif text-base text-forest">{{ rupiah($demand->max_budget) }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-muted">Penawaran terendah</dt>
                                        <dd class="mt-0.5 font-semibold text-charcoal">{{ $lowestOffer !== null ? rupiah($lowestOffer) : 'Belum ada' }}</dd>
                                    </div>
                                    <div class="flex items-end justify-end">
                                        <span class="inline-flex items-center gap-1 text-xs font-bold text-forest group-hover:underline">Lihat detail <x-icon name="arrow-right" class="h-3.5 w-3.5" /></span>
                                    </div>
                                </dl>
                            </a>
                        </article>
                    @endforeach
                </div>

                <div class="mt-10">{{ $demands->links('pagination.indonesia') }}</div>
            @endif
        </div>
    </div>
@endsection
