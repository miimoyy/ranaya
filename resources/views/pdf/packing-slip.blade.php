@extends('pdf.layout')

@section('title', 'Label Pengiriman '.$order->code)
@section('document-title', 'Label Pengiriman / Packing Slip')

@section('content')
    <div style="border: 1px solid #d9d2c5; padding: 14px; border-radius: 8px; margin-bottom: 14px;">
        <p style="font-size: 11px; color: #666; margin: 0;">PENGIRIM (UMKM)</p>
        <p style="font-size: 14px; font-weight: bold; margin: 4px 0;">{{ $business->name }}</p>
        <p style="font-size: 11px; margin: 0;">{{ $business->address }}, {{ $business->city }} · {{ $business->phone }}</p>
    </div>

    <div style="border: 1px solid #183b36; padding: 14px; border-radius: 8px; margin-bottom: 14px;">
        <p style="font-size: 11px; color: #666; margin: 0;">PENERIMA ({{ $order->deliveryLabel() }})</p>
        <p style="font-size: 14px; font-weight: bold; margin: 4px 0;">{{ $order->customer->name }} · {{ $order->customer->phone ?: $order->customer->email }}</p>
        <p style="font-size: 12px; margin: 0;">{{ $order->shipping_address ?: 'Ambil di toko UMKM' }}</p>
    </div>

    <p style="font-size: 12px; margin-bottom: 8px;"><strong>Kode Pesanan:</strong> {{ $order->code }} · <strong>Metode Bayar:</strong> {{ $order->paymentLabel() }}</p>

    <table style="width: 100%; border-collapse: collapse; font-size: 12px;">
        <thead>
            <tr style="border-bottom: 1px solid #ccc; text-align: left;">
                <th style="padding: 6px 0;">Item</th>
                <th style="padding: 6px 0; text-align: right;">Jumlah</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($businessItems as $item)
                <tr style="border-bottom: 1px solid #eee;">
                    <td style="padding: 6px 0;">
                        {{ $item->name }}
                        @if ($item->variant_name)
                            ({{ $item->variant_name }})
                        @endif
                    </td>
                    <td style="padding: 6px 0; text-align: right;">{{ $item->quantity }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection
