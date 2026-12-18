@extends('layouts.dashboard')

@section('title', 'Riwayat Stok — '.$product->name)
@section('heading', 'Riwayat stok produk')
@section('subheading', $product->name.' · stok saat ini: '.$product->stock)

@section('actions')
    <a href="{{ route('umkm.products.index') }}" class="btn-outline"><x-icon name="arrow-left" class="h-4 w-4" /> Kembali</a>
@endsection

@section('content')
    @if ($movements->isEmpty())
        <x-empty-state icon="history" title="Belum ada riwayat stok" description="Pergerakan stok dari penyesuaian manual, checkout, dan pembatalan akan tercatat di sini." />
    @else
        <div class="dash-panel overflow-hidden">
            <div class="dash-header-bar">
                <div>
                    <h2 class="font-serif text-xl text-forest">Mutasi Stok Produk</h2>
                    <p class="text-xs text-muted">Catatan otomatis setiap stok masuk, keluar, checkout, dan pembatalan.</p>
                </div>
                <span class="badge-forest">Stok Saat Ini: {{ $product->stock }}</span>
            </div>
            <div class="overflow-x-auto">
                <table class="table-base min-w-[640px]">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Jenis</th>
                            <th>Jumlah</th>
                            <th>Pesanan</th>
                            <th>Catatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($movements as $movement)
                            <tr>
                                <td class="text-xs text-muted">{{ $movement->created_at->translatedFormat('d M Y, H:i') }}</td>
                                <td>
                                    <x-badge :tone="$movement->type === 'in' ? 'forest' : 'amber'">
                                        {{ $movement->type === 'in' ? 'Masuk (+)' : 'Keluar (−)' }}
                                    </x-badge>
                                </td>
                                <td class="font-semibold text-charcoal">{{ $movement->quantity }}</td>
                                <td class="text-xs">
                                    @if ($movement->order)
                                        <a href="{{ route('umkm.orders.show', $movement->order) }}" class="link">{{ $movement->order->code }}</a>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td class="text-sm text-charcoal/80">{{ $movement->note ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-6">{{ $movements->links() }}</div>
    @endif
@endsection
