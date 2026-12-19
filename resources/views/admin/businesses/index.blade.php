@extends('layouts.dashboard')

@section('title', 'Verifikasi UMKM')
@section('heading', 'Verifikasi UMKM')
@section('subheading', 'Setujui atau tolak pendaftaran usaha dan perubahan profil UMKM.')

@section('content')
    <form
        id="admin-businesses-filter"
        method="GET"
        action="{{ route('admin.businesses.index') }}"
        data-realtime-filter
        data-realtime-target="#admin-businesses-list"
        data-realtime-sync="true"
        class="card mb-5 grid gap-3 p-4 sm:grid-cols-[1fr_12rem_auto]"
    >
        <div class="relative">
            <x-icon name="search" class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
            <input id="admin-businesses-q" type="search" name="q" value="{{ $search }}" placeholder="Cari nama usaha..." class="input pl-11" aria-label="Cari usaha">
        </div>
        <select id="admin-businesses-status" name="status" class="input" aria-label="Filter status">
            <option value="">Semua status</option>
            <option value="pending" @selected($status === 'pending')>Menunggu</option>
            <option value="approved" @selected($status === 'approved')>Terverifikasi</option>
            <option value="rejected" @selected($status === 'rejected')>Ditolak</option>
            <option value="suspended" @selected($status === 'suspended')>Ditangguhkan</option>
        </select>
        <a href="{{ route('admin.businesses.index') }}" data-realtime-link="#admin-businesses-list" class="btn-outline text-xs">Reset</a>
    </form>

    <div id="admin-businesses-list">
    @if ($businesses->isEmpty())
        <x-empty-state icon="store" title="Tidak ada data" description="Belum ada UMKM yang cocok dengan filter ini." />
    @else
        <div class="space-y-4">
            @foreach ($businesses as $business)
                <article class="dash-panel p-5" x-data="{ reject: false, suspend: false }">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div class="flex items-start gap-3">
                            <span class="flex h-12 w-12 items-center justify-center rounded-full bg-sage font-serif text-xl text-forest">{{ mb_strtoupper(mb_substr($business->name, 0, 1)) }}</span>
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="font-serif text-xl text-forest">{{ $business->name }}</h2>
                                    <x-badge :tone="match ($business->status) { 'approved' => 'forest', 'rejected', 'suspended' => 'red', default => 'amber' }">{{ $business->statusLabel() }}</x-badge>
                                    @if (! empty($business->pending_profile_changes))
                                        <a href="{{ route('admin.businesses.show', $business) }}" class="inline-flex items-center gap-1 rounded-full bg-amber/15 px-2 py-0.5 text-[11px] font-semibold text-amber-600"><x-icon name="clock" class="h-3 w-3" /> Perubahan menunggu persetujuan</a>
                                    @endif
                                    @if ($business->sanctions_count > 0)
                                        <span class="inline-flex items-center gap-1 rounded-full bg-red-50 px-2 py-0.5 text-[11px] font-semibold text-red-600"><x-icon name="shield-alert" class="h-3 w-3" /> {{ $business->sanctions_count }} sanksi</span>
                                    @endif
                                    @if ($business->reports_count > 0)
                                        <a href="{{ route('admin.reports.index', ['q' => $business->name]) }}" class="inline-flex items-center gap-1 rounded-full bg-amber/15 px-2 py-0.5 text-[11px] font-semibold text-amber-600"><x-icon name="flag" class="h-3 w-3" /> {{ $business->reports_count }} laporan</a>
                                    @endif
                                </div>
                                <p class="mt-1 text-xs text-muted">{{ $business->category?->name }} · {{ $business->city }} · {{ $business->products_count }} produk</p>
                                <p class="mt-1 text-xs text-muted">{{ $business->user->name }} · {{ $business->user->email }} · {{ $business->phone ?: 'Tanpa HP' }}</p>
                                @if ($business->description)
                                    <p class="mt-2 max-w-2xl text-sm leading-relaxed text-charcoal/70">{{ $business->description }}</p>
                                @endif
                                @if ($business->address)
                                    <p class="mt-1 text-xs text-muted">{{ $business->address }}</p>
                                @endif
                                @if ($business->status === 'rejected' && $business->rejection_reason)
                                    <p class="mt-2 rounded-lg bg-red-50 px-3 py-2 text-xs text-red-700">Alasan: {{ $business->rejection_reason }}</p>
                                @endif
                                @if ($business->status === 'suspended' && $business->suspension_reason)
                                    <p class="mt-2 rounded-lg bg-red-50 px-3 py-2 text-xs text-red-700">Ditangguhkan {{ $business->suspended_at?->translatedFormat('d M Y') }}: {{ $business->suspension_reason }}</p>
                                @endif
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ route('admin.businesses.show', $business) }}" class="btn-ghost px-3 py-2 text-xs">Detail</a>
                            @if ($business->status === 'suspended')
                                <form method="POST" action="{{ route('admin.businesses.reactivate', $business) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn-primary px-3.5 py-2 text-xs"><x-icon name="rotate-ccw" class="h-3.5 w-3.5" /> Aktifkan</button>
                                </form>
                            @endif
                            @if (in_array($business->status, ['pending', 'rejected'], true))
                                <form method="POST" action="{{ route('admin.businesses.approve', $business) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn-primary px-3.5 py-2 text-xs"><x-icon name="check" class="h-3.5 w-3.5" /> Setujui</button>
                                </form>
                            @endif
                            @if ($business->status === 'approved')
                                <button type="button" @click="suspend = !suspend" class="btn-outline px-3.5 py-2 text-xs text-red-600"><x-icon name="shield-alert" class="h-3.5 w-3.5" /> Tangguhkan</button>
                            @endif
                            @if ($business->status === 'pending')
                                <button type="button" @click="reject = !reject" class="btn-outline px-3.5 py-2 text-xs"><x-icon name="x" class="h-3.5 w-3.5" /> Tolak</button>
                            @endif
                        </div>
                    </div>

                    <div x-cloak x-show="reject" x-transition class="mt-4 rounded-xl border border-red-200 bg-red-50 p-4">
                        <form method="POST" action="{{ route('admin.businesses.reject', $business) }}" class="space-y-3">
                            @csrf
                            @method('PATCH')
                            <div>
                                <label for="reason-{{ $business->id }}" class="label text-red-700">Alasan penolakan</label>
                                <textarea id="reason-{{ $business->id }}" name="rejection_reason" rows="2" class="input" placeholder="Jelaskan apa yang perlu diperbaiki UMKM." required></textarea>
                                @error('rejection_reason')<p class="error-text">{{ $message }}</p>@enderror
                            </div>
                            <div class="flex gap-2">
                                <button type="submit" class="btn-danger px-3.5 py-2 text-xs">Tolak usaha</button>
                                <button type="button" @click="reject = false" class="btn-ghost px-3 py-2 text-xs">Batal</button>
                            </div>
                        </form>
                    </div>

                    <div x-cloak x-show="suspend" x-transition class="mt-4 rounded-xl border border-red-200 bg-red-50 p-4">
                        <form method="POST" action="{{ route('admin.businesses.suspend', $business) }}" class="space-y-3">
                            @csrf
                            @method('PATCH')
                            <div>
                                <label for="suspend-reason-{{ $business->id }}" class="label text-red-700">Alasan penangguhan</label>
                                <textarea id="suspend-reason-{{ $business->id }}" name="suspension_reason" rows="2" class="input" placeholder="Jelaskan alasan usaha ini ditangguhkan." required></textarea>
                                <p class="hint text-red-700/70">Usaha hilang dari katalog dan tidak bisa menambah produk atau mengirim penawaran. Pesanan berjalan tetap bisa diselesaikan.</p>
                                @error('suspension_reason')<p class="error-text">{{ $message }}</p>@enderror
                            </div>
                            <div class="flex gap-2">
                                <button type="submit" class="btn-danger px-3.5 py-2 text-xs">Tangguhkan usaha</button>
                                <button type="button" @click="suspend = false" class="btn-ghost px-3 py-2 text-xs">Batal</button>
                            </div>
                        </form>
                    </div>
                </article>
            @endforeach
        </div>

        <div class="mt-8">{{ $businesses->links() }}</div>
    @endif
    </div>
@endsection
