@extends('pdf.layout')

@section('title', 'Rekap Transaksi Platform')
@section('document-title', 'Rekap Transaksi Platform')

@section('content')
    <table class="meta">
        <tr>
            <td style="width: 50%;">
                <p class="label">Periode</p>
                <p class="value">{{ $filters['dari'] ?? null ? \Illuminate\Support\Carbon::parse($filters['dari'])->translatedFormat('d M Y') : 'Awal' }} — {{ $filters['sampai'] ?? null ? \Illuminate\Support\Carbon::parse($filters['sampai'])->translatedFormat('d M Y') : 'Sekarang' }}</p>
            </td>
            <td style="width: 50%;">
                <p class="label">Filter aktif</p>
                <p class="small" style="margin-top: 3px;">
                    Status: {{ $filters['status'] ?? 'semua' }} ·
                    Bayar: {{ $filters['payment_status'] ?? 'semua' }} ·
                    Metode: {{ $filters['payment_method'] ?? 'semua' }} ·
                    UMKM: {{ $filters['business_id'] ?? 'semua' }}
                </p>
            </td>
        </tr>
    </table>

    <table class="summary" style="margin-top: 16px;">
        <tr>
            <td>
                <p class="label">Total transaksi</p>
                <p class="value">{{ $summary['total'] }}</p>
            </td>
            <td>
                <p class="label">Omzet selesai</p>
                <p class="value">{{ rupiah($summary['completed_revenue']) }}</p>
            </td>
            <td>
                <p class="label">Menunggu</p>
                <p class="value">{{ $summary['counts']['pending'] }}</p>
            </td>
            <td>
                <p class="label">Dibatalkan</p>
                <p class="value">{{ $summary['counts']['cancelled'] }}</p>
            </td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th style="width: 16%;">Kode</th>
                <th style="width: 13%;">Tanggal</th>
                <th style="width: 15%;">Customer</th>
                <th style="width: 20%;">UMKM</th>
                <th class="right" style="width: 12%;">Total</th>
                <th style="width: 12%;">Bayar</th>
                <th style="width: 12%;">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($orders as $order)
                <tr>
                    <td style="font-weight: bold;">{{ $order->code }}</td>
                    <td class="small">{{ $order->created_at->translatedFormat('d M Y') }}</td>
                    <td>{{ $order->customer->name }}</td>
                    <td class="small">{{ $order->orderBusinesses->map(fn ($part) => $part->business->name)->unique()->join(', ') }}</td>
                    <td class="right" style="font-weight: bold;">{{ rupiah($order->displayTotal()) }}</td>
                    <td class="small">{{ $order->paymentStatusLabel() }}<br><span class="muted">{{ $order->paymentLabel() }}</span></td>
                    <td class="small">{{ $order->statusLabel() }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="muted" style="text-align: center; padding: 18px;">Tidak ada transaksi pada filter ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
@endsection
