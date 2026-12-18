@extends('layouts.dashboard')

@section('title', 'Admin RANAYA')
@section('heading', 'Ringkasan platform')
@section('subheading', 'Verifikasi, moderasi, dan monitoring RANAYA.')

@section('content')
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <x-stat-card label="UMKM menunggu verifikasi" :value="$stats['pendingBusinesses']" icon="clock" tone="amber" hint="Perlu tindakan admin" />
        <x-stat-card label="UMKM terverifikasi" :value="$stats['approvedBusinesses']" icon="store" tone="forest" />
        <x-stat-card label="Produk aktif" :value="$stats['activeProducts']" icon="package" tone="sage" />
        <x-stat-card label="Permintaan terbuka" :value="$stats['openDemands']" icon="clipboard-list" />
        <x-stat-card label="Laporan baru" :value="$stats['newReports']" icon="flag" tone="amber" hint="Perlu ditinjau admin" />
        <x-stat-card label="Sengketa &amp; pencairan" :value="$stats['openDisputes'] + $stats['pendingPayouts']" icon="shield-alert" tone="amber" :hint="$stats['openDisputes'].' sengketa · '.$stats['pendingPayouts'].' pencairan'" />
        <x-stat-card label="Total pesanan" :value="$stats['orders']" icon="receipt" />
        <x-stat-card label="Omzet pesanan lunas" :value="rupiah($stats['revenue'])" icon="banknote" tone="forest" hint="Item bagian selesai & lunas" />
    </div>

    @if ($supplyGaps->isNotEmpty())
        <section class="card mt-6 p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="font-serif text-xl text-forest">Celah pasokan kategori (Supply Gap)</h2>
                    <p class="mt-0.5 text-xs text-muted">Kategori dengan permintaan terbuka tinggi dibanding jumlah produk aktif di katalog.</p>
                </div>
                <a href="{{ route('admin.categories.index') }}" class="link text-xs">Kelola kategori</a>
            </div>
            <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($supplyGaps as $gap)
                    <div class="rounded-xl border border-line bg-ivory p-3.5">
                        <p class="text-sm font-semibold text-forest">{{ $gap['category'] }}</p>
                        <p class="mt-1 text-xs text-charcoal">{{ $gap['open_demands'] }} permintaan terbuka</p>
                        <p class="text-xs text-muted">{{ $gap['active_products'] }} produk aktif</p>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <div class="mt-6 grid gap-6 xl:grid-cols-2">
        <section class="card overflow-hidden">
            <div class="flex items-center justify-between border-b border-line px-5 py-4">
                <h2 class="font-serif text-xl text-forest">Menunggu verifikasi</h2>
                <a href="{{ route('admin.businesses.index', ['status' => 'pending']) }}" class="link text-xs">Lihat semua</a>
            </div>

            @if ($pendingBusinesses->isEmpty())
                <p class="p-5 text-sm text-muted">Tidak ada UMKM yang menunggu verifikasi.</p>
            @else
                <ul class="divide-y divide-line/70">
                    @foreach ($pendingBusinesses as $business)
                        <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                            <div class="min-w-0">
                                <p class="truncate font-medium text-charcoal">{{ $business->name }}</p>
                                <p class="mt-0.5 text-xs text-muted">{{ $business->category?->name }} · {{ $business->city }} · {{ $business->user->email }}</p>
                            </div>
                            <form method="POST" action="{{ route('admin.businesses.approve', $business) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn-primary px-3.5 py-2 text-xs">Setujui</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="card overflow-hidden">
            <div class="flex items-center justify-between border-b border-line px-5 py-4">
                <h2 class="font-serif text-xl text-forest">Pesanan terbaru</h2>
                <a href="{{ route('admin.orders.index') }}" class="link text-xs">Lihat semua</a>
            </div>

            @if ($recentOrders->isEmpty())
                <p class="p-5 text-sm text-muted">Belum ada pesanan.</p>
            @else
                <ul class="divide-y divide-line/70">
                    @foreach ($recentOrders as $order)
                        <li class="flex items-center justify-between gap-3 px-5 py-4">
                            <div class="min-w-0">
                                <a href="{{ route('admin.orders.show', $order) }}" class="font-medium text-charcoal hover:text-forest">{{ $order->code }}</a>
                                <p class="mt-0.5 text-xs text-muted">{{ $order->customer->name }} · {{ $order->created_at->translatedFormat('d M, H:i') }}</p>
                            </div>
                            <div class="text-right">
                                <p class="text-sm font-semibold text-forest">{{ rupiah($order->total) }}</p>
                                <x-badge :tone="$order->statusColor()" class="mt-1">{{ $order->statusLabel() }}</x-badge>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <section class="card mt-6 overflow-hidden">
        <div class="flex items-center justify-between border-b border-line px-5 py-4">
            <h2 class="font-serif text-xl text-forest">Permintaan terbaru</h2>
            <a href="{{ route('admin.demands.index') }}" class="link text-xs">Lihat semua</a>
        </div>

        @if ($latestDemands->isEmpty())
            <p class="p-5 text-sm text-muted">Belum ada permintaan customer.</p>
        @else
            <div class="overflow-x-auto">
                <table class="table-base min-w-[680px]">
                    <thead>
                        <tr><th>Permintaan</th><th>Customer</th><th>Kategori</th><th>Budget</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($latestDemands as $demand)
                            <tr>
                                <td class="font-medium text-charcoal">{{ $demand->title }}</td>
                                <td class="text-charcoal/75">{{ $demand->customer->name }}</td>
                                <td class="text-charcoal/75">{{ $demand->category->name }}</td>
                                <td class="text-charcoal/75">{{ rupiah($demand->max_budget) }}</td>
                                <td><x-badge :tone="match ($demand->status) { 'completed', 'selected' => 'forest', 'cancelled' => 'red', default => 'amber' }">{{ $demand->statusLabel() }}</x-badge></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
