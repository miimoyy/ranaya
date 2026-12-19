@extends('layouts.dashboard')

@section('title', 'Pesanan Masuk')
@section('heading', 'Pesanan masuk')
@section('subheading', 'Pesanan untuk bagian usaha Anda, termasuk pesanan gabungan.')

@section('content')
    <div id="umkm-orders-pills" class="mb-5 flex flex-wrap gap-2">
        @php
            $tabs = ['' => 'Semua', 'pending' => 'Menunggu', 'processing' => 'Diproses', 'shipped' => 'Dikirim', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'];
        @endphp
        @foreach ($tabs as $value => $label)
            <a href="{{ route('umkm.orders.index', array_filter(['status' => $value, 'dari' => $from ?: null, 'sampai' => $to ?: null])) }}" data-realtime-link="#umkm-orders-list,#umkm-orders-pills" class="{{ $status === $value ? 'pill-filter-active' : 'pill-filter' }}">{{ $label }}</a>
        @endforeach
    </div>

    <form
        id="umkm-orders-filter"
        method="GET"
        action="{{ route('umkm.orders.index') }}"
        data-realtime-filter
        data-realtime-target="#umkm-orders-list,#umkm-orders-pills"
        data-realtime-sync="true"
        class="card mb-5 grid gap-3 p-4 sm:grid-cols-[11rem_11rem_auto]"
    >
        @if ($status)
            <input type="hidden" name="status" value="{{ $status }}">
        @endif
        <input id="umkm-orders-from" type="date" name="dari" value="{{ $from }}" class="input" aria-label="Dari tanggal" max="{{ now()->toDateString() }}">
        <input id="umkm-orders-to" type="date" name="sampai" value="{{ $to }}" class="input" aria-label="Sampai tanggal" max="{{ now()->toDateString() }}">
        <a href="{{ route('umkm.orders.index') }}" data-realtime-link="#umkm-orders-list,#umkm-orders-pills" class="btn-outline text-xs">Reset</a>
    </form>

    <div id="umkm-orders-list">
    @if ($orders->isEmpty())
        <x-empty-state icon="receipt" title="Belum ada pesanan" description="Pesanan dari katalog dan permintaan yang relevan akan muncul di sini." />
    @else
        <div class="space-y-4">
            @foreach ($orders as $order)
                @php
                    $part = $order->orderBusinesses->firstWhere('business_id', $business->id);
                    $items = $order->items->where('business_id', $business->id);
                @endphp
                <a href="{{ route('umkm.orders.show', $order) }}" class="dash-panel-hover block p-5">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="font-semibold text-forest">{{ $order->code }}</p>
                                <x-badge :tone="match ($part->status) { 'completed' => 'forest', 'shipped' => 'sage', 'cancelled' => 'red', 'processing' => 'amber', default => 'neutral' }">{{ $part->status === 'shipped' && $order->delivery_method === 'pickup' ? 'Siap diambil' : $part->statusLabel() }}</x-badge>
                                @if ($order->source === 'demand')
                                    <x-badge tone="neutral">Dari permintaan</x-badge>
                                @endif
                            </div>
                            <p class="mt-1 text-xs text-muted">{{ $order->created_at->translatedFormat('d M Y, H:i') }} · {{ $order->customer->name }}</p>
                            <p class="mt-2 text-sm text-charcoal/75">{{ $items->pluck('name')->join(', ') }}</p>
                        </div>
                        <div class="text-right">
                            {{-- FR-40: tampilkan total yang harus dibayar (sesudah diskon), bukan subtotal pra-diskon. --}}
                            <p class="font-serif text-xl text-forest">{{ rupiah($part->status === 'cancelled' ? $part->subtotal() : $order->payableSubtotalForPart($part)) }}</p>
                            <p class="mt-1 text-xs text-muted">{{ $items->sum('quantity') }} item · {{ $order->payment_method === 'transfer' && $part->payment_status !== 'paid' ? 'Simulasi Gateway' : $order->paymentLabel() }}</p>
                            {{-- FR-39: status lama waiting/rejected ditampilkan sebagai belum dibayar. --}}
                            <x-badge :tone="$part->payment_status === 'paid' ? 'forest' : 'amber'" class="mt-1.5">{{ $part->paymentBadgeLabel($order) }}</x-badge>
                        </div>
                    </div>
                </a>
            @endforeach
        </div>

        <div class="mt-8">{{ $orders->links() }}</div>
    @endif
    </div>
@endsection
