@extends('layouts.dashboard')

@section('title', 'Daftar Antar Hari Ini')
@section('heading', 'Daftar antar aktif')
@section('subheading', $business->name.' · pesanan metode diantar yang siap dikemas atau dikirim')

@section('actions')
    <a href="{{ route('umkm.orders.index') }}" class="btn-outline"><x-icon name="receipt" class="h-4 w-4" /> Semua pesanan</a>
@endsection

@section('content')
    @if ($orders->isEmpty())
        <x-empty-state icon="truck" title="Tidak ada pengantaran aktif" description="Pesanan metode diantar yang berstatus Diproses atau Dikirim akan muncul di sini." />
    @else
        <div class="space-y-4">
            @foreach ($orders as $order)
                @php $part = $order->orderBusinesses->firstWhere('business_id', $business->id); @endphp
                <article class="dash-panel flex flex-col justify-between gap-4 p-5 sm:flex-row sm:items-center">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ route('umkm.orders.show', $order) }}" class="font-semibold text-forest hover:underline">{{ $order->code }}</a>
                            <x-badge :tone="$part?->status === 'shipped' ? 'sage' : 'amber'">{{ $part?->statusLabel() }}</x-badge>
                            <span class="text-xs text-muted">{{ $order->paymentLabel() }}</span>
                        </div>
                        <p class="mt-1 text-sm font-medium text-charcoal">{{ $order->customer->name }} · {{ $order->customer->phone ?: $order->customer->email }}</p>
                        <p class="mt-0.5 text-xs leading-relaxed text-muted">{{ $order->shipping_address }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($part?->status === 'processing')
                            <form method="POST" action="{{ route('umkm.orders.status', $order) }}" class="flex flex-wrap items-center gap-2">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="shipped">
                                <input type="text" name="courier_name" class="input w-36 py-1.5 text-xs" placeholder="Kurir (opsional)">
                                <input type="text" name="tracking_number" class="input w-36 py-1.5 text-xs" placeholder="Resi (opsional)">
                                <button type="submit" class="btn-primary px-3 py-2 text-xs">Tandai dikirim</button>
                            </form>
                        @elseif ($part?->status === 'shipped')
                            <form method="POST" action="{{ route('umkm.orders.tracking', $order) }}" class="flex flex-wrap items-center gap-2">
                                @csrf
                                @method('PATCH')
                                <select name="tracking_stage" class="input w-40 py-1.5 text-xs" required>
                                    <option value="in_transit" @selected(($part->tracking_stage ?? '') === 'in_transit')>Dalam perjalanan</option>
                                    <option value="near_destination" @selected(($part->tracking_stage ?? '') === 'near_destination')>Mendekati lokasi</option>
                                    <option value="arrived" @selected(($part->tracking_stage ?? '') === 'arrived')>Tiba di tujuan</option>
                                </select>
                                <input type="text" name="tracking_location" value="{{ $part->tracking_location }}" class="input w-44 py-1.5 text-xs" placeholder="Lokasi terkini kurir" required>
                                <button type="submit" class="btn-primary px-3 py-2 text-xs">Update posisi</button>
                            </form>
                        @endif
                        <a href="{{ route('umkm.orders.packing-slip', $order) }}" class="btn-outline px-3 py-2 text-xs"><x-icon name="download" class="h-3.5 w-3.5" /> Label kirim</a>
                        <a href="{{ route('umkm.orders.show', $order) }}" class="btn-outline px-3 py-2 text-xs">Detail</a>
                    </div>
                </article>
            @endforeach
        </div>
        <div class="mt-6">{{ $orders->links() }}</div>
    @endif
@endsection
