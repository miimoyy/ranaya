@extends('layouts.dashboard')

@section('title', 'Monitoring Permintaan')
@section('heading', 'Monitoring permintaan')
@section('subheading', 'Semua demand request dan penawarannya.')

@section('content')
    <form
        id="admin-demands-filter"
        method="GET"
        action="{{ route('admin.demands.index') }}"
        data-realtime-filter
        data-realtime-target="#admin-demands-list"
        data-realtime-sync="true"
        class="card mb-5 grid gap-3 p-4 sm:grid-cols-[1fr_12rem_auto]"
    >
        <div class="relative">
            <x-icon name="search" class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
            <input id="admin-demands-q" type="search" name="q" value="{{ $search }}" placeholder="Cari judul permintaan..." class="input pl-11" aria-label="Cari permintaan">
        </div>
        <select id="admin-demands-status" name="status" class="input" aria-label="Filter status">
            <option value="">Semua status</option>
            <option value="open" @selected($status === 'open')>Terbuka</option>
            <option value="selected" @selected($status === 'selected')>Dipilih</option>
            <option value="completed" @selected($status === 'completed')>Selesai</option>
            <option value="cancelled" @selected($status === 'cancelled')>Dibatalkan</option>
        </select>
        <a href="{{ route('admin.demands.index') }}" data-realtime-link="#admin-demands-list" class="btn-outline text-xs">Reset</a>
    </form>

    <div id="admin-demands-list">
    @if ($demands->isEmpty())
        <x-empty-state icon="clipboard-list" title="Tidak ada permintaan" description="Belum ada permintaan customer yang cocok dengan filter ini." />
    @else
        <div class="dash-panel overflow-hidden">
            <div class="dash-header-bar">
                <div>
                    <h2 class="font-serif text-xl text-forest">Permintaan Pengadaan Pelanggan</h2>
                    <p class="text-xs text-muted">Pantau permintaan aktif, anggaran, batas waktu, dan jumlah penawaran UMKM.</p>
                </div>
                <span class="badge-forest">{{ $demands->total() }} permintaan</span>
            </div>
            <div class="overflow-x-auto">
                <table class="table-base min-w-[880px]">
                    <thead>
                        <tr><th>Permintaan</th><th>Customer</th><th>Kategori</th><th>Jumlah</th><th>Budget</th><th>Deadline</th><th>Penawaran</th><th>Status</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($demands as $demand)
                            <tr>
                                <td>
                                    <a href="{{ route('admin.demands.show', $demand) }}" class="max-w-[16rem] block truncate font-medium text-charcoal hover:text-forest hover:underline">{{ $demand->title }}</a>
                                    <p class="text-xs text-muted">{{ $demand->city }} · {{ $demand->created_at->translatedFormat('d M Y') }}</p>
                                </td>
                                <td class="text-charcoal/75">{{ $demand->customer->name }}</td>
                                <td class="text-charcoal/75">{{ $demand->category->name }}</td>
                                <td class="text-charcoal/75">{{ compact_number($demand->quantity) }}</td>
                                <td class="text-charcoal/75">{{ rupiah($demand->max_budget) }}</td>
                                <td class="text-charcoal/75">{{ $demand->deadline->translatedFormat('d M Y') }}</td>
                                <td class="text-charcoal/75">{{ $demand->offers_count }}</td>
                                <td><x-badge :tone="match ($demand->status) { 'completed', 'selected' => 'forest', 'cancelled' => 'red', default => 'amber' }">{{ $demand->statusLabel() }}</x-badge></td>
                                <td class="text-right"><a href="{{ route('admin.demands.show', $demand) }}" class="link text-xs">Detail</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="mt-8">{{ $demands->links() }}</div>
    @endif
    </div>
@endsection
