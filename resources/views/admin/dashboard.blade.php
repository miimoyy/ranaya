@extends('layouts.dashboard')

@section('title', 'Control Tower Admin — RANAYA')
@section('heading', 'Control Tower E-Commerce')
@section('subheading', 'Antrean prioritas, transparansi komisi, celah pasokan, dan moderasi ekosistem RANAYA.')

@section('actions')
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('admin.transactions.index') }}" class="btn-outline text-xs"><x-icon name="banknote" class="h-4 w-4" /> Transaksi &amp; PDF</a>
        <a href="{{ route('admin.settings.edit') }}" class="btn-outline text-xs"><x-icon name="sliders-horizontal" class="h-4 w-4" /> Pengaturan</a>
    </div>
@endsection

@section('content')
    @php
        $triageQueues = [
            ['label' => 'UMKM menunggu verifikasi', 'count' => $stats['pendingBusinesses'], 'route' => route('admin.businesses.index', ['status' => 'pending']), 'icon' => 'store', 'tone' => 'amber', 'hint' => 'Review kelayakan toko'],
            ['label' => 'Refund tertunda', 'count' => $stats['pendingRefunds'], 'route' => route('admin.orders.index', ['refund' => 'pending']), 'icon' => 'rotate-ccw', 'tone' => 'red', 'hint' => 'Pantau transfer balik ke customer'],
            ['label' => 'Sengketa terbuka', 'count' => $stats['openDisputes'], 'route' => route('admin.disputes.index', ['status' => 'open']), 'icon' => 'shield-alert', 'tone' => 'red', 'hint' => 'Putuskan refund atau tolak'],
            ['label' => 'Laporan baru', 'count' => $stats['newReports'], 'route' => route('admin.reports.index', ['status' => 'new']), 'icon' => 'flag', 'tone' => 'amber', 'hint' => 'Tindak lanjuti aduan'],
        ];

        $gmvChart = [
            'type' => 'line',
            'data' => [
                'labels' => $gmvSeries['labels'],
                'datasets' => [
                    [
                        'label' => 'GMV Harian (Rp)',
                        'data' => $gmvSeries['revenue'],
                        'borderColor' => '#183B36',
                        'backgroundColor' => 'rgba(24, 59, 54, 0.08)',
                        'fill' => true,
                        'tension' => 0.35,
                        'pointRadius' => 2,
                        'borderWidth' => 2,
                    ],
                ],
            ],
            'options' => [
                'plugins' => ['legend' => ['display' => false]],
                'scales' => [
                    'y' => ['beginAtZero' => true, 'grid' => ['color' => 'rgba(230, 224, 214, 0.7)'], 'ticks' => ['maxTicksLimit' => 5]],
                    'x' => ['grid' => ['display' => false]],
                ],
            ],
        ];

        $mixChart = [
            'type' => 'doughnut',
            'data' => [
                'labels' => ['RANAYA Pay (Sandbox)', 'Transfer Manual', 'COD'],
                'datasets' => [[
                    'data' => [$paymentMix['sandbox'], $paymentMix['transfer'], $paymentMix['cod']],
                    'backgroundColor' => ['#183B36', '#C58B55', '#DDE7DF'],
                    'borderWidth' => 0,
                ]],
            ],
            'options' => [
                'plugins' => ['legend' => ['position' => 'bottom']],
                'cutout' => '64%',
            ],
        ];
    @endphp

    <section class="dash-hero reveal mb-6">
        <div class="pointer-events-none absolute -right-12 -top-12 h-56 w-56 rounded-full bg-amber/20 blur-2xl"></div>
        <div class="relative flex flex-col justify-between gap-6 lg:flex-row lg:items-center">
            <div class="max-w-2xl">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="rounded-full bg-amber px-3 py-0.5 text-[10px] font-bold uppercase tracking-wider text-forest-800">Control Tower</span>
                    <span class="rounded-full bg-white/10 px-3 py-0.5 text-[11px] font-semibold text-ivory/90 ring-1 ring-white/15">{{ $stats['approvedBusinesses'] }} UMKM · {{ $stats['activeProducts'] }} Produk Aktif</span>
                </div>
                <h2 class="mt-3 font-serif text-2xl leading-tight text-white sm:text-3xl">Pusat Kendali Ekosistem RANAYA</h2>
                <p class="mt-1.5 text-xs leading-relaxed text-ivory/80 sm:text-sm">Prioritaskan verifikasi UMKM, resolusi sengketa, pemantauan refund langsung, event tahunan, dan konten storefront dalam satu layar.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <a href="{{ route('admin.vouchers.index') }}" class="rounded-xl border border-white/20 bg-white/10 px-3.5 py-2 text-xs font-semibold text-white backdrop-blur transition hover:bg-white/20">
                    Event Tahunan
                </a>
                <a href="{{ route('admin.cms.edit') }}" class="rounded-xl bg-amber px-4 py-2 text-xs font-bold text-forest-800 transition hover:bg-amber-300">
                    Content Management System
                </a>
            </div>
        </div>
    </section>

    <section class="dash-panel mb-6 overflow-hidden">
        <div class="dash-header-bar">
            <div>
                <h2 class="font-serif text-xl text-forest">Antrean tindakan admin (Triage)</h2>
                <p class="text-xs text-muted">Klik kartu untuk langsung membuka antrean yang menunggu keputusan.</p>
            </div>
            <span class="badge-forest">{{ collect($triageQueues)->sum('count') }} item perlu ditinjau</span>
        </div>

        <div class="p-5">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($triageQueues as $queue)
                    <a href="{{ $queue['route'] }}" class="flex flex-col justify-between rounded-2xl border p-4 transition-all duration-150 hover:-translate-y-0.5 hover:border-forest/35 hover:shadow-sm {{ $queue['count'] > 0 ? ($queue['tone'] === 'red' ? 'border-red-200 bg-red-50/40' : 'border-amber/40 bg-amber/5') : 'border-line bg-ivory/40' }}">
                        <div class="flex items-center justify-between gap-2">
                            <span class="flex h-9 w-9 items-center justify-center rounded-xl {{ $queue['count'] > 0 ? ($queue['tone'] === 'red' ? 'bg-red-100 text-red-600' : 'bg-amber/20 text-amber-700') : 'bg-sage text-forest' }}">
                                <x-icon :name="$queue['icon']" class="h-4 w-4" />
                            </span>
                            <span class="font-serif text-2xl tabular-nums {{ $queue['count'] > 0 ? 'text-charcoal' : 'text-muted' }}">{{ $queue['count'] }}</span>
                        </div>
                        <div class="mt-3">
                            <p class="text-xs font-semibold text-charcoal">{{ $queue['label'] }}</p>
                            <p class="mt-0.5 text-[11px] text-muted">{{ $queue['hint'] }}</p>
                        </div>
                    </a>
                @endforeach
            </div>
        </div>
    </section>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Omzet pesanan lunas" :value="rupiah($stats['revenue'])" icon="banknote" tone="forest" hint="Item bagian lunas & tidak dibatalkan" />
        <x-stat-card label="Hak bersih UMKM" :value="rupiah($stats['netUmkmRevenue'])" icon="store" tone="sage" hint="Diterima langsung oleh UMKM" />
        <x-stat-card label="Estimasi biaya platform ({{ number_format($stats['platformFeePercent'], 1, ',', '.') }}%)" :value="rupiah($stats['platformFeeTotal'])" icon="percent" tone="amber" hint="Belum ditagih (default 0%)" />
        <x-stat-card label="Total pesanan" :value="$stats['orders']" icon="receipt" :hint="$stats['approvedBusinesses'].' UMKM · '.$stats['activeProducts'].' produk aktif'" />
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-[1.6fr_1fr]">
        <section class="dash-panel overflow-hidden">
            <div class="dash-header-bar">
                <div>
                    <h2 class="font-serif text-xl text-forest">Tren nilai transaksi lunas (GMV)</h2>
                    <p class="text-xs text-muted">14 hari terakhir (pesanan lunas &amp; tidak dibatalkan).</p>
                </div>
                <a href="{{ route('admin.transactions.index') }}" class="link text-xs">Rincian transaksi</a>
            </div>
            <div class="p-5">
                <div class="h-64">
                    <canvas data-chart="{{ json_encode($gmvChart) }}" aria-label="Grafik GMV 14 hari" role="img"></canvas>
                </div>
            </div>
        </section>

        <section class="dash-panel overflow-hidden">
            <div class="dash-header-bar">
                <div>
                    <h2 class="font-serif text-xl text-forest">Komposisi metode bayar</h2>
                    <p class="text-xs text-muted">Proporsi RANAYA Pay (Sandbox), Transfer, dan COD.</p>
                </div>
            </div>
            <div class="p-5">
                <div class="h-64">
                    <canvas data-chart="{{ json_encode($mixChart) }}" aria-label="Grafik metode pembayaran" role="img"></canvas>
                </div>
            </div>
        </section>
    </div>

    @if ($supplyGaps->isNotEmpty())
        <section class="dash-panel mt-6 overflow-hidden">
            <div class="dash-header-bar">
                <div>
                    <h2 class="font-serif text-xl text-forest">Celah pasokan kategori (Supply Gap)</h2>
                    <p class="mt-0.5 text-xs text-muted">Kategori dengan permintaan terbuka tinggi dibanding jumlah produk aktif di katalog.</p>
                </div>
                <a href="{{ route('admin.categories.index') }}" class="link text-xs">Kelola kategori</a>
            </div>
            <div class="p-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($supplyGaps as $gap)
                    <div class="flex flex-col justify-between rounded-2xl border border-line bg-ivory/70 p-4">
                        <div>
                            <p class="text-sm font-semibold text-forest">{{ $gap['category'] }}</p>
                            <p class="mt-1 text-xs font-medium text-charcoal">{{ $gap['open_demands'] }} permintaan terbuka</p>
                            <p class="text-xs text-muted">{{ $gap['active_products'] }} produk aktif</p>
                        </div>
                        <div class="mt-3 flex flex-wrap gap-2 border-t border-line pt-2.5 text-[11px] font-semibold">
                            <a href="{{ route('admin.demands.index') }}" class="text-forest hover:underline">Lihat permintaan →</a>
                            <a href="{{ route('admin.businesses.index') }}" class="text-muted hover:text-forest">Cek UMKM →</a>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <div class="mt-6 grid gap-6 xl:grid-cols-2">
        <section class="dash-panel overflow-hidden">
            <div class="dash-header-bar">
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
                                <a href="{{ route('admin.businesses.show', $business) }}" class="truncate font-medium text-charcoal hover:text-forest hover:underline">{{ $business->name }}</a>
                                <p class="mt-0.5 text-xs text-muted">{{ $business->category?->name }} · {{ $business->city }} · {{ $business->user->email }}</p>
                            </div>
                            <div class="flex items-center gap-2">
                                <a href="{{ route('admin.businesses.show', $business) }}" class="btn-outline px-3 py-2 text-xs">Tinjau</a>
                                <form method="POST" action="{{ route('admin.businesses.approve', $business) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn-primary px-3.5 py-2 text-xs">Setujui</button>
                                </form>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="dash-panel overflow-hidden">
            <div class="dash-header-bar">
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
                                <p class="text-sm font-semibold text-forest">{{ rupiah($order->displayTotal()) }}</p>
                                <x-badge :tone="$order->statusColor()" class="mt-1">{{ $order->statusLabel() }}</x-badge>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <section class="dash-panel mt-6 overflow-hidden">
        <div class="dash-header-bar">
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
                                <td class="font-medium text-charcoal">
                                    <a href="{{ route('admin.demands.show', $demand) }}" class="hover:text-forest hover:underline">{{ $demand->title }}</a>
                                </td>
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
