@extends('layouts.dashboard')

@section('title', 'Laporan Pelanggan')
@section('heading', 'Laporan pelanggan')
@section('subheading', 'Tinjau laporan masalah, beri peringatan, atau tangguhkan UMKM.')

@section('content')
    <form
        id="admin-reports-filter"
        method="GET"
        action="{{ route('admin.reports.index') }}"
        data-realtime-filter
        data-realtime-target="#admin-reports-list"
        data-realtime-sync="true"
        class="card mb-5 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-[1fr_10rem_12rem_auto]"
    >
        <div class="relative">
            <x-icon name="search" class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
            <input id="admin-reports-q" type="search" name="q" value="{{ $search }}" placeholder="Cari UMKM atau pelapor..." class="input pl-11" aria-label="Cari laporan">
        </div>
        <select id="admin-reports-status" name="status" class="input" aria-label="Filter status">
            <option value="">Semua status</option>
            @foreach ($statusLabels as $value => $label)
                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <select id="admin-reports-reason" name="reason" class="input" aria-label="Filter alasan">
            <option value="">Semua alasan</option>
            @foreach ($reasonLabels as $value => $label)
                <option value="{{ $value }}" @selected($reason === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <a href="{{ route('admin.reports.index') }}" data-realtime-link="#admin-reports-list" class="btn-outline text-xs">Reset</a>
    </form>

    <div id="admin-reports-list">
    @if ($reports->isEmpty())
        <x-empty-state icon="flag" title="Tidak ada laporan" description="Belum ada laporan yang cocok dengan filter ini." />
    @else
        <div class="dash-panel overflow-hidden">
            <div class="dash-header-bar">
                <div>
                    <h2 class="font-serif text-xl text-forest">Laporan &amp; Aduan Pelanggan</h2>
                    <p class="text-xs text-muted">Tindak lanjuti keluhan terhadap UMKM dengan catatan moderator yang jelas.</p>
                </div>
                <span class="badge-forest">{{ $reports->total() }} laporan</span>
            </div>
            <div class="overflow-x-auto">
                <table class="table-base min-w-[820px]">
                    <thead>
                        <tr><th>UMKM</th><th>Pelapor</th><th>Alasan</th><th>Pesanan</th><th>Status</th><th>Tanggal</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($reports as $report)
                            <tr>
                                <td class="font-medium text-charcoal">{{ $report->business->name }}</td>
                                <td>
                                    <p class="text-charcoal/75">{{ $report->customer->name }}</p>
                                    <p class="text-xs text-muted">{{ $report->customer->email }}</p>
                                </td>
                                <td class="text-charcoal/75">{{ $report->reasonLabel() }}</td>
                                <td class="text-xs text-charcoal/75">{{ $report->order?->code ?? '—' }}</td>
                                <td><x-badge :tone="$report->statusColor()">{{ $report->statusLabel() }}</x-badge></td>
                                <td class="text-xs text-muted">{{ $report->created_at->translatedFormat('d M Y, H:i') }}</td>
                                <td><a href="{{ route('admin.reports.show', $report) }}" class="link text-xs">Detail</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="mt-8">{{ $reports->links() }}</div>
    @endif
    </div>
@endsection
