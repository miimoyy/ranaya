@extends('layouts.dashboard')

@section('title', 'Detail Pengguna')
@section('heading', $user->name)
@section('subheading', $user->email.' · '.ucfirst($user->role))

@section('actions')
    <a href="{{ route('admin.users.index') }}" class="btn-outline"><x-icon name="arrow-left" class="h-4 w-4" /> Kembali</a>
@endsection

@section('content')
    <div class="grid gap-6 xl:grid-cols-[1fr_21rem]">
        <div class="space-y-6">
            <section class="dash-panel p-6">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-serif text-2xl text-forest">{{ $user->name }}</h2>
                            <x-badge :tone="$user->isAdmin() ? 'forest' : ($user->isUmkm() ? 'amber' : 'neutral')">{{ ucfirst($user->role) }}</x-badge>
                            <x-badge :tone="$user->isSuspended() ? 'red' : 'sage'">{{ $user->statusLabel() }}</x-badge>
                        </div>
                        <p class="mt-1 text-sm text-muted">{{ $user->email }} · {{ $user->phone ?: 'Tanpa nomor HP' }}</p>
                        <p class="mt-1 text-xs text-muted">Terdaftar {{ $user->created_at->translatedFormat('d M Y, H:i') }} · Email {{ $user->email_verified_at ? 'terverifikasi' : 'belum verifikasi' }}</p>
                    </div>
                </div>

                @if ($user->isAdmin() && is_array($user->admin_permissions))
                    <div class="mt-4 flex flex-wrap items-center gap-2 text-xs">
                        <span class="font-semibold text-charcoal">Hak akses admin:</span>
                        @foreach ($user->admin_permissions as $perm)
                            <x-badge tone="sage">{{ $perm }}</x-badge>
                        @endforeach
                    </div>
                @endif

                @if ($user->isSuspended() && $user->suspension_reason)
                    <p class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                        <strong>Alasan penangguhan:</strong> {{ $user->suspension_reason }}
                    </p>
                @endif
            </section>

            @if ($user->businessProfile)
                <section class="card p-6">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 class="font-serif text-xl text-forest">Profil UMKM Terkait</h2>
                            <p class="mt-1 text-sm text-charcoal">{{ $user->businessProfile->name }} ({{ $user->businessProfile->category?->name }} · {{ $user->businessProfile->city }})</p>
                        </div>
                        <a href="{{ route('admin.businesses.show', $user->businessProfile) }}" class="btn-outline px-3.5 py-2 text-xs">Buka detail UMKM</a>
                    </div>
                </section>
            @endif

            <section class="card overflow-hidden">
                <div class="border-b border-line px-5 py-4">
                    <h2 class="font-serif text-xl text-forest">Pesanan terbaru</h2>
                </div>
                @if ($recentOrders->isEmpty())
                    <p class="p-5 text-sm text-muted">Belum ada pesanan atas akun ini.</p>
                @else
                    <ul class="divide-y divide-line/70">
                        @foreach ($recentOrders as $order)
                            <li class="flex items-center justify-between gap-3 px-5 py-3.5 text-sm">
                                <div>
                                    <a href="{{ route('admin.orders.show', $order) }}" class="font-semibold text-forest hover:underline">{{ $order->code }}</a>
                                    <p class="text-xs text-muted">{{ $order->created_at->translatedFormat('d M Y, H:i') }} · {{ $order->items_count }} item</p>
                                </div>
                                <div class="text-right">
                                    <p class="font-semibold text-charcoal">{{ rupiah($order->displayTotal()) }}</p>
                                    <x-badge :tone="$order->statusColor()">{{ $order->statusLabel() }}</x-badge>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <aside class="space-y-4">
            <div class="card p-5">
                <p class="text-xs font-semibold uppercase tracking-[0.14em] text-muted">Statistik Aktivitas</p>
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-muted">Pesanan</dt><dd class="font-semibold text-charcoal">{{ $counts['orders'] }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-muted">Permintaan</dt><dd class="font-semibold text-charcoal">{{ $counts['demands'] }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-muted">Ulasan</dt><dd class="font-semibold text-charcoal">{{ $counts['reviews'] }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-muted">Laporan dibuat</dt><dd class="font-semibold text-charcoal">{{ $counts['reports'] }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-muted">Alamat tersimpan</dt><dd class="font-semibold text-charcoal">{{ $user->addresses->count() }}</dd></div>
                </dl>
            </div>
        </aside>
    </div>
@endsection
