@extends('layouts.dashboard')

@section('title', 'Ringkasan Usaha')
@section('heading', 'Ringkasan usaha')
@section('subheading', $business->name.' · ringkasan omzet, stok, dan peluang usaha')

@section('actions')
    @if ($business->isApproved())
        <a href="{{ route('umkm.products.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Tambah produk</a>
    @else
        <a href="{{ route('umkm.settings.edit') }}" class="btn-outline">Lengkapi profil</a>
    @endif
@endsection

@section('content')
    @php
        $chart = [
            'type' => 'line',
            'data' => [
                'labels' => $data['revenueSeries']['labels'],
                'datasets' => [[
                    'label' => 'Omzet',
                    'data' => $data['revenueSeries']['values'],
                    'borderColor' => '#183B36',
                    'backgroundColor' => 'rgba(24, 59, 54, 0.08)',
                    'fill' => true,
                    'tension' => 0.35,
                    'pointRadius' => 2,
                    'pointBackgroundColor' => '#C58B55',
                    'borderWidth' => 2,
                ]],
            ],
            'options' => [
                'plugins' => ['legend' => ['display' => false]],
                'scales' => [
                    'y' => ['beginAtZero' => true, 'grid' => ['color' => 'rgba(230, 224, 214, 0.7)'], 'ticks' => ['maxTicksLimit' => 5]],
                    'x' => ['grid' => ['display' => false]],
                ],
            ],
        ];
    @endphp

    @php
        $urgentActions = collect([
            ['count' => $tasks['openDisputes'], 'label' => 'Komplain terbuka', 'hint' => 'Perlu tanggapan Anda', 'route' => route('umkm.orders.index'), 'tone' => 'red', 'icon' => 'shield-alert'],
            ['count' => $tasks['pendingOrders'], 'label' => 'Pesanan baru menunggu', 'hint' => 'Cek bayar & proses', 'route' => route('umkm.orders.index', ['status' => 'pending']), 'tone' => 'amber', 'icon' => 'receipt'],
            ['count' => $tasks['readyToShip'], 'label' => 'Siap diantar / input resi', 'hint' => 'Buka daftar antar', 'route' => route('umkm.orders.deliveries'), 'tone' => 'forest', 'icon' => 'truck'],
            ['count' => $tasks['openDemands'], 'label' => 'Permintaan cocok baru', 'hint' => 'Kirim penawaran', 'route' => route('umkm.demands.index'), 'tone' => 'amber', 'icon' => 'clipboard-list'],
            ['count' => $tasks['unreadChats'], 'label' => 'Chat belum dibaca', 'hint' => 'Balas calon pembeli', 'route' => route('chat.index'), 'tone' => 'forest', 'icon' => 'message-square'],
            ['count' => $tasks['unrepliedReviews'], 'label' => 'Ulasan belum dibalas', 'hint' => 'Bangun kepercayaan toko', 'route' => route('umkm.reviews.index'), 'tone' => 'sage', 'icon' => 'star'],
        ])->filter(fn ($item) => $item['count'] > 0);
    @endphp

    <section class="dash-hero reveal mb-6">
        <div class="pointer-events-none absolute -right-12 -top-12 h-56 w-56 rounded-full bg-amber/20 blur-2xl"></div>
        <div class="pointer-events-none absolute -bottom-12 left-1/3 h-40 w-40 rounded-full bg-sage/10 blur-2xl"></div>
        <div class="relative flex flex-col justify-between gap-6 lg:flex-row lg:items-center">
            <div class="max-w-2xl">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="rounded-full bg-amber px-3 py-0.5 text-[10px] font-bold uppercase tracking-wider text-forest-800">{{ $business->category?->name ?? 'UMKM Bogor' }}</span>
                    <span class="rounded-full bg-white/10 px-3 py-0.5 text-[11px] font-semibold text-ivory/90 ring-1 ring-white/15">{{ $business->is_on_holiday ? 'Mode Libur Aktif' : ($business->isApproved() ? 'Toko Aktif Berjualan' : $business->statusLabel()) }}</span>
                </div>
                <h2 class="mt-3 font-serif text-2xl leading-tight text-white sm:text-3xl">{{ $business->name }}</h2>
                <p class="mt-1.5 text-xs leading-relaxed text-ivory/80 sm:text-sm">Pantau antrean operasional harian, omzet langsung tanpa penahanan saldo, stok menipis, serta peluang kolaborasi dan permintaan pelanggan.</p>
            </div>
            <div class="flex flex-wrap items-center gap-3 rounded-2xl border border-white/15 bg-white/10 p-4 backdrop-blur-sm">
                <div>
                    <p class="text-[10px] font-semibold uppercase tracking-wider text-amber-200">Hak Bersih Bulan Ini</p>
                    <p class="mt-0.5 font-serif text-2xl text-white tabular-nums">{{ rupiah($tasks['monthNetRevenue']) }}</p>
                    <p class="text-[11px] text-ivory/75">
                        {{ (float) $tasks['platformFeePercent'] > 0 ? 'Estimasi biaya platform '.number_format($tasks['platformFeePercent'], 1, ',', '.').'%' : 'Biaya platform 0% (belum ditagih)' }}
                    </p>
                </div>
                <a href="{{ route('umkm.transactions.index') }}" class="rounded-xl bg-amber px-3.5 py-2 text-xs font-bold text-forest-800 transition hover:bg-amber-300">
                    Rincian &amp; PDF →
                </a>
            </div>
        </div>
    </section>

    <section class="dash-panel reveal mb-6 overflow-hidden">
        <div class="dash-header-bar">
            <div>
                <h2 class="font-serif text-xl text-forest">Prioritas kerja hari ini</h2>
                <p class="text-xs text-muted">Antrean operasional yang perlu segera ditindaklanjuti agar performa toko optimal.</p>
            </div>
            <span class="badge-forest">{{ $urgentActions->sum('count') }} tugas aktif</span>
        </div>

        <div class="p-5">
            @if ($urgentActions->isEmpty())
                <div class="flex items-center gap-3 rounded-xl border border-forest/15 bg-sage/50 px-4 py-3.5 text-xs font-medium text-forest">
                    <x-icon name="check-circle-2" class="h-4 w-4 shrink-0" />
                    Semua pesanan, chat, ulasan, dan komplain sudah tertangani. Anda bisa meninjau Analitik Usaha di bawah.
                </div>
            @else
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($urgentActions as $action)
                        <a href="{{ $action['route'] }}" class="group flex items-center justify-between gap-3 rounded-2xl border border-line bg-ivory/40 p-4 transition-all duration-150 hover:-translate-y-0.5 hover:border-forest/35 hover:bg-white hover:shadow-sm">
                            <div class="flex items-center gap-3 min-w-0">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl {{ $action['tone'] === 'red' ? 'bg-red-50 text-red-600 ring-1 ring-red-200' : ($action['tone'] === 'amber' ? 'bg-amber/15 text-amber-700 ring-1 ring-amber/25' : 'bg-sage text-forest ring-1 ring-forest/10') }}">
                                    <x-icon :name="$action['icon']" class="h-[18px] w-[18px]" />
                                </span>
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-charcoal group-hover:text-forest">{{ $action['label'] }}</p>
                                    <p class="truncate text-xs text-muted">{{ $action['hint'] }}</p>
                                </div>
                            </div>
                            <span class="rounded-full bg-forest px-2.5 py-0.5 text-xs font-bold text-ivory tabular-nums">{{ $action['count'] }}</span>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    <div class="reveal mb-6 flex flex-col gap-4 rounded-2xl border border-forest/15 bg-gradient-to-r from-sage/50 via-white to-ivory p-5 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-start gap-3">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-forest text-amber-300 shadow-xs">
                <x-icon name="sparkles" class="h-5 w-5" />
            </span>
            <div>
                <p class="flex flex-wrap items-center gap-2 font-semibold text-forest">Analitik Usaha <x-badge tone="sage">Otomatis</x-badge></p>
                <p class="mt-1 text-xs leading-relaxed text-muted sm:text-sm">Ringkasan stok menipis, performa produk, prakiraan kebutuhan stok, dan saran bundling dihitung langsung dari pesanan lunas dan selesai.</p>
            </div>
        </div>
        <span class="shrink-0 rounded-full border border-line bg-white px-3 py-1 text-[11px] font-medium text-muted">Diperbarui real-time setiap dibuka</span>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Omzet hari ini" :value="rupiah($data['revenue']['today'])" icon="banknote" tone="forest" />
        <x-stat-card label="Omzet minggu ini" :value="rupiah($data['revenue']['week'])" icon="chart-line" tone="sage" />
        <x-stat-card label="Omzet bulan ini" :value="rupiah($data['revenue']['month'])" icon="trending-up" tone="amber" />
        <x-stat-card label="Pesanan aktif" :value="$data['pendingOrders']" icon="package" hint="Menunggu atau diproses" />
    </div>
    {{-- FR-41: jelaskan pengecualian simulasi agar omzet Rp0 di samping pesanan simulasi lunas tidak terlihat salah. --}}
    <p class="mt-3 text-xs text-muted">Omzet dihitung dari bagian pesanan lunas &amp; tidak dibatalkan; pembayaran simulasi tidak masuk pendapatan nyata.</p>

    <div class="mt-6 grid gap-6 xl:grid-cols-[1.5fr_1fr]">
        <section class="dash-panel overflow-hidden">
            <div class="dash-header-bar">
                <div>
                    <h2 class="font-serif text-xl text-forest">Tren omzet</h2>
                    <p class="mt-0.5 text-xs text-muted">14 hari terakhir dari pesanan yang selesai.</p>
                </div>
                <a href="{{ route('umkm.finance.index') }}" class="link text-xs">Catatan keuangan</a>
            </div>
            <div class="p-5">
                <div class="h-64">
                    <canvas data-chart="{{ json_encode($chart) }}" aria-label="Grafik omzet 14 hari terakhir" role="img"></canvas>
                </div>
            </div>
        </section>

        <section class="dash-panel overflow-hidden">
            <div class="dash-header-bar">
                <h2 class="font-serif text-xl text-forest">Peringatan dini</h2>
                <x-badge tone="amber">{{ count($data['warnings']) }}</x-badge>
            </div>
            <div class="p-5">

            @if (empty($data['warnings']))
                <div class="mt-4 flex items-start gap-3 rounded-xl bg-sage/60 p-4 text-sm text-forest">
                    <x-icon name="check-circle-2" class="mt-0.5 h-4 w-4 shrink-0" />
                    <p>Tidak ada peringatan. Stok dan penjualan dalam kondisi aman.</p>
                </div>
            @else
                <ul class="mt-4 space-y-3">
                    @foreach ($data['warnings'] as $warning)
                        <li class="flex items-start gap-3 rounded-xl border border-line p-3.5">
                            <span class="{{ $warning['level'] === 'danger' ? 'bg-red-50 text-red-600' : 'bg-amber/15 text-amber-600' }} flex h-8 w-8 shrink-0 items-center justify-center rounded-lg">
                                <x-icon :name="$warning['level'] === 'danger' ? 'alert-triangle' : 'clock'" class="h-4 w-4" />
                            </span>
                            <div>
                                <p class="text-sm font-semibold text-charcoal">{{ $warning['title'] }}</p>
                                <p class="mt-0.5 text-xs leading-relaxed text-muted">{{ $warning['message'] }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
            </div>
        </section>
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-2">
        <section class="dash-panel overflow-hidden">
            <div class="dash-header-bar">
                <h2 class="font-serif text-xl text-forest">Prediksi stok</h2>
                <span class="text-xs text-muted">Rata-rata 7 hari</span>
            </div>
            <div class="p-5">

            @if (empty($data['stockPredictions']))
                <p class="mt-4 text-sm text-muted">Belum ada produk aktif untuk diprediksi.</p>
            @else
                <div class="mt-3 overflow-x-auto">
                    <table class="table-base">
                        <thead>
                            <tr><th>Produk</th><th>Terjual/hari</th><th>Habis dalam</th><th>Saran restock</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($data['stockPredictions'] as $row)
                                <tr>
                                    <td>
                                        <p class="font-medium text-charcoal">{{ $row['product']->name }}</p>
                                        <p class="text-xs text-muted">Stok {{ $row['product']->totalStock() }}</p>
                                    </td>
                                    <td>{{ $row['avg_daily'] }}</td>
                                    <td>
                                        @if ($row['days_left'] === null)
                                            <span class="text-xs text-muted">Belum ada penjualan</span>
                                        @elseif ($row['days_left'] <= 3)
                                            <x-badge tone="red">{{ $row['days_left'] }} hari</x-badge>
                                        @elseif ($row['days_left'] < 7)
                                            <x-badge tone="amber">{{ $row['days_left'] }} hari</x-badge>
                                        @else
                                            <span class="text-charcoal">{{ $row['days_left'] }} hari</span>
                                        @endif
                                    </td>
                                    <td class="font-medium text-charcoal">{{ $row['restock'] > 0 ? $row['restock'].' unit' : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            </div>
        </section>

        <section class="dash-panel overflow-hidden">
            <div class="dash-header-bar">
                <h2 class="font-serif text-xl text-forest">Produk laku vs mati</h2>
                <span class="text-xs text-muted">30 hari terakhir</span>
            </div>
            <div class="p-5">

            @if (empty($data['productPerformance']))
                <p class="mt-4 text-sm text-muted">Belum ada produk untuk dianalisis.</p>
            @else
                <ul class="mt-3 space-y-3">
                    @foreach (array_slice($data['productPerformance'], 0, 6) as $row)
                        <li class="flex items-start justify-between gap-3 border-b border-line/70 pb-3 last:border-0 last:pb-0">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-charcoal">{{ $row['product']->name }}</p>
                                <p class="mt-0.5 text-xs leading-relaxed text-muted">{{ $row['sold_30'] }} terjual · {{ $row['recommendation'] }}</p>
                            </div>
                            <x-badge :tone="match ($row['status']) { 'laris' => 'forest', 'mati' => 'red', default => 'neutral' }">{{ ucfirst($row['status']) }}</x-badge>
                        </li>
                    @endforeach
                </ul>
            @endif
            </div>
        </section>
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <section class="dash-panel p-5">
            <h2 class="font-serif text-xl text-forest">Produk terlaris</h2>
            @if ($data['topProducts']->isEmpty())
                <p class="mt-4 text-sm text-muted">Belum ada penjualan selesai.</p>
            @else
                <ul class="mt-3 space-y-3">
                    @foreach ($data['topProducts'] as $index => $row)
                        <li class="flex items-center gap-3">
                            <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-sage text-xs font-bold text-forest">{{ $index + 1 }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium text-charcoal">{{ $row['name'] }}</p>
                                <p class="text-xs text-muted">{{ $row['quantity'] }} terjual</p>
                            </div>
                            <p class="text-xs font-semibold text-forest">{{ rupiah($row['revenue']) }}</p>
                        </li>
                    @endforeach
                </ul>
                <a href="{{ route('umkm.products.index') }}" class="link mt-4 inline-flex text-xs">Kelola produk</a>
            @endif
        </section>

        <section class="dash-panel p-5">
            <h2 class="font-serif text-xl text-forest">Prakiraan penjualan</h2>
            <p class="mt-1 text-xs text-muted">Perkiraan permintaan berdasarkan riwayat pesanan selesai dan lunas.</p>
            @if (empty($data['salesForecast']))
                <p class="mt-4 text-sm text-muted">Belum ada data: butuh minimal 1 pesanan selesai dan lunas dalam 30 hari terakhir.</p>
            @else
                <ul class="mt-3 space-y-3">
                    @foreach ($data['salesForecast'] as $row)
                        <li class="flex items-center justify-between gap-3 border-b border-line/70 pb-2.5 last:border-0">
                            <p class="min-w-0 truncate text-sm text-charcoal">{{ $row['product']->name }}</p>
                            <p class="shrink-0 text-xs text-muted"><span class="font-semibold text-forest">{{ $row['next_7'] }}</span> / 7 hari · <span class="font-semibold text-forest">{{ $row['next_30'] }}</span> / 30 hari</p>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="dash-panel p-5">
            <h2 class="font-serif text-xl text-forest">Saran bundling</h2>
            <p class="mt-1 text-xs text-muted">Produk yang sering dibeli bersamaan.</p>
            @if (empty($data['bundles']))
                <p class="mt-4 text-sm text-muted">Belum ada pola pembelian: butuh minimal dua pesanan lunas yang berisi dua produk berbeda.</p>
            @else
                <ul class="mt-3 space-y-3">
                    @foreach ($data['bundles'] as $bundle)
                        <li class="rounded-xl border border-line p-3">
                            <p class="text-sm font-medium text-charcoal">{{ implode(' + ', $bundle['items']) }}</p>
                            <p class="mt-0.5 text-xs text-muted">Dibeli bersamaan dalam {{ $bundle['orders'] }} pesanan.</p>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <div class="mt-6 grid gap-4 sm:grid-cols-3">
        <a href="{{ route('umkm.demands.index') }}" class="dash-panel-hover flex items-center justify-between gap-3 p-5">
            <div>
                <p class="text-sm font-semibold text-forest">Permintaan masuk</p>
                <p class="mt-1 text-xs text-muted">{{ $data['openDemands'] }} permintaan cocok</p>
            </div>
            <x-icon name="clipboard-list" class="h-5 w-5 text-forest" />
        </a>
        <a href="{{ route('umkm.orders.index') }}" class="dash-panel-hover flex items-center justify-between gap-3 p-5">
            <div>
                <p class="text-sm font-semibold text-forest">Pesanan</p>
                <p class="mt-1 text-xs text-muted">{{ $data['pendingOrders'] }} perlu ditindaklanjuti</p>
            </div>
            <x-icon name="receipt" class="h-5 w-5 text-forest" />
        </a>
        <a href="{{ route('umkm.finance.index') }}" class="dash-panel-hover flex items-center justify-between gap-3 p-5">
            <div>
                <p class="text-sm font-semibold text-forest">Keuangan</p>
                <p class="mt-1 text-xs text-muted">Catat pemasukan &amp; pengeluaran</p>
            </div>
            <x-icon name="wallet" class="h-5 w-5 text-forest" />
        </a>
    </div>

    <div class="mt-6">
        <x-qr-card :business="$business" compact />
    </div>
@endsection
