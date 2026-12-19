@extends('pdf.layout')

@section('title', 'Rekap Transaksi '.$business->name)
@section('document-title', 'Rekap Transaksi UMKM')

@section('content')
    <table class="meta">
        <tr>
            <td style="width: 55%;">
                <p class="label">Usaha</p>
                <p class="value">{{ $business->name }}</p>
                <p class="small muted" style="margin-top: 3px;">{{ $business->city }}@if ($business->phone) · {{ $business->phone }}@endif</p>
            </td>
            <td style="width: 45%;">
                <p class="label">Periode</p>
                <p class="value">{{ $from ? \Illuminate\Support\Carbon::parse($from)->translatedFormat('d M Y') : 'Awal' }} — {{ $to ? \Illuminate\Support\Carbon::parse($to)->translatedFormat('d M Y') : 'Sekarang' }}</p>
                <p class="small muted" style="margin-top: 3px;">Status: {{ $status ? ucfirst($status) : 'Semua status' }}</p>
            </td>
        </tr>
    </table>

    <table class="summary" style="margin-top: 16px;">
        <tr>
            <td>
                <p class="label">Transaksi</p>
                <p class="value">{{ $summary['count'] }}</p>
            </td>
            <td>
                <p class="label">Nilai transaksi</p>
                <p class="value">{{ rupiah($summary['gross']) }}</p>
            </td>
            <td>
                <p class="label">Hak bersih (lunas &amp; tidak dibatalkan)</p>
                <p class="value">{{ rupiah($summary['net'] ?? 0) }}</p>
            </td>
            <td>
                <p class="label">Bagian lunas &amp; tidak dibatalkan</p>
                <p class="value">{{ $summary['paid'] }}</p>
            </td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th style="width: 16%;">Kode</th>
                <th style="width: 14%;">Tanggal</th>
                <th style="width: 18%;">Customer</th>
                <th style="width: 20%;">Item Anda</th>
                <th class="right" style="width: 13%;">Nilai</th>
                <th class="right" style="width: 13%;">Hak bersih</th>
                <th style="width: 12%;">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($orders as $order)
                @php
                    $part = $order->orderBusinesses->firstWhere('business_id', $business->id);
                    $items = $order->items->where('business_id', $business->id);
                @endphp
                <tr>
                    <td style="font-weight: bold;">{{ $order->code }}</td>
                    <td class="small">{{ $order->created_at->translatedFormat('d M Y') }}</td>
                    <td>{{ $order->customer->name }}</td>
                    <td class="small">{{ $items->pluck('name')->join(', ') }}</td>
                    <td class="right" style="font-weight: bold;">{{ rupiah($part ? $order->payableSubtotalForPart($part) : $items->sum('subtotal')) }}</td>
                    <td class="right">{{ rupiah($part ? app(\App\Services\InsightService::class)->partNet($part) : 0) }}</td>
                    <td class="small">{{ $part?->statusLabel() ?? '—' }}<br><span class="muted">{{ $part?->paymentStatusLabel() ?? 'Belum dibayar' }}</span></td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="muted" style="text-align: center; padding: 18px;">Tidak ada transaksi pada filter ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <p class="small muted" style="margin-top: 14px;">Hak bersih dihitung dari bagian pesanan lunas &amp; tidak dibatalkan; pembayaran simulasi tidak masuk pendapatan nyata.</p>
@endsection
