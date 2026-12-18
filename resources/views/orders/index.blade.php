@extends('layouts.app')

@section('title', 'Pesanan Saya — RANAYA')

@section('content')
    <div class="container-page py-10">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="eyebrow">Riwayat</p>
                <h1 class="mt-2 font-serif text-4xl text-forest">Pesanan saya</h1>
                <p class="mt-2 text-sm text-muted">Lacak status pesanan dari setiap UMKM.</p>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('demands.index') }}" class="btn-outline"><x-icon name="clipboard-list" class="h-4 w-4" /> Permintaan saya</a>
                <a href="{{ route('catalog.index') }}" class="btn-primary"><x-icon name="shopping-bag" class="h-4 w-4" /> Belanja lagi</a>
            </div>
        </div>

        <form method="GET" action="{{ route('orders.index') }}" class="card mt-6 grid gap-3 p-4 sm:grid-cols-[12rem_12rem_auto]">
            <select name="status" class="input" aria-label="Filter status pesanan">
                <option value="">Semua status</option>
                @foreach (['pending' => 'Menunggu', 'processing' => 'Diproses', 'shipped' => 'Dikirim', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'] as $value => $label)
                    <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="metode" class="input" aria-label="Filter metode bayar">
                <option value="">Semua metode bayar</option>
                <option value="sandbox" @selected($paymentMethod === 'sandbox')>RANAYA Pay (Sandbox)</option>
                <option value="transfer" @selected($paymentMethod === 'transfer')>Transfer manual</option>
                <option value="cod" @selected($paymentMethod === 'cod')>COD</option>
            </select>
            <button type="submit" class="btn-outline">Filter</button>
        </form>

        @if ($orders->isEmpty())
            <div class="mt-8">
                <x-empty-state icon="receipt" title="Belum ada pesanan" description="Pesanan dari katalog maupun permintaan akan muncul di sini.">
                    <x-slot:action>
                        <a href="{{ route('catalog.index') }}" class="btn-primary">Jelajahi katalog</a>
                    </x-slot:action>
                </x-empty-state>
            </div>
        @else
            <div class="mt-8 space-y-4">
                @foreach ($orders as $order)
                    @php
                        $businessNames = $order->orderBusinesses->map(fn ($part) => $part->business->name)->unique();
                    @endphp
                    <a href="{{ route('orders.show', $order) }}" class="card reveal block p-5 transition-colors hover:border-forest/25">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="font-semibold text-forest">{{ $order->code }}</p>
                                    <x-badge :tone="$order->statusColor()">{{ $order->statusLabel() }}</x-badge>
                                    @if ($order->source === 'demand')
                                        <x-badge tone="neutral">Dari permintaan</x-badge>
                                    @endif
                                </div>
                                <p class="mt-1 text-xs text-muted">{{ $order->created_at->translatedFormat('d M Y, H:i') }} · {{ $order->items->sum('quantity') }} item · {{ $businessNames->count() }} UMKM</p>
                                <p class="mt-2 text-sm text-charcoal/75">{{ $businessNames->join(', ') }}</p>
                            </div>
                            <div class="text-right">
                                <p class="font-serif text-xl text-forest">{{ rupiah($order->total) }}</p>
                                <p class="mt-1 text-xs text-muted">{{ $order->paymentLabel() }} · {{ $order->deliveryLabel() }}</p>
                                <div class="mt-1 flex flex-wrap items-center justify-end gap-1.5">
                                    <x-badge :tone="$order->paymentStatusColor()">{{ $order->paymentStatusLabel() }}</x-badge>
                                    @if ($order->payment_proof || $order->orderBusinesses->contains(fn ($part) => filled($part->payment_proof)))
                                        <span class="inline-flex items-center gap-1 text-[11px] text-forest"><x-icon name="paperclip" class="h-3 w-3" /> Bukti terunggah</span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="mt-4 flex flex-wrap gap-2 border-t border-line pt-4">
                            @foreach ($order->items->take(3) as $item)
                                <span class="rounded-full bg-ivory px-3 py-1 text-xs text-charcoal/70">{{ $item->name }} × {{ $item->quantity }}</span>
                            @endforeach
                            @if ($order->items->count() > 3)
                                <span class="rounded-full bg-ivory px-3 py-1 text-xs text-muted">+{{ $order->items->count() - 3 }} lainnya</span>
                            @endif
                        </div>
                    </a>
                @endforeach
            </div>

            <div class="mt-10">{{ $orders->links() }}</div>
        @endif
    </div>
@endsection
