@extends('layouts.dashboard')

@section('title', 'Riwayat Transaksi')
@section('heading', 'Riwayat transaksi')
@section('subheading', $business->name.' · semua pesanan yang memuat produk usaha Anda, termasuk ongkos kirim bagian UMKM.')

@section('content')
    <div class="grid gap-4 sm:grid-cols-3">
        <x-stat-card label="Transaksi" :value="$summary['count']" icon="receipt" />
        <x-stat-card label="Nilai transaksi" :value="rupiah($summary['gross'])" icon="banknote" tone="forest" />
        <x-stat-card label="Sudah dibayar" :value="$summary['paid']" icon="check-circle-2" tone="sage" hint="Dari transaksi terfilter" />
    </div>

    <div class="mt-5 flex flex-wrap items-center justify-between gap-3">
        <p class="text-xs text-muted">Terapkan filter lalu unduh rekap PDF sesuai data yang tampil.</p>
        <a href="{{ route('umkm.transactions.pdf', request()->query()) }}" class="btn-outline px-3.5 py-2 text-xs"><x-icon name="download" class="h-3.5 w-3.5" /> Unduh PDF</a>
    </div>

    <form method="GET" action="{{ route('umkm.transactions.index') }}" class="card mt-3 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-[11rem_11rem_11rem_auto]">
        <select name="status" class="input" aria-label="Filter status">
            <option value="">Semua status</option>
            @foreach (['pending' => 'Menunggu', 'processing' => 'Diproses', 'shipped' => 'Dikirim', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'] as $value => $label)
                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <input type="date" name="dari" value="{{ $from }}" class="input" aria-label="Dari tanggal" max="{{ now()->toDateString() }}">
        <input type="date" name="sampai" value="{{ $to }}" class="input" aria-label="Sampai tanggal" max="{{ now()->toDateString() }}">
        <button type="submit" class="btn-outline">Filter</button>
    </form>

    @if ($orders->isEmpty())
        <div class="mt-5">
            <x-empty-state icon="receipt" title="Tidak ada transaksi" description="Belum ada transaksi yang cocok dengan filter ini." />
        </div>
    @else
        <div class="card mt-5 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="table-base min-w-[820px]">
                    <thead>
                        <tr><th>Kode</th><th>Tanggal</th><th>Customer</th><th>Item Anda</th><th>Nilai</th><th>Bayar</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($orders as $order)
                            @php
                                $part = $order->orderBusinesses->firstWhere('business_id', $business->id);
                                $items = $order->items->where('business_id', $business->id);
                            @endphp
                            <tr>
                                <td><a href="{{ route('umkm.orders.show', $order) }}" class="font-medium text-forest hover:underline">{{ $order->code }}</a></td>
                                <td class="text-xs text-muted">{{ $order->created_at->translatedFormat('d M Y, H:i') }}</td>
                                <td class="text-charcoal/75">{{ $order->customer->name }}</td>
                                <td class="max-w-[16rem] truncate text-xs text-charcoal/75">{{ $items->pluck('name')->join(', ') }}</td>
                                <td class="font-semibold text-forest">{{ rupiah($part?->subtotal() ?? $items->sum('subtotal')) }}</td>
                                <td>
                                    <p class="text-xs text-charcoal/75">{{ $order->paymentLabel() }}</p>
                                    <x-badge :tone="$part->paymentStatusColor()" class="mt-1">{{ $part->paymentStatusLabel() }}</x-badge>
                                </td>
                                <td><x-badge :tone="match ($part->status) { 'completed' => 'forest', 'shipped' => 'sage', 'cancelled' => 'red', 'processing' => 'amber', default => 'neutral' }">{{ $part->statusLabel() }}</x-badge></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-5">{{ $orders->links() }}</div>
        </div>
    @endif
@endsection
