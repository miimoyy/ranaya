@extends('layouts.app')

@section('title', $demand->title.' — Permintaan RANAYA')
@section('description', \Illuminate\Support\Str::limit(strip_tags($demand->description ?: $demand->title), 150))

@section('content')
    <div class="container-page py-8 sm:py-12">
        <nav class="mb-6 flex flex-wrap items-center gap-2 text-xs text-muted" aria-label="Breadcrumb">
            <a href="{{ route('home') }}" class="hover:text-forest">Beranda</a>
            <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('demands.index') }}" class="hover:text-forest">Papan permintaan</a>
            <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-medium text-charcoal">{{ $demand->title }}</span>
        </nav>

        <div class="grid gap-6 lg:grid-cols-[1fr_20rem]">
            <section class="card p-6 sm:p-8">
                <div class="flex flex-wrap items-center gap-2">
                    <x-badge :tone="match ($demand->status) { 'completed', 'selected' => 'forest', default => 'amber' }">{{ $demand->statusLabel() }}</x-badge>
                    <span class="text-xs text-muted">{{ $demand->category->name }} · {{ $demand->city }}</span>
                </div>

                <h1 class="mt-3 font-serif text-3xl leading-tight text-forest">{{ $demand->title }}</h1>
                <p class="mt-2 text-xs text-muted">Diajukan {{ $demand->created_at->translatedFormat('d M Y') }} oleh pembeli terverifikasi RANAYA.</p>

                @if ($demand->description)
                    <div class="mt-5 whitespace-pre-line text-sm leading-relaxed text-charcoal/80">{{ $demand->description }}</div>
                @endif

                @if (is_array($demand->items) && count($demand->items) > 0)
                    <h2 class="mt-6 font-serif text-xl text-forest">Rincian kebutuhan</h2>
                    <ul class="mt-3 divide-y divide-line rounded-2xl border border-line">
                        @foreach ($demand->items as $item)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm">
                                <span class="font-medium text-charcoal">{{ $item['name'] ?? 'Item' }}</span>
                                <span class="text-xs text-muted">{{ $item['quantity'] ?? 1 }} {{ $item['unit'] ?? 'pcs' }}@if (! empty($item['notes'])) · {{ $item['notes'] }}@endif</span>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <dl class="mt-6 grid grid-cols-2 gap-4 border-t border-line pt-5 text-sm sm:grid-cols-4">
                    <div>
                        <dt class="text-xs text-muted">Total kebutuhan</dt>
                        <dd class="mt-0.5 font-semibold text-charcoal">{{ compact_number($demand->quantity) }} unit</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted">Budget maksimal</dt>
                        <dd class="mt-0.5 font-serif text-lg text-forest">{{ rupiah($demand->max_budget) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted">Kota tujuan</dt>
                        <dd class="mt-0.5 font-semibold text-charcoal">{{ $demand->city }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted">Deadline</dt>
                        <dd class="mt-0.5 font-semibold text-charcoal">{{ $demand->deadline->translatedFormat('d M Y') }}</dd>
                    </div>
                </dl>
            </section>

            <aside class="space-y-4 lg:sticky lg:top-24 lg:self-start">
                <div class="card p-5">
                    <p class="text-xs font-semibold uppercase tracking-wider text-forest">Penawaran UMKM</p>
                    <p class="mt-2 font-serif text-3xl text-forest">{{ $demand->offers_count }}</p>
                    <p class="text-xs text-muted">penawaran masuk{{ $lowestOffer !== null ? ' · terendah '.rupiah($lowestOffer) : '' }}</p>

                    <div class="mt-4 space-y-2 border-t border-line pt-4">
                        @guest
                            <a href="{{ route('login') }}" class="btn-primary w-full">Masuk untuk mengajukan permintaan</a>
                            <p class="text-xs leading-relaxed text-muted">UMKM? Masuk dengan akun UMKM untuk mengirim penawaran pada permintaan yang cocok dengan kategori dan kota usaha Anda.</p>
                        @endguest

                        @auth
                            @if (auth()->user()->isCustomer())
                                <a href="{{ route('demands.create') }}" class="btn-primary w-full">Ajukan permintaan serupa</a>
                            @elseif (auth()->user()->isUmkm())
                                <a href="{{ route('umkm.demands.show', $demand) }}" class="btn-primary w-full">Kirim penawaran</a>
                            @endif
                        @endauth

                        <a href="{{ route('demands.index') }}" class="btn-outline w-full">Kembali ke papan permintaan</a>
                    </div>
                </div>
            </aside>
        </div>
    </div>
@endsection
