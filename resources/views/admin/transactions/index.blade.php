@extends('layouts.dashboard')

@section('title', 'Transaksi Platform')
@section('heading', 'Transaksi platform')
@section('subheading', 'Ringkasan dan riwayat semua transaksi dari katalog maupun permintaan.')

@section('content')
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Total transaksi" :value="$summary['total']" icon="receipt" />
        <x-stat-card label="Omzet selesai" :value="rupiah($summary['completed_revenue'])" icon="banknote" tone="forest" />
        <x-stat-card label="Diproses" :value="$summary['counts']['processing'] + $summary['counts']['shipped']" icon="truck" tone="sage" />
        <x-stat-card label="Dibatalkan" :value="$summary['counts']['cancelled']" icon="x-circle" tone="amber" />
    </div>

    <div id="admin-transactions-export" class="mt-5 flex flex-wrap items-center justify-between gap-3">
        <p class="text-xs text-muted">Filter berjalan otomatis — unduh rekap PDF sesuai data yang tampil.</p>
        <a href="{{ route('admin.transactions.pdf', request()->query()) }}" class="btn-outline px-3.5 py-2 text-xs"><x-icon name="download" class="h-3.5 w-3.5" /> Unduh PDF</a>
    </div>

    <form
        id="admin-transactions-filter"
        method="GET"
        action="{{ route('admin.transactions.index') }}"
        data-realtime-filter
        data-realtime-target="#admin-transactions-list,#admin-transactions-export"
        data-realtime-sync="true"
        class="card mt-3 grid gap-3 p-4 sm:grid-cols-2 xl:grid-cols-[9rem_10rem_10rem_9rem_12rem_9rem_9rem_auto]"
    >
        <select id="admin-tx-status" name="status" class="input" aria-label="Filter status">
            <option value="">Semua status</option>
            @foreach (['pending' => 'Menunggu', 'processing' => 'Diproses', 'shipped' => 'Dikirim', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'] as $value => $label)
                <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <select id="admin-tx-pay-status" name="payment_status" class="input" aria-label="Filter status bayar">
            <option value="">Semua bayar</option>
            <option value="paid" @selected(($filters['payment_status'] ?? '') === 'paid')>Lunas</option>
            <option value="partial" @selected(($filters['payment_status'] ?? '') === 'partial')>Sebagian lunas</option>
            <option value="waiting_verification" @selected(($filters['payment_status'] ?? '') === 'waiting_verification')>Menunggu verifikasi</option>
            <option value="unpaid" @selected(($filters['payment_status'] ?? '') === 'unpaid')>Belum bayar</option>
        </select>
        <select id="admin-tx-pay-method" name="payment_method" class="input" aria-label="Filter metode bayar">
            <option value="">Semua metode</option>
            <option value="sandbox" @selected(($filters['payment_method'] ?? '') === 'sandbox')>RANAYA Pay (Sandbox)</option>
            <option value="transfer" @selected(($filters['payment_method'] ?? '') === 'transfer')>Transfer</option>
            <option value="cod" @selected(($filters['payment_method'] ?? '') === 'cod')>COD</option>
        </select>
        <select id="admin-tx-refund" name="refund_status" class="input" aria-label="Filter refund">
            <option value="">Semua refund</option>
            <option value="pending" @selected(($filters['refund_status'] ?? '') === 'pending')>Perlu refund</option>
            <option value="refunded" @selected(($filters['refund_status'] ?? '') === 'refunded')>Refund selesai</option>
        </select>
        <select id="admin-tx-business" name="business_id" class="input" aria-label="Filter UMKM">
            <option value="">Semua UMKM</option>
            @foreach ($businesses as $business)
                <option value="{{ $business->id }}" @selected((string) ($filters['business_id'] ?? '') === (string) $business->id)>{{ $business->name }}</option>
            @endforeach
        </select>
        <input id="admin-tx-from" type="date" name="dari" value="{{ $filters['dari'] ?? '' }}" class="input" aria-label="Dari tanggal" max="{{ now()->toDateString() }}">
        <input id="admin-tx-to" type="date" name="sampai" value="{{ $filters['sampai'] ?? '' }}" class="input" aria-label="Sampai tanggal" max="{{ now()->toDateString() }}">
        <a href="{{ route('admin.transactions.index') }}" data-realtime-link="#admin-transactions-list,#admin-transactions-export" class="btn-outline text-xs">Reset</a>
    </form>

    <div id="admin-transactions-list">
    @if ($orders->isEmpty())
        <div class="mt-5">
            <x-empty-state icon="receipt" title="Tidak ada transaksi" description="Belum ada transaksi yang cocok dengan filter ini." />
        </div>
    @else
        <div class="dash-panel mt-5 overflow-hidden">
            <div class="dash-header-bar">
                <div>
                    <h2 class="font-serif text-xl text-forest">Ledger Transaksi Platform</h2>
                    <p class="text-xs text-muted">Data transaksi tersinkron otomatis dengan filter di atas.</p>
                </div>
                <span class="badge-forest">{{ $orders->total() }} transaksi</span>
            </div>
            <div class="overflow-x-auto">
                <table class="table-base min-w-[880px]">
                    <thead>
                        <tr><th>Kode</th><th>Tanggal</th><th>Customer</th><th>UMKM</th><th>Total</th><th>Bayar</th><th>Status</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($orders as $order)
                            <tr>
                                <td><p class="font-medium text-charcoal">{{ $order->code }}</p><p class="text-xs text-muted">{{ $order->items_count }} item</p></td>
                                <td class="text-xs text-muted">{{ $order->created_at->translatedFormat('d M Y, H:i') }}</td>
                                <td class="text-charcoal/75">{{ $order->customer->name }}</td>
                                <td class="max-w-[14rem] truncate text-xs text-charcoal/75">{{ $order->orderBusinesses->map(fn ($part) => $part->business->name)->unique()->join(', ') }}</td>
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
            <div class="p-5">{{ $orders->links() }}</div>
        </div>
    @endif
    </div>
@endsection
