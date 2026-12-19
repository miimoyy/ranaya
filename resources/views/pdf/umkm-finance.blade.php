@extends('pdf.layout')

@section('title', 'Laporan Keuangan '.$business->name)
@section('document-title', 'Laporan Keuangan UMKM')

@section('content')
    <table class="meta">
        <tr>
            <td style="width: 55%;">
                <p class="label">Usaha</p>
                <p class="value">{{ $business->name }}</p>
                <p class="small muted" style="margin-top: 3px;">{{ $business->city }}@if ($business->phone) · {{ $business->phone }}@endif</p>
            </td>
            <td style="width: 45%;">
                <p class="label">Jenis catatan</p>
                <p class="value">{{ $type === 'income' ? 'Pemasukan' : ($type === 'expense' ? 'Pengeluaran' : 'Semua jenis') }}</p>
                <p class="small muted" style="margin-top: 3px;">Omzet dihitung dari bagian pesanan lunas &amp; tidak dibatalkan; pembayaran simulasi tidak masuk pendapatan nyata</p>
            </td>
        </tr>
    </table>

    <table class="summary" style="margin-top: 16px;">
        <tr>
            <td>
                <p class="label">Omzet bulan ini</p>
                <p class="value">{{ rupiah($summary['revenue']) }}</p>
            </td>
            <td>
                <p class="label">Pemasukan lain</p>
                <p class="value">{{ rupiah($summary['other_income']) }}</p>
            </td>
            <td>
                <p class="label">Pengeluaran</p>
                <p class="value">{{ rupiah($summary['expense']) }}</p>
            </td>
            <td>
                <p class="label">Laba</p>
                <p class="value">{{ rupiah($summary['profit']) }}</p>
            </td>
        </tr>
    </table>

    <h2 style="margin-top: 18px;">Riwayat transaksi manual</h2>
    <table class="data">
        <thead>
            <tr>
                <th style="width: 16%;">Tanggal</th>
                <th style="width: 48%;">Keterangan</th>
                <th style="width: 18%;">Jenis</th>
                <th class="right" style="width: 18%;">Jumlah</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($transactions as $transaction)
                <tr>
                    <td class="small">{{ $transaction->date->translatedFormat('d M Y') }}</td>
                    <td>{{ $transaction->description }}</td>
                    <td class="small">{{ $transaction->type === 'income' ? 'Pemasukan' : 'Pengeluaran' }}</td>
                    <td class="right" style="font-weight: bold;">{{ $transaction->type === 'income' ? '+' : '−' }} {{ rupiah($transaction->amount) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="muted" style="text-align: center; padding: 18px;">Tidak ada catatan transaksi manual pada filter ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <p class="small muted" style="margin-top: 14px;">Laporan ini menggabungkan omzet bagian pesanan lunas &amp; tidak dibatalkan dengan catatan pemasukan dan pengeluaran manual yang Anda buat di RANAYA; pembayaran simulasi tidak masuk pendapatan nyata.</p>
@endsection
