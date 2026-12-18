@extends('layouts.dashboard')

@section('title', 'Detail Permintaan')
@section('heading', $demand->title)
@section('subheading', $demand->category->name.' · '.$demand->city.' · '.$demand->customer->name)

@section('actions')
    <div class="flex flex-wrap gap-2">
        @if ($demand->isOpen())
            <x-confirm-action
                :action="route('admin.demands.close', $demand)"
                method="PATCH"
                title="Tutup permintaan ini?"
                description="Permintaan akan ditandai dibatalkan oleh moderasi admin dan customer mendapat notifikasi."
                confirm-label="Ya, tutup permintaan"
                cancel-label="Batal"
                tone="danger"
                class="btn-danger text-xs"
            >
                <x-icon name="x-circle" class="h-4 w-4" /> Tutup permintaan
            </x-confirm-action>
        @endif
        <a href="{{ route('admin.demands.index') }}" class="btn-outline"><x-icon name="arrow-left" class="h-4 w-4" /> Kembali</a>
    </div>
@endsection

@section('content')
    <div class="grid gap-6 xl:grid-cols-[1fr_20rem]">
        <div class="space-y-6">
            <section class="dash-panel p-6">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-serif text-xl text-forest">Rincian kebutuhan</h2>
                    <x-badge :tone="match ($demand->status) { 'completed', 'selected' => 'forest', 'cancelled' => 'red', default => 'amber' }">{{ $demand->statusLabel() }}</x-badge>
                </div>

                <dl class="mt-4 grid grid-cols-2 gap-4 text-sm sm:grid-cols-4">
                    <div><dt class="text-xs text-muted">Jumlah</dt><dd class="mt-1 font-semibold text-charcoal">{{ compact_number($demand->quantity) }} unit</dd></div>
                    <div><dt class="text-xs text-muted">Budget maksimal</dt><dd class="mt-1 font-semibold text-charcoal">{{ rupiah($demand->max_budget) }}</dd></div>
                    <div><dt class="text-xs text-muted">Deadline</dt><dd class="mt-1 font-semibold text-charcoal">{{ $demand->deadline->translatedFormat('d M Y') }}</dd></div>
                    <div><dt class="text-xs text-muted">Kota</dt><dd class="mt-1 font-semibold text-charcoal">{{ $demand->city }}</dd></div>
                </dl>

                @if ($demand->description)
                    <div class="mt-5 border-t border-line pt-4">
                        <p class="text-xs font-semibold uppercase tracking-[0.14em] text-muted">Deskripsi</p>
                        <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-charcoal/80">{{ $demand->description }}</p>
                    </div>
                @endif

                @if (is_array($demand->items) && count($demand->items) > 0)
                    <div class="mt-5 border-t border-line pt-4">
                        <p class="text-xs font-semibold uppercase tracking-[0.14em] text-muted">Daftar item diminta ({{ count($demand->items) }} produk)</p>
                        <ul class="mt-2 divide-y divide-line rounded-xl border border-line bg-ivory/60">
                            @foreach ($demand->items as $dItem)
                                <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2 text-xs">
                                    <span><strong>{{ $dItem['name'] ?? 'Item' }}</strong> @if (! empty($dItem['notes'])) · {{ $dItem['notes'] }} @endif</span>
                                    <span class="font-semibold">{{ $dItem['quantity'] ?? 1 }} {{ $dItem['unit'] ?? 'pcs' }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($demand->order)
                    <div class="mt-5 border-t border-line pt-4">
                        <a href="{{ route('admin.orders.show', $demand->order) }}" class="btn-primary text-xs">Lihat pesanan {{ $demand->order->code }}</a>
                    </div>
                @endif
            </section>

            <section class="card overflow-hidden">
                <div class="border-b border-line px-5 py-4">
                    <h2 class="font-serif text-xl text-forest">Penawaran UMKM ({{ $offers->count() }})</h2>
                </div>

                @if ($offers->isEmpty())
                    <p class="p-5 text-sm text-muted">Belum ada penawaran masuk untuk permintaan ini.</p>
                @else
                    <ul class="divide-y divide-line/70">
                        @foreach ($offers as $offer)
                            <li class="flex flex-wrap items-start justify-between gap-3 px-5 py-4">
                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <a href="{{ route('admin.businesses.show', $offer->business) }}" class="font-semibold text-forest hover:underline">{{ $offer->business->name }}</a>
                                        <x-badge :tone="$offer->status === 'accepted' ? 'forest' : ($offer->status === 'rejected' ? 'neutral' : 'amber')">{{ ucfirst($offer->status) }}</x-badge>
                                    </div>
                                    <p class="mt-1 text-xs text-muted">Estimasi {{ $offer->estimated_days }} hari · {{ $offer->business->city }}</p>
                                    @if ($offer->notes)
                                        <p class="mt-1.5 text-xs text-charcoal/80">{{ $offer->notes }}</p>
                                    @endif
                                </div>
                                <p class="font-serif text-xl text-forest">{{ rupiah($offer->price) }}</p>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <aside class="space-y-4">
            <div class="card p-5">
                <p class="text-xs font-semibold uppercase tracking-[0.14em] text-muted">Customer</p>
                <a href="{{ route('admin.users.show', $demand->customer) }}" class="mt-2 block text-sm font-semibold text-forest hover:underline">{{ $demand->customer->name }}</a>
                <p class="text-xs text-muted">{{ $demand->customer->email }}</p>
                <p class="mt-2 text-xs text-muted">Dibuat {{ $demand->created_at->translatedFormat('d M Y, H:i') }}</p>
            </div>
        </aside>
    </div>
@endsection
