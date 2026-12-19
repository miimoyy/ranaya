@extends('pdf.layout')

@section('title', 'Nota '.$order->code)
@section('document-title', 'Nota Pesanan')

@section('content')
    <table class="meta">
        <tr>
            <td style="width: 40%;">
                <p class="label">Kode pesanan</p>
                <p class="value">{{ $order->code }}</p>
                <p class="small muted" style="margin-top: 3px;">Dibuat {{ $order->created_at->translatedFormat('d F Y, H:i') }} WIB</p>
            </td>
            <td style="width: 30%;">
                <p class="label">Status pesanan</p>
                <p style="margin-top: 3px;"><span class="badge {{ $order->isFullyPaid() ? 'badge-forest' : 'badge-amber' }}">{{ $order->statusLabel() }}</span></p>
                <p class="small muted" style="margin-top: 3px;">{{ $order->paymentLabel() }} · {{ $order->paymentStatusLabel() }}</p>
            </td>
            <td style="width: 30%;">
                <p class="label">Customer</p>
                <p class="value">{{ $order->customer->name }}</p>
                <p class="small muted" style="margin-top: 3px;">{{ $order->customer->email }}</p>
                @if ($order->customer->phone)
                    <p class="small muted">{{ $order->customer->phone }}</p>
                @endif
            </td>
        </tr>
    </table>

    <div class="box avoid">
        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                <td style="width: 34%;">
                    <p class="label">Metode pengiriman</p>
                    <p class="small" style="margin-top: 2px;">{{ $order->deliveryLabel() }}</p>
                    @if ($order->shipping_address)
                        <p class="small muted" style="margin-top: 2px;">{{ $order->shipping_address }}</p>
                    @endif
                </td>
                <td style="width: 33%;">
                    <p class="label">Target selesai</p>
                    <p class="small" style="margin-top: 2px;">{{ $order->deadline ? $order->deadline->translatedFormat('d F Y') : 'Tidak ditentukan' }}</p>
                </td>
                <td style="width: 33%;">
                    <p class="label">Sumber pesanan</p>
                    <p class="small" style="margin-top: 2px;">{{ $order->source === 'demand' ? 'Permintaan: '.($order->demandRequest?->title ?? '—') : 'Katalog produk' }}</p>
                </td>
            </tr>
        </table>
    </div>

    @foreach ($order->orderBusinesses as $part)
        @php
            $partItems = $order->items->where('business_id', $part->business_id);
            $partCancelled = $part->status === \App\Models\Order::STATUS_CANCELLED;
            $partDiscount = $order->discountForPart($part);
            $partPayable = $order->payableSubtotalForPart($part);
        @endphp
        <div class="section avoid">
            <h2>{{ $part->business->name }}</h2>
            <p class="small muted">{{ $part->business->city }}@if ($part->business->phone) · {{ $part->business->phone }}@endif · Status bagian: {{ $part->statusLabel() }}</p>

            <table class="data">
                <thead>
                    <tr>
                        <th style="width: 48%;">Produk</th>
                        <th class="right" style="width: 16%;">Harga</th>
                        <th class="right" style="width: 12%;">Qty</th>
                        <th class="right" style="width: 24%;">Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($partItems as $item)
                        <tr>
                            <td>{{ $item->name }}</td>
                            <td class="right">{{ rupiah($item->price) }}</td>
                            <td class="right">{{ $item->quantity }}</td>
                            <td class="right">{{ rupiah($item->subtotal) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <table class="totals">
                <tr>
                    <td class="muted">Subtotal produk</td>
                    <td class="right">@if ($partCancelled)<s>{{ rupiah($partItems->sum('subtotal')) }}</s>@else{{ rupiah($partItems->sum('subtotal')) }}@endif</td>
                </tr>
                <tr>
                    <td class="muted">Ongkos kirim</td>
                    <td class="right">@if ($partCancelled)<s>{{ $part->shipping_fee > 0 ? rupiah($part->shipping_fee) : 'Gratis' }}</s>@else{{ $part->shipping_fee > 0 ? rupiah($part->shipping_fee) : 'Gratis' }}@endif</td>
                </tr>
                @if (! $partCancelled && $partDiscount > 0)
                    <tr>
                        <td class="muted">Diskon voucher</td>
                        <td class="right">−{{ rupiah($partDiscount) }}</td>
                    </tr>
                @endif
                @if ($partCancelled)
                    <tr>
                        <td class="muted" colspan="2">Bagian dibatalkan — tidak dihitung dalam total pesanan.</td>
                    </tr>
                @endif
                <tr>
                    <td class="muted" style="font-weight: bold;">Total UMKM</td>
                    <td class="right" style="font-weight: bold;">@if ($partCancelled)<s>{{ rupiah($part->subtotal()) }}</s> {{ rupiah(0) }}@else{{ rupiah($partPayable) }}@endif</td>
                </tr>
            </table>
        </div>
    @endforeach

    @php
        $activeParts = $order->orderBusinesses->reject(fn ($part) => $part->status === \App\Models\Order::STATUS_CANCELLED);
        $activeItems = $order->orderBusinesses->isEmpty()
            ? $order->items
            : $order->items->whereIn('business_id', $activeParts->pluck('business_id'));
        $activeDiscount = (float) $activeParts->sum(fn ($part) => $order->discountForPart($part));
        $activeTotal = $order->orderBusinesses->isEmpty()
            ? max(0.0, (float) $activeItems->sum('subtotal') + $order->shippingTotal() - (float) $order->discount_amount)
            : (float) $activeParts->sum(fn ($part) => $order->payableSubtotalForPart($part));
    @endphp
    <table class="totals avoid">
        <tr>
            <td class="muted">Total item</td>
            <td class="right">{{ $activeItems->sum('quantity') }} item</td>
        </tr>
        <tr>
            <td class="muted">Subtotal produk</td>
            <td class="right">{{ rupiah($activeItems->sum('subtotal')) }}</td>
        </tr>
        <tr>
            <td class="muted">Ongkos kirim</td>
            <td class="right">{{ $order->shippingTotal() > 0 ? rupiah($order->shippingTotal()) : 'Gratis' }}</td>
        </tr>
        @if ($activeDiscount > 0)
            <tr>
                <td class="muted">Diskon voucher{{ $order->voucher_code ? ' ('.$order->voucher_code.')' : '' }}</td>
                <td class="right">−{{ rupiah($activeDiscount) }}</td>
            </tr>
        @endif
        <tr class="grand">
            <td>Total pesanan</td>
            <td class="right">{{ rupiah($activeTotal) }}</td>
        </tr>
    </table>

    @if ($order->notes)
        <div class="box avoid">
            <p class="label">Catatan customer</p>
            <p class="small" style="margin-top: 3px;">{{ $order->notes }}</p>
        </div>
    @endif

    <p class="small muted" style="margin-top: 14px;">Simpan nota ini sebagai bukti pesanan. Pembayaran dilakukan manual melalui transfer atau COD sesuai kesepakatan dengan UMKM.</p>
@endsection
