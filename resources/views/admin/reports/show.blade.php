@extends('layouts.dashboard')

@section('title', 'Detail Laporan')
@section('heading', 'Detail laporan')
@section('subheading', 'Laporan #'.$report->id.' · '.$report->created_at->translatedFormat('d M Y, H:i'))

@section('actions')
    <a href="{{ route('admin.reports.index') }}" class="btn-outline"><x-icon name="arrow-left" class="h-4 w-4" /> Kembali</a>
@endsection

@section('content')
    <div class="grid gap-6 xl:grid-cols-[1fr_22rem]">
        <div class="space-y-6">
            <section class="dash-panel p-6">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-serif text-2xl text-forest">{{ $report->business->name }}</h2>
                            <x-badge :tone="$report->statusColor()">{{ $report->statusLabel() }}</x-badge>
                        </div>
                        <p class="mt-1 text-sm text-muted">{{ $report->reasonLabel() }} · dilaporkan oleh {{ $report->customer->name }} ({{ $report->customer->email }})</p>
                        @if ($report->order)
                            <a href="{{ route('admin.orders.show', $report->order) }}" class="link mt-2 inline-flex text-xs">Pesanan {{ $report->order->code }}</a>
                        @endif
                    </div>
                    <a href="{{ route('admin.businesses.show', $report->business) }}" class="btn-outline px-3.5 py-2 text-xs">Detail UMKM</a>
                </div>

                <div class="mt-5 rounded-xl border border-line bg-ivory p-4">
                    <p class="text-xs font-semibold uppercase tracking-[0.14em] text-muted">Deskripsi pelapor</p>
                    <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-charcoal/85">{{ $report->description }}</p>
                </div>

                @if ($report->admin_note)
                    <div class="mt-4 rounded-xl border border-forest/15 bg-sage/50 p-4">
                        <p class="text-xs font-semibold uppercase tracking-[0.14em] text-forest">Catatan admin</p>
                        <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-charcoal/85">{{ $report->admin_note }}</p>
                        <p class="mt-2 text-[11px] text-muted">Diproses oleh {{ $report->resolver?->name ?? 'Admin' }}</p>
                    </div>
                @endif
            </section>

            <section class="card p-6" x-data="{ confirmSuspend: false }">
                <h2 class="font-serif text-xl text-forest">Tindakan admin</h2>
                <p class="mt-1 text-xs text-muted">Setiap tindakan wajib disertai catatan admin.</p>

                <form id="report-action-form" method="POST" action="{{ route('admin.reports.process', $report) }}" class="mt-4 space-y-3">
                    @csrf
                    @method('PATCH')

                    <div>
                        <label for="admin_note" class="label">Catatan admin</label>
                        <textarea id="admin_note" name="admin_note" rows="3" class="input" placeholder="Tulis temuan atau tindakan yang akan diambil." required>{{ old('admin_note', $report->admin_note) }}</textarea>
                        @error('admin_note')<p class="error-text">{{ $message }}</p>@enderror
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <button type="submit" class="btn-primary px-3.5 py-2 text-xs">Tandai diproses</button>
                        <button type="submit" formaction="{{ route('admin.reports.warn', $report) }}" class="btn-outline px-3.5 py-2 text-xs text-amber-600"><x-icon name="flag" class="h-3.5 w-3.5" /> Beri peringatan</button>
                        <button type="submit" formaction="{{ route('admin.reports.reject', $report) }}" class="btn-outline px-3.5 py-2 text-xs"><x-icon name="x" class="h-3.5 w-3.5" /> Tolak laporan</button>
                        <button type="button" @click="confirmSuspend = !confirmSuspend" class="btn-danger px-3.5 py-2 text-xs"><x-icon name="shield-alert" class="h-3.5 w-3.5" /> Tangguhkan UMKM</button>
                    </div>

                    <div x-cloak x-show="confirmSuspend" x-transition class="rounded-xl border border-red-200 bg-red-50 p-4 text-xs text-red-700">
                        <p class="font-semibold">Konfirmasi penangguhan {{ $report->business->name }}</p>
                        <p class="mt-1 leading-relaxed">Usaha ini akan disembunyikan dari katalog, tidak dapat menerima pesanan baru, dan pemilik usaha diberi notifikasi. Pastikan kolom catatan admin di atas sudah diisi.</p>
                        <div class="mt-3 flex gap-2">
                            <button type="submit" formaction="{{ route('admin.reports.suspend', $report) }}" class="btn-danger px-3.5 py-2 text-xs">Ya, tangguhkan UMKM</button>
                            <button type="button" @click="confirmSuspend = false" class="btn-outline bg-white px-3 py-2 text-xs">Batal</button>
                        </div>
                    </div>
                </form>
            </section>
        </div>

        <aside class="space-y-4">
            <div class="card p-5">
                <p class="text-xs font-semibold uppercase tracking-[0.14em] text-muted">Status UMKM</p>
                <div class="mt-2">
                    <x-badge :tone="match ($report->business->status) { 'approved' => 'forest', 'suspended', 'rejected' => 'red', default => 'amber' }">{{ $report->business->statusLabel() }}</x-badge>
                </div>
                @if ($report->business->isSuspended())
                    <p class="mt-2 text-xs leading-relaxed text-red-600">{{ $report->business->suspension_reason }}</p>
                @endif
                <a href="{{ route('businesses.show', $report->business) }}" class="link mt-3 inline-flex text-xs">Lihat halaman publik</a>
            </div>

            <div class="card p-5">
                <p class="text-xs font-semibold uppercase tracking-[0.14em] text-muted">Pelapor</p>
                <p class="mt-2 text-sm font-semibold text-charcoal">{{ $report->customer->name }}</p>
                <p class="text-xs text-muted">{{ $report->customer->email }}</p>
                @if ($report->customer->phone)
                    <p class="text-xs text-muted">{{ $report->customer->phone }}</p>
                @endif
                <a href="{{ route('admin.users.index', ['q' => $report->customer->email]) }}" class="link mt-3 inline-flex text-xs">Kelola akun pelapor</a>
            </div>
        </aside>
    </div>
@endsection
