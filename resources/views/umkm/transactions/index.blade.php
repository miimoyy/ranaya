@extends('layouts.dashboard')

@section('title', 'Riwayat Transaksi & Komisi')
@section('heading', 'Riwayat transaksi & komisi platform')
@section('subheading', $business->name.' · rincian transaksi langsung ke toko, potongan komisi %, dan pendapatan bersih.')

@section('content')
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Transaksi" :value="$summary['count']" icon="receipt" />
        <x-stat-card label="Nilai transaksi" :value="rupiah($summary['gross'])" icon="banknote" tone="sage" />
        <x-stat-card label="Potongan komisi platform" :value="rupiah($summary['platform_fee'] ?? 0)" icon="percent" tone="amber" />
        <x-stat-card label="Hak bersih UMKM" :value="rupiah($summary['net'] ?? 0)" icon="check-circle-2" tone="forest" hint="{{ $summary['paid'] }} transaksi lunas" />
    </div>

    <div id="umkm-transactions-export" class="dash-panel mt-5 flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
        <p class="text-xs text-muted">Pembayaran masuk langsung ke toko Anda; filter berjalan otomatis dan dapat diunduh sebagai PDF.</p>
        <a href="{{ route('umkm.transactions.pdf', request()->query()) }}" class="btn-outline !py-2 text-xs"><x-icon name="download" class="h-3.5 w-3.5" /> Unduh PDF</a>
    </div>

    <form
        id="umkm-transactions-filter"
        method="GET"
        action="{{ route('umkm.transactions.index') }}"
        data-realtime-filter
        data-realtime-target="#umkm-transactions-list,#umkm-transactions-export"
        data-realtime-sync="true"
        class="card mt-3 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-[11rem_11rem_11rem_auto]"
    >
        <select id="umkm-tx-status" name="status" class="input" aria-label="Filter status">
            <option value="">Semua status</option>
            @foreach (['pending' => 'Menunggu', 'processing' => 'Diproses', 'shipped' => 'Dikirim', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'] as $value => $label)
                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <input id="umkm-tx-from" type="date" name="dari" value="{{ $from }}" class="input" aria-label="Dari tanggal" max="{{ now()->toDateString() }}">
        <input id="umkm-tx-to" type="date" name="sampai" value="{{ $to }}" class="input" aria-label="Sampai tanggal" max="{{ now()->toDateString() }}">
        <a href="{{ route('umkm.transactions.index') }}" data-realtime-link="#umkm-transactions-list,#umkm-transactions-export" class="btn-outline text-xs">Reset</a>
    </form>

    <div id="umkm-transactions-list">
    @if ($orders->isEmpty())
        <div class="mt-5">
            <x-empty-state icon="receipt" title="Tidak ada transaksi" description="Belum ada transaksi yang cocok dengan filter ini." />
        </div>
    @else
        <div class="card mt-5 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="table-base min-w-[920px]">
                    <thead>
                        <tr><th>Kode</th><th>Tanggal</th><th>Customer</th><th>Item Anda</th><th>Dibayar</th><th>Komisi Platform</th><th>Hak Bersih</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($orders as $order)
                            @php
                                $part = $order->orderBusinesses->firstWhere('business_id', $business->id);
                                $items = $order->items->where('business_id', $business->id);
                                $payable = $part ? $order->payableSubtotalForPart($part) : $items->sum('subtotal');
                                $feePct = (float) ($part->platform_fee_percent ?? 5);
                                $feeAmt = (float) ($part->platform_fee ?? 0);
                                $netAmt = (float) ($part->seller_net_amount ?: max(0, $payable - $feeAmt));
                            @endphp
                            <tr>
                                <td><a href="{{ route('umkm.orders.show', $order) }}" class="font-medium text-forest hover:underline">{{ $order->code }}</a></td>
                                <td class="text-xs text-muted">{{ $order->created_at->translatedFormat('d M Y, H:i') }}</td>
                                <td class="text-charcoal/75">{{ $order->customer->name }}</td>
                                <td class="max-w-[14rem] truncate text-xs text-charcoal/75">{{ $items->pluck('name')->join(', ') }}</td>
                                <td class="font-medium text-charcoal">
                                    {{ rupiah($payable) }}
                                    <span class="block text-[11px] text-muted">{{ $order->paymentLabel() }}</span>
                                </td>
                                <td class="text-xs text-amber-700">
                                    −{{ rupiah($feeAmt) }}
                                    <span class="block text-[10px] text-muted">Tarif {{ number_format($feePct, 1, ',', '.') }}%</span>
                                </td>
                                <td class="font-semibold text-forest">{{ rupiah($netAmt) }}</td>
                                <td>
                                    <x-badge :tone="match ($part->status) { 'completed' => 'forest', 'shipped' => 'sage', 'cancelled' => 'red', 'processing' => 'amber', default => 'neutral' }">{{ $part->statusLabel() }}</x-badge>
                                    <x-badge :tone="$part->paymentStatusColor()" class="mt-1">{{ $part->paymentStatusLabel() }}</x-badge>
                                </td>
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
