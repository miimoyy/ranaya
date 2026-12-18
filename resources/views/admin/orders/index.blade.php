@extends('layouts.dashboard')

@section('title', 'Monitoring Transaksi')
@section('heading', 'Monitoring transaksi')
@section('subheading', 'Semua pesanan dari katalog dan permintaan.')

@section('content')
    <form method="GET" action="{{ route('admin.orders.index') }}" class="card mb-5 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-[1fr_11rem_12rem_11rem_auto]">
        <div class="relative">
            <x-icon name="search" class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
            <input type="search" name="q" value="{{ $search }}" placeholder="Cari kode pesanan atau customer..." class="input pl-11" aria-label="Cari pesanan">
        </div>
        <select name="status" class="input" aria-label="Filter status">
            <option value="">Semua status</option>
            <option value="pending" @selected($status === 'pending')>Menunggu</option>
            <option value="processing" @selected($status === 'processing')>Diproses</option>
            <option value="shipped" @selected($status === 'shipped')>Dikirim</option>
            <option value="completed" @selected($status === 'completed')>Selesai</option>
            <option value="cancelled" @selected($status === 'cancelled')>Dibatalkan</option>
        </select>
        <select name="metode" class="input" aria-label="Filter metode bayar">
            <option value="">Semua metode bayar</option>
            <option value="sandbox" @selected(($metode ?? '') === 'sandbox')>RANAYA Pay (Sandbox)</option>
            <option value="transfer" @selected(($metode ?? '') === 'transfer')>Transfer manual</option>
            <option value="cod" @selected(($metode ?? '') === 'cod')>COD</option>
        </select>
        <select name="refund" class="input" aria-label="Filter refund">
            <option value="">Semua refund</option>
            <option value="pending" @selected(($refund ?? '') === 'pending')>Perlu Refund</option>
            <option value="refunded" @selected(($refund ?? '') === 'refunded')>Refund Selesai</option>
        </select>
        <button type="submit" class="btn-outline">Filter</button>
    </form>

    @if ($orders->isEmpty())
        <x-empty-state icon="receipt" title="Tidak ada pesanan" description="Belum ada pesanan yang cocok dengan filter ini." />
    @else
        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="table-base min-w-[860px]">
                    <thead>
                        <tr><th>Kode</th><th>Customer</th><th>UMKM</th><th>Item</th><th>Total</th><th>Bayar</th><th>Status</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($orders as $order)
                            <tr>
                                <td>
                                    <p class="font-medium text-charcoal">{{ $order->code }}</p>
                                    <p class="text-xs text-muted">{{ $order->created_at->translatedFormat('d M Y, H:i') }}</p>
                                </td>
                                <td class="text-charcoal/75">{{ $order->customer->name }}</td>
                                <td class="text-charcoal/75">{{ $order->orderBusinesses->map(fn ($part) => $part->business->name)->unique()->join(', ') }}</td>
                                <td class="text-charcoal/75">{{ $order->items_count }}</td>
                                <td class="font-semibold text-forest">{{ rupiah($order->total) }}</td>
                                <td>
                                    <p class="text-xs text-charcoal/75">{{ $order->paymentLabel() }}</p>
                                    <x-badge :tone="$order->paymentStatusColor()" class="mt-1">{{ $order->paymentStatusLabel() }}</x-badge>
                                </td>
                                <td><x-badge :tone="$order->statusColor()">{{ $order->statusLabel() }}</x-badge></td>
                                <td><a href="{{ route('admin.orders.show', $order) }}" class="link text-xs">Detail</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="mt-8">{{ $orders->links() }}</div>
    @endif
@endsection
