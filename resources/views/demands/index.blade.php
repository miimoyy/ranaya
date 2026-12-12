@extends('layouts.app')

@section('title', 'Permintaan Saya — RANAYA')

@section('content')
    <div class="container-page py-10">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="eyebrow">Demand-to-Production</p>
                <h1 class="mt-2 font-serif text-4xl text-forest">Permintaan saya</h1>
                <p class="mt-2 text-sm text-muted">Ajukan kebutuhan, bandingkan penawaran UMKM, lalu pilih yang terbaik.</p>
            </div>
            <a href="{{ route('demands.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Ajukan permintaan</a>
        </div>

        @if ($demands->isEmpty())
            <div class="mt-8">
                <x-empty-state icon="clipboard-list" title="Belum ada permintaan" description="Butuh hampers, konsumsi acara, atau paket hadiah dalam jumlah besar? Ajukan permintaan dan biarkan UMKM menawar.">
                    <x-slot:action>
                        <a href="{{ route('demands.create') }}" class="btn-primary">Buat permintaan pertama</a>
                    </x-slot:action>
                </x-empty-state>
            </div>
        @else
            <div class="mt-8 space-y-4">
                @foreach ($demands as $demand)
                    <a href="{{ route('demands.show', $demand) }}" class="card block p-5 transition-colors hover:border-forest/25">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="font-serif text-xl text-forest">{{ $demand->title }}</h2>
                                    <x-badge :tone="match ($demand->status) { 'completed', 'selected' => 'forest', 'cancelled' => 'red', default => 'amber' }">{{ $demand->statusLabel() }}</x-badge>
                                </div>
                                <p class="mt-1 text-xs text-muted">{{ $demand->category->name }} · {{ $demand->city }} · diajukan {{ $demand->created_at->translatedFormat('d M Y') }}</p>
                            </div>
                            <div class="text-right">
                                <p class="text-sm font-semibold text-forest">{{ $demand->offers_count }} penawaran</p>
                                <p class="mt-1 text-xs text-muted">Deadline {{ $demand->deadline->translatedFormat('d M Y') }}</p>
                            </div>
                        </div>

                        <dl class="mt-4 grid grid-cols-2 gap-3 border-t border-line pt-4 text-xs sm:grid-cols-4">
                            <div>
                                <dt class="text-muted">Jumlah</dt>
                                <dd class="mt-0.5 font-semibold text-charcoal">{{ compact_number($demand->quantity) }} unit</dd>
                            </div>
                            <div>
                                <dt class="text-muted">Budget maksimal</dt>
                                <dd class="mt-0.5 font-semibold text-charcoal">{{ rupiah($demand->max_budget) }}</dd>
                            </div>
                            <div>
                                <dt class="text-muted">Kategori</dt>
                                <dd class="mt-0.5 font-semibold text-charcoal">{{ $demand->category->name }}</dd>
                            </div>
                            <div>
                                <dt class="text-muted">Kota</dt>
                                <dd class="mt-0.5 font-semibold text-charcoal">{{ $demand->city }}</dd>
                            </div>
                        </dl>
                    </a>
                @endforeach
            </div>

            <div class="mt-10">{{ $demands->links() }}</div>
        @endif
    </div>
@endsection
