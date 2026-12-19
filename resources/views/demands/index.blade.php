@extends('layouts.app')

@section('title', 'Permintaan Saya — RANAYA')

@section('content')
    <div class="container-page py-8 sm:py-12">
        {{-- Editorial Hero Banner: Savings + UMKM Collaboration --}}
        <div class="relative overflow-hidden rounded-3xl border border-forest/15 bg-gradient-to-br from-forest via-forest to-forest-700 px-6 py-7 text-ivory shadow-elevated sm:px-8 sm:py-9">
            <div class="pointer-events-none absolute -right-12 -top-12 h-56 w-56 rounded-full bg-amber/20 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-16 left-1/4 h-44 w-44 rounded-full bg-sage/20 blur-2xl"></div>

            <div class="relative flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
                <div class="max-w-2xl">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-[11px] font-semibold uppercase tracking-widest text-amber-300 backdrop-blur">
                        <x-icon name="sparkles" class="h-3.5 w-3.5" /> Demand-to-Production &amp; Kolaborasi UMKM
                    </span>
                    <h1 class="mt-3 font-serif text-3xl text-white sm:text-4xl">Ajukan Banyak Produk, Dapatkan Penawaran Kompetitif UMKM</h1>
                    <p class="mt-2.5 text-sm leading-relaxed text-ivory/80">
                        Gabungkan berbagai produk berbeda (hampers, konsumsi acara, suvenir, bahan usaha) dalam 1 permintaan. Sebanyak <strong>{{ $marketStats['active_umkm_count'] }} UMKM terverifikasi</strong> dapat menawar langsung tanpa perantara sehingga harga transparan dan kompetitif di bawah budget Anda.
                    </p>
                </div>

                <div class="flex shrink-0 flex-wrap gap-2.5">
                    <a href="{{ route('demands.create') }}" class="inline-flex items-center gap-2 rounded-full bg-amber px-6 py-3 text-xs font-bold text-forest shadow-sm transition hover:bg-amber-300">
                        <x-icon name="plus" class="h-4 w-4" /> Ajukan permintaan baru
                    </a>
                </div>
            </div>

            <div class="relative mt-6 grid gap-3 border-t border-white/15 pt-5 sm:grid-cols-3">
                <div class="flex items-start gap-3 rounded-2xl bg-white/10 p-3.5 backdrop-blur-sm">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-amber/20 text-amber-300">
                        <x-icon name="trending-down" class="h-4 w-4" />
                    </span>
                    <div>
                        @if ($marketStats['accepted_count'] > 0 && $marketStats['avg_saved_rp'] > 0)
                            <p class="text-xs font-bold text-white">Rata-rata Hemat {{ rupiah($marketStats['avg_saved_rp']) }}</p>
                            <p class="mt-0.5 text-[11px] text-ivory/75">Selisih nyata penawaran terpilih vs budget dari {{ $marketStats['accepted_count'] }} pengadaan selesai ({{ number_format($marketStats['avg_saved_pct'], 1, ',', '.') }}%).</p>
                        @else
                            <p class="text-xs font-bold text-white">Transparan vs Budget Anda</p>
                            <p class="mt-0.5 text-[11px] text-ivory/75">{{ $marketStats['total_offers_count'] }} penawaran tercatat di sistem langsung dari produsen UMKM tanpa markup perantara.</p>
                        @endif
                    </div>
                </div>
                <div class="flex items-start gap-3 rounded-2xl bg-white/10 p-3.5 backdrop-blur-sm">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-amber/20 text-amber-300">
                        <x-icon name="layers" class="h-4 w-4" />
                    </span>
                    <div>
                        <p class="text-xs font-bold text-white">Kolaborasi Multi-Produk</p>
                        <p class="mt-0.5 text-[11px] text-ivory/75">Satu form untuk memesan bermacam-macam barang sekaligus sesuai jadwal Anda.</p>
                    </div>
                </div>
                <div class="flex items-start gap-3 rounded-2xl bg-white/10 p-3.5 backdrop-blur-sm">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-amber/20 text-amber-300">
                        <x-icon name="shield-check" class="h-4 w-4" />
                    </span>
                    <div>
                        <p class="text-xs font-bold text-white">Bandingkan &amp; Escrow Aman</p>
                        <p class="mt-0.5 text-[11px] text-ivory/75">Pilih penawaran termurah atau tercepat dengan dana aman di Escrow RANAYA.</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- Filter Bar Realtime --}}
        <form
            method="GET"
            action="{{ route('demands.index') }}"
            data-realtime-filter
            data-realtime-target="#demand-list,#demand-pills"
            data-realtime-sync="true"
            class="mt-6 flex flex-col gap-3 rounded-2xl border border-line bg-white p-4 shadow-soft sm:flex-row sm:items-center sm:justify-between sm:p-5"
        >
            <div id="demand-pills" class="flex flex-wrap gap-2">
                @foreach (['' => 'Semua', 'open' => 'Terbuka', 'selected' => 'Dipilih', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'] as $key => $label)
                    <a href="{{ route('demands.index', array_filter(['status' => $key ?: null, 'q' => ($search ?? '') ?: null])) }}" data-realtime-link="#demand-list,#demand-pills" class="{{ ($status ?? '') === $key ? 'pill-filter-active' : 'pill-filter' }}">{{ $label }}</a>
                @endforeach
            </div>

            <div class="relative sm:w-72">
                @if (($status ?? '') !== '')
                    <input type="hidden" name="status" value="{{ $status }}">
                @endif
                <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
                <input id="demand-search-input" type="search" name="q" value="{{ $search ?? '' }}" placeholder="Cari judul permintaan..." class="input py-2.5 pl-10 text-xs" aria-label="Cari permintaan">
            </div>
        </form>

        {{-- Demand Cards --}}
        <div id="demand-list" class="mt-6">
            @if ($demands->isEmpty())
                <x-empty-state icon="clipboard-list" title="Belum ada permintaan" description="Butuh hampers, konsumsi acara, atau paket berisi banyak produk berbeda dengan harga lebih hemat? Ajukan permintaan dan biarkan UMKM Bogor menawar.">
                    <x-slot:action>
                        <a href="{{ route('demands.create') }}" class="btn-primary">Buat permintaan pertama</a>
                    </x-slot:action>
                </x-empty-state>
            @else
                <div class="space-y-4">
                    @foreach ($demands as $demand)
                        @php
                            $lowestOffer = $demand->offers_min_price !== null ? (float) $demand->offers_min_price : null;
                            $realSaved = $lowestOffer !== null ? max(0.0, (float) $demand->max_budget - $lowestOffer) : 0.0;
                            $daysLeft = (int) now()->startOfDay()->diffInDays($demand->deadline, false);
                        @endphp
                        <article class="card reveal group overflow-hidden border border-line bg-white transition duration-200 hover:-translate-y-0.5 hover:border-forest/35 hover:shadow-elevated">
                            <a href="{{ route('demands.show', $demand) }}" class="block p-5 sm:p-6">
                                <div class="flex flex-wrap items-start justify-between gap-4">
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <x-badge :tone="match ($demand->status) { 'completed', 'selected' => 'forest', 'cancelled' => 'red', default => 'amber' }">{{ $demand->statusLabel() }}</x-badge>
                                            @if (is_array($demand->items) && count($demand->items) > 1)
                                                <x-badge tone="sage">{{ count($demand->items) }} jenis produk kolaborasi</x-badge>
                                            @endif
                                            @if ($lowestOffer !== null && $realSaved > 0)
                                                <span class="inline-flex items-center gap-1 rounded-full bg-forest/10 px-2.5 py-0.5 text-[11px] font-semibold text-forest">
                                                    <x-icon name="trending-down" class="h-3 w-3" /> Hemat nyata {{ rupiah($realSaved) }} dari budget
                                                </span>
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

                                @if (is_array($demand->items) && count($demand->items) > 0)
                                    <div class="mt-4 flex flex-wrap gap-1.5">
                                        @foreach (array_slice($demand->items, 0, 4) as $dItem)
                                            <span class="rounded-full border border-line bg-ivory px-3 py-1 text-xs text-charcoal">
                                                {{ $dItem['name'] ?? 'Item' }} · <strong>{{ $dItem['quantity'] ?? 1 }} {{ $dItem['unit'] ?? 'pcs' }}</strong>
                                            </span>
                                        @endforeach
                                        @if (count($demand->items) > 4)
                                            <span class="rounded-full bg-ivory px-3 py-1 text-xs text-muted">+{{ count($demand->items) - 4 }} produk lain</span>
                                        @endif
                                    </div>
                                @endif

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
                                        <dt class="text-muted">Estimasi harga / unit</dt>
                                        <dd class="mt-0.5 font-semibold text-charcoal">{{ rupiah((float) $demand->max_budget / max(1, $demand->quantity)) }}</dd>
                                    </div>
                                    <div class="flex items-end justify-end">
                                        <span class="inline-flex items-center gap-1 text-xs font-bold text-forest group-hover:underline">Buka &amp; bandingkan <x-icon name="arrow-right" class="h-3.5 w-3.5" /></span>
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
