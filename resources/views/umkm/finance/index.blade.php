@extends('layouts.dashboard')

@section('title', 'Keuangan')
@section('heading', 'Keuangan')
@section('subheading', 'Omzet dari bagian pesanan lunas & tidak dibatalkan (pembayaran simulasi tidak masuk pendapatan nyata) dan catatan pemasukan/pengeluaran.')

@section('content')
    @php
        $chart = [
            'type' => 'bar',
            'data' => [
                'labels' => $summary['series']['labels'],
                'datasets' => [
                    ['label' => 'Omzet', 'data' => $summary['series']['revenue'], 'backgroundColor' => '#183B36', 'borderRadius' => 6, 'maxBarThickness' => 26],
                    ['label' => 'Pengeluaran', 'data' => $summary['series']['expense'], 'backgroundColor' => '#C58B55', 'borderRadius' => 6, 'maxBarThickness' => 26],
                ],
            ],
            'options' => [
                'plugins' => ['legend' => ['position' => 'bottom', 'labels' => ['boxWidth' => 10, 'boxHeight' => 10, 'usePointStyle' => true]]],
                'scales' => [
                    'y' => ['beginAtZero' => true, 'grid' => ['color' => 'rgba(230, 224, 214, 0.7)'], 'ticks' => ['maxTicksLimit' => 5]],
                    'x' => ['grid' => ['display' => false]],
                ],
            ],
        ];
    @endphp

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Omzet bulan ini" :value="rupiah($summary['revenue'])" icon="banknote" tone="forest" hint="Dari bagian pesanan lunas & tidak dibatalkan; pembayaran simulasi tidak masuk pendapatan nyata" />
        <x-stat-card label="Pemasukan lain" :value="rupiah($summary['other_income'])" icon="plus" tone="sage" hint="Catatan manual" />
        <x-stat-card label="Pengeluaran" :value="rupiah($summary['expense'])" icon="trending-down" tone="amber" />
        <x-stat-card label="Laba" :value="rupiah($summary['profit'])" icon="trending-up" :tone="$summary['profit'] >= 0 ? 'forest' : 'amber'" hint="Omzet + pemasukan − pengeluaran" />
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-[1.5fr_1fr]">
        <section class="dash-panel overflow-hidden">
            <div class="dash-header-bar">
                <div>
                    <h2 class="font-serif text-xl text-forest">6 bulan terakhir</h2>
                    <p class="text-xs text-muted">Omzet dari bagian pesanan lunas &amp; tidak dibatalkan dibanding pengeluaran manual; pembayaran simulasi tidak masuk pendapatan nyata.</p>
                </div>
                <span class="badge-forest">Grafik Arus Kas</span>
            </div>
            <div class="p-5">
                <div class="h-64">
                    <canvas data-chart="{{ json_encode($chart) }}" aria-label="Grafik omzet dan pengeluaran" role="img"></canvas>
                </div>
            </div>
        </section>

        <section class="dash-panel overflow-hidden">
            <div class="dash-header-bar">
                <div>
                    <h2 class="font-serif text-xl text-forest">Catat transaksi manual</h2>
                    <p class="text-xs text-muted">Pemasukan offline atau biaya operasional.</p>
                </div>
            </div>
            <form method="POST" action="{{ route('umkm.finance.store') }}" class="space-y-4 p-5">
                @csrf
                <div class="grid grid-cols-2 gap-2">
                    <label class="flex cursor-pointer items-center justify-center gap-2 rounded-xl border border-line px-3 py-2.5 text-sm font-medium has-[:checked]:border-forest has-[:checked]:bg-sage/50">
                        <input type="radio" name="type" value="income" class="h-4 w-4 text-forest focus:ring-forest/30" @checked(old('type', 'income') === 'income')>
                        Pemasukan
                    </label>
                    <label class="flex cursor-pointer items-center justify-center gap-2 rounded-xl border border-line px-3 py-2.5 text-sm font-medium has-[:checked]:border-forest has-[:checked]:bg-sage/50">
                        <input type="radio" name="type" value="expense" class="h-4 w-4 text-forest focus:ring-forest/30" @checked(old('type') === 'expense')>
                        Pengeluaran
                    </label>
                </div>
                @error('type')<p class="error-text">{{ $message }}</p>@enderror

                <div>
                    <label for="amount" class="label">Jumlah (Rp)</label>
                    <input id="amount" name="amount" type="number" min="1" step="1" inputmode="numeric" value="{{ old('amount') }}" class="input" placeholder="0" required>
                    @error('amount')<p class="error-text">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="description" class="label">Keterangan</label>
                    <input id="description" name="description" type="text" value="{{ old('description') }}" class="input" placeholder="Contoh: beli kemasan 100 pcs" required>
                    @error('description')<p class="error-text">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="date" class="label">Tanggal</label>
                    <input id="date" name="date" type="date" value="{{ old('date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" class="input" required>
                    @error('date')<p class="error-text">{{ $message }}</p>@enderror
                </div>

                <button type="submit" class="btn-primary w-full">Simpan transaksi</button>
                <p class="text-xs leading-relaxed text-muted">Omzet penjualan RANAYA sudah dihitung otomatis dari bagian pesanan lunas &amp; tidak dibatalkan; pembayaran simulasi tidak masuk pendapatan nyata. Catat di sini hanya pemasukan di luar RANAYA (penjualan offline/bazar) atau pengeluaran operasional.</p>
            </form>
        </section>
    </div>

    <section class="dash-panel mt-6 overflow-hidden">
        <div class="dash-header-bar">
            <div>
                <h2 class="font-serif text-xl text-forest">Riwayat transaksi manual</h2>
                <p class="text-xs text-muted">Filter jenis catatan atau ekspor ke laporan PDF.</p>
            </div>
            <div id="umkm-finance-pills" class="flex flex-wrap gap-2">
                <a href="{{ route('umkm.finance.pdf', array_filter(['jenis' => $type])) }}" class="btn-outline px-3 py-1.5 text-xs"><x-icon name="download" class="h-3.5 w-3.5" /> PDF</a>
                <a href="{{ route('umkm.finance.index') }}" data-realtime-link="#umkm-finance-list,#umkm-finance-pills" class="{{ $type === '' ? 'pill-filter-active' : 'pill-filter' }}">Semua</a>
                <a href="{{ route('umkm.finance.index', ['jenis' => 'income']) }}" data-realtime-link="#umkm-finance-list,#umkm-finance-pills" class="{{ $type === 'income' ? 'pill-filter-active' : 'pill-filter' }}">Pemasukan</a>
                <a href="{{ route('umkm.finance.index', ['jenis' => 'expense']) }}" data-realtime-link="#umkm-finance-list,#umkm-finance-pills" class="{{ $type === 'expense' ? 'pill-filter-active' : 'pill-filter' }}">Pengeluaran</a>
            </div>
        </div>

        <div id="umkm-finance-list">

        @if ($transactions->isEmpty())
            <div class="p-5">
                <p class="text-sm text-muted">Belum ada transaksi manual. Omzet dari bagian pesanan lunas &amp; tidak dibatalkan tetap dihitung otomatis; pembayaran simulasi tidak masuk pendapatan nyata.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="table-base min-w-[620px]">
                    <thead>
                        <tr><th>Tanggal</th><th>Keterangan</th><th>Jenis</th><th class="text-right">Jumlah</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($transactions as $transaction)
                            <tr>
                                <td class="text-charcoal/75">{{ $transaction->date->translatedFormat('d M Y') }}</td>
                                <td class="font-medium text-charcoal">{{ $transaction->description }}</td>
                                <td>
                                    <x-badge :tone="$transaction->type === 'income' ? 'forest' : 'amber'">{{ $transaction->type === 'income' ? 'Pemasukan' : 'Pengeluaran' }}</x-badge>
                                </td>
                                <td class="text-right font-semibold {{ $transaction->type === 'income' ? 'text-forest' : 'text-red-600' }}">
                                    {{ $transaction->type === 'income' ? '+' : '−' }} {{ rupiah($transaction->amount) }}
                                </td>
                                <td>
                                    <x-confirm-action
                                        :action="route('umkm.finance.destroy', $transaction)"
                                        method="DELETE"
                                        title="Hapus transaksi ini?"
                                        description="Catatan keuangan manual ini akan dihapus permanen."
                                        confirm-label="Ya, hapus transaksi"
                                        cancel-label="Batal"
                                        tone="danger"
                                        class="flex h-8 w-8 items-center justify-center rounded-lg text-muted hover:bg-red-50 hover:text-red-600"
                                    >
                                        <x-icon name="trash-2" class="h-4 w-4" />
                                        <span class="sr-only">Hapus transaksi</span>
                                    </x-confirm-action>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-5">{{ $transactions->links() }}</div>
        @endif
        </div>
    </section>
@endsection
