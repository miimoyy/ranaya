@extends('layouts.dashboard')

@section('title', 'Monitoring Transaksi')
@section('heading', 'Monitoring transaksi')
@section('subheading', 'Semua pesanan dari katalog dan permintaan.')

@section('content')
    <form
        id="admin-orders-filter"
        method="GET"
        action="{{ route('admin.orders.index') }}"
        data-realtime-filter
        data-realtime-target="#admin-orders-list"
        data-realtime-sync="true"
        class="card mb-5 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-[1fr_11rem_12rem_11rem_auto]"
    >
        <div class="relative">
            <x-icon name="search" class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
            <input id="admin-orders-q" type="search" name="q" value="{{ $search }}" placeholder="Cari kode pesanan atau customer..." class="input pl-11" aria-label="Cari pesanan">
        </div>
        <select id="admin-orders-status" name="status" class="input" aria-label="Filter status">
            <option value="">Semua status</option>
            <option value="pending" @selected($status === 'pending')>Menunggu</option>
            <option value="processing" @selected($status === 'processing')>Diproses</option>
            <option value="shipped" @selected($status === 'shipped')>Dikirim</option>
            <option value="completed" @selected($status === 'completed')>Selesai</option>
            <option value="cancelled" @selected($status === 'cancelled')>Dibatalkan</option>
        </select>
        <select id="admin-orders-metode" name="metode" class="input" aria-label="Filter metode bayar">
            <option value="">Semua metode bayar</option>
            <option value="sandbox" @selected(($metode ?? '') === 'sandbox')>RANAYA Pay (Sandbox)</option>
            <option value="transfer" @selected(($metode ?? '') === 'transfer')>Transfer manual</option>
            <option value="cod" @selected(($metode ?? '') === 'cod')>COD</option>
        </select>
        <select id="admin-orders-refund" name="refund" class="input" aria-label="Filter refund">
            <option value="">Semua refund</option>
            <option value="pending" @selected(($refund ?? '') === 'pending')>Perlu Refund</option>
            <option value="refunded" @selected(($refund ?? '') === 'refunded')>Refund Selesai</option>
        </select>
        <a href="{{ route('admin.orders.index') }}" data-realtime-link="#admin-orders-list" class="btn-outline text-xs">Reset</a>
    </form>

    <div id="admin-orders-list">
    @if ($orders->isEmpty())
        <x-empty-state icon="receipt" title="Tidak ada pesanan" description="Belum ada pesanan yang cocok dengan filter ini." />
    @else
        <div class="dash-panel overflow-hidden">
            <div class="dash-header-bar">
                <div>
                    <h2 class="font-serif text-xl text-forest">Daftar Pesanan Platform</h2>
                    <p class="text-xs text-muted">Menampilkan status pembayaran langsung ke toko, metode kirim, dan status penyelesaian.</p>
                </div>
                <span class="badge-forest">{{ $orders->total() }} pesanan</span>
            </div>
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
                                {{-- FR-41: pesanan batal tampilkan total sebenarnya, bukan Rp0 hasil rekalkulasi. --}}
                                <td class="font-semibold text-forest">{{ rupiah($order->displayTotal()) }}</td>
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
    </div>
@endsection
