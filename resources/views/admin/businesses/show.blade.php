@extends('layouts.dashboard')

@section('title', 'Detail UMKM')
@section('heading', $business->name)
@section('subheading', 'Detail usaha, status verifikasi, dan riwayat sanksi.')

@section('actions')
    <a href="{{ route('admin.businesses.index') }}" class="btn-outline"><x-icon name="arrow-left" class="h-4 w-4" /> Kembali</a>
@endsection

@section('content')
    <div x-data="{ suspend: false, reject: false, rejectChanges: false }" class="grid gap-6 xl:grid-cols-[1fr_21rem]">
        <div class="space-y-6">
            <section class="dash-panel p-6">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="flex items-start gap-4">
                        @if ($business->photo)
                            <img src="{{ Storage::disk('public')->url($business->photo) }}" alt="{{ $business->name }}" class="h-16 w-16 rounded-xl border border-line object-cover">
                        @else
                            <span class="flex h-16 w-16 items-center justify-center rounded-xl bg-sage font-serif text-2xl text-forest">{{ mb_strtoupper(mb_substr($business->name, 0, 1)) }}</span>
                        @endif
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-serif text-2xl text-forest">{{ $business->name }}</h2>
                                <x-badge :tone="match ($business->status) { 'approved' => 'forest', 'rejected', 'suspended' => 'red', default => 'amber' }">{{ $business->statusLabel() }}</x-badge>
                                @if (! empty($business->pending_profile_changes))
                                    <x-badge tone="amber">Perubahan menunggu persetujuan</x-badge>
                                @endif
                            </div>
                            <p class="mt-1 text-sm text-muted">{{ $business->category?->name }} · {{ $business->city }} · {{ $business->products_count }} produk</p>
                            <p class="mt-1 text-xs text-muted">{{ $business->user->name }} · {{ $business->user->email }} · {{ $business->phone ?: 'Tanpa HP' }}</p>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        @if ($business->isPending() || $business->status === 'rejected')
                            <form method="POST" action="{{ route('admin.businesses.approve', $business) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn-primary px-3.5 py-2 text-xs"><x-icon name="check" class="h-3.5 w-3.5" /> Setujui usaha</button>
                            </form>
                            @if ($business->isPending())
                                <button type="button" @click="reject = !reject" class="btn-danger px-3.5 py-2 text-xs"><x-icon name="x" class="h-3.5 w-3.5" /> Tolak</button>
                            @endif
                        @elseif ($business->isSuspended())
                            <form method="POST" action="{{ route('admin.businesses.reactivate', $business) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn-primary px-3.5 py-2 text-xs"><x-icon name="rotate-ccw" class="h-3.5 w-3.5" /> Aktifkan kembali</button>
                            </form>
                        @elseif ($business->isApproved())
                            <button type="button" @click="suspend = !suspend" class="btn-danger px-3.5 py-2 text-xs"><x-icon name="shield-alert" class="h-3.5 w-3.5" /> Tangguhkan</button>
                        @endif
                    </div>
                </div>

                @if ($business->description)
                    <p class="mt-5 max-w-3xl text-sm leading-relaxed text-charcoal/75">{{ $business->description }}</p>
                @endif
                @if ($business->address)
                    <p class="mt-2 flex items-start gap-2 text-sm text-muted"><x-icon name="home" class="mt-0.5 h-4 w-4 shrink-0" /> {{ $business->address }}, {{ $business->city }}</p>
                @endif
                @if ($business->isSuspended())
                    <p class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                        <span class="font-semibold"> Ditangguhkan {{ $business->suspended_at?->translatedFormat('d M Y, H:i') }}.</span>
                        {{ $business->suspension_reason }}
                    </p>
                @endif

                <div x-cloak x-show="reject" x-transition class="mt-5 rounded-xl border border-red-200 bg-red-50 p-4">
                    <form method="POST" action="{{ route('admin.businesses.reject', $business) }}" class="space-y-3">
                        @csrf
                        @method('PATCH')
                        <div>
                            <label for="rejection_reason" class="label text-red-700">Alasan penolakan</label>
                            <textarea id="rejection_reason" name="rejection_reason" rows="3" class="input" placeholder="Jelaskan dokumen atau data yang perlu diperbaiki UMKM." required></textarea>
                            @error('rejection_reason')<p class="error-text">{{ $message }}</p>@enderror
                        </div>
                        <button type="submit" class="btn-danger">Tolak pendaftaran</button>
                    </form>
                </div>

                <div x-cloak x-show="suspend" x-transition class="mt-5 rounded-xl border border-red-200 bg-red-50 p-4">
                    <form method="POST" action="{{ route('admin.businesses.suspend', $business) }}" class="space-y-3">
                        @csrf
                        @method('PATCH')
                        <div>
                            <label for="suspension_reason" class="label text-red-700">Alasan penangguhan</label>
                            <textarea id="suspension_reason" name="suspension_reason" rows="3" class="input" placeholder="Jelaskan alasan usaha ini ditangguhkan." required></textarea>
                            @error('suspension_reason')<p class="error-text">{{ $message }}</p>@enderror
                        </div>
                        <button type="submit" class="btn-danger">Tangguhkan usaha</button>
                    </form>
                </div>
            </section>

            @if (! empty($business->pending_profile_changes))
                @php
                    $pendingChanges = $business->pending_profile_changes;
                    $changeRows = [];

                    $textFields = [
                        'name' => 'Nama usaha',
                        'payment_provider' => 'Bank / e-wallet',
                        'payment_account_number' => 'Nomor rekening',
                        'payment_account_holder' => 'Nama pemilik rekening',
                    ];

                    foreach ($textFields as $field => $label) {
                        if (array_key_exists($field, $pendingChanges) && (string) ($pendingChanges[$field] ?? '') !== (string) ($business->{$field} ?? '')) {
                            $changeRows[] = [
                                'label' => $label,
                                'old' => filled($business->{$field}) ? $business->{$field} : '—',
                                'new' => filled($pendingChanges[$field]) ? $pendingChanges[$field] : '—',
                            ];
                        }
                    }

                    if (array_key_exists('category_id', $pendingChanges) && (int) $pendingChanges['category_id'] !== (int) $business->category_id) {
                        $changeRows[] = [
                            'label' => 'Kategori',
                            'old' => $business->category?->name ?? '—',
                            'new' => $pendingCategory?->name ?? '—',
                        ];
                    }

                    $pendingQris = $pendingChanges['payment_qris_image'] ?? null;
                @endphp
                <section class="card overflow-hidden border-amber/40">
                    <div class="border-b border-line px-5 py-4">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-serif text-xl text-forest">Perubahan menunggu persetujuan</h2>
                            <x-badge tone="amber">Perlu ditinjau</x-badge>
                        </div>
                        <p class="mt-0.5 text-xs text-muted">UMKM mengajukan perubahan identitas/rekening/QRIS. Data aktif di bawah belum berubah sampai Anda menyetujui. Menyetujui atau menolak perubahan ini tidak mengubah status verifikasi usaha.</p>
                    </div>

                    <div class="space-y-4 px-5 py-4">
                        @if ($changeRows === [] && ! $pendingQris)
                            <p class="text-sm text-muted">Perubahan yang diajukan sama dengan data aktif saat ini.</p>
                        @else
                            @if ($changeRows !== [])
                                <dl class="divide-y divide-line/70">
                                    @foreach ($changeRows as $row)
                                        <div class="grid gap-1 py-3 sm:grid-cols-[11rem_1fr] sm:gap-3">
                                            <dt class="text-xs font-semibold uppercase tracking-[0.08em] text-muted">{{ $row['label'] }}</dt>
                                            <dd class="flex flex-wrap items-center gap-2 text-sm">
                                                <span class="text-muted line-through decoration-red-300">{{ $row['old'] }}</span>
                                                <x-icon name="arrow-right" class="h-3.5 w-3.5 shrink-0 text-muted" />
                                                <span class="font-semibold text-charcoal">{{ $row['new'] }}</span>
                                            </dd>
                                        </div>
                                    @endforeach
                                </dl>
                            @endif

                            @if ($pendingQris)
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-[0.08em] text-muted">QRIS</p>
                                    <div class="mt-2 flex flex-wrap items-start gap-4">
                                        @if ($business->payment_qris_image)
                                            <figure>
                                                <img src="{{ Storage::disk('public')->url($business->payment_qris_image) }}" alt="QRIS aktif {{ $business->name }}" class="h-36 w-36 rounded-xl border border-line object-contain">
                                                <figcaption class="mt-1 text-center text-[11px] text-muted">QRIS aktif</figcaption>
                                            </figure>
                                            <x-icon name="arrow-right" class="mt-16 h-4 w-4 shrink-0 text-muted" />
                                        @endif
                                        <figure>
                                            <img src="{{ Storage::disk('public')->url($pendingQris) }}" alt="QRIS baru {{ $business->name }}" class="h-36 w-36 rounded-xl border border-amber/50 object-contain">
                                            <figcaption class="mt-1 text-center text-[11px] font-semibold text-charcoal">QRIS baru</figcaption>
                                        </figure>
                                    </div>
                                </div>
                            @endif
                        @endif

                        <div class="flex flex-wrap gap-2 border-t border-line/70 pt-4">
                            <form method="POST" action="{{ route('admin.businesses.approve-changes', $business) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn-primary px-3.5 py-2 text-xs"><x-icon name="check" class="h-3.5 w-3.5" /> Setujui perubahan</button>
                            </form>
                            <button type="button" @click="rejectChanges = !rejectChanges" class="btn-danger px-3.5 py-2 text-xs"><x-icon name="x" class="h-3.5 w-3.5" /> Tolak perubahan</button>
                        </div>

                        <div x-cloak x-show="rejectChanges" x-transition class="rounded-xl border border-red-200 bg-red-50 p-4">
                            <form method="POST" action="{{ route('admin.businesses.reject-changes', $business) }}" class="space-y-3">
                                @csrf
                                @method('PATCH')
                                <div>
                                    <label for="changes_rejection_reason" class="label text-red-700">Alasan penolakan (opsional)</label>
                                    <textarea id="changes_rejection_reason" name="rejection_reason" rows="2" class="input" placeholder="Jelaskan data yang perlu diperbaiki UMKM. Data aktif tidak akan berubah."></textarea>
                                    @error('rejection_reason')<p class="error-text">{{ $message }}</p>@enderror
                                </div>
                                <div class="flex gap-2">
                                    <button type="submit" class="btn-danger px-3.5 py-2 text-xs">Tolak perubahan</button>
                                    <button type="button" @click="rejectChanges = false" class="btn-ghost px-3 py-2 text-xs">Batal</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </section>
            @endif

            <section class="card overflow-hidden">
                <div class="border-b border-line px-5 py-4">
                    <h2 class="font-serif text-xl text-forest">Riwayat sanksi</h2>
                    <p class="mt-0.5 text-xs text-muted">Catatan peringatan, penangguhan, dan pemulihan usaha.</p>
                </div>

                @if ($business->sanctions->isEmpty())
                    <p class="p-5 text-sm text-muted">Belum ada sanksi untuk usaha ini.</p>
                @else
                    <ol class="divide-y divide-line/70">
                        @foreach ($business->sanctions as $sanction)
                            <li class="flex items-start gap-3 px-5 py-4">
                                <span class="{{ $sanction->type === 'suspend' ? 'bg-red-50 text-red-600' : ($sanction->type === 'unsuspend' ? 'bg-sage text-forest' : 'bg-amber/15 text-amber-600') }} flex h-8 w-8 shrink-0 items-center justify-center rounded-lg">
                                    <x-icon :name="match ($sanction->type) { 'suspend' => 'shield-alert', 'unsuspend' => 'rotate-ccw', default => 'flag' }" class="h-4 w-4" />
                                </span>
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-charcoal">{{ $sanction->typeLabel() }}</p>
                                    <p class="mt-0.5 text-xs leading-relaxed text-muted">{{ $sanction->reason }}</p>
                                    <p class="mt-1 text-[11px] text-muted">{{ $sanction->created_at->translatedFormat('d M Y, H:i') }} · oleh {{ $sanction->admin?->name ?? 'Admin' }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>

            <section class="card overflow-hidden">
                <div class="flex items-center justify-between border-b border-line px-5 py-4">
                    <div>
                        <h2 class="font-serif text-xl text-forest">Produk terdaftar</h2>
                        <p class="mt-0.5 text-xs text-muted">{{ $business->products_count }} produk · {{ $business->order_parts_count }} bagian pesanan</p>
                    </div>
                    <a href="{{ route('admin.products.index', ['q' => $business->name]) }}" class="link text-xs">Moderasi produk</a>
                </div>

                @if ($business->products->isEmpty())
                    <p class="p-5 text-sm text-muted">Belum ada produk yang ditambahkan UMKM ini.</p>
                @else
                    <ul class="divide-y divide-line/70">
                        @foreach ($business->products as $bProduct)
                            <li class="flex items-center justify-between gap-3 px-5 py-3.5 text-sm">
                                <div class="min-w-0">
                                    <p class="truncate font-medium text-charcoal">{{ $bProduct->name }}</p>
                                    <p class="text-xs text-muted">{{ $bProduct->category?->name }} · Stok {{ $bProduct->totalStock() }}</p>
                                </div>
                                <div class="flex items-center gap-3 shrink-0">
                                    <span class="font-semibold text-forest">{{ rupiah($bProduct->price) }}</span>
                                    <x-badge :tone="$bProduct->isActive() ? 'forest' : 'neutral'">{{ $bProduct->isActive() ? 'Aktif' : 'Nonaktif' }}</x-badge>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <aside class="space-y-4">
            @php
                $completedPaidParts = $business->orderParts()->where('status', \App\Models\Order::STATUS_COMPLETED)->where('payment_status', \App\Models\OrderBusiness::PAYMENT_PAID);
                $umkmNetTotal = (float) (clone $completedPaidParts)->sum('seller_net_amount');
                $umkmFeeTotal = (float) (clone $completedPaidParts)->sum('platform_fee');
            @endphp
            <div class="card p-5">
                <p class="text-xs font-semibold uppercase tracking-[0.14em] text-muted">Ringkasan Penjualan &amp; Komisi</p>
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-muted">Hak bersih diterima</dt><dd class="font-semibold text-forest">{{ rupiah($umkmNetTotal) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-muted">Komisi platform tercatat</dt><dd class="font-semibold text-amber-700">{{ rupiah($umkmFeeTotal) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-muted">Rating toko</dt><dd class="text-charcoal">{{ number_format((float) ($business->averageRating() ?? 0), 1, ',', '.') }} ({{ $business->reviewsCount() }})</dd></div>
                </dl>
            </div>

            <div class="card p-5">
                <p class="text-xs font-semibold uppercase tracking-[0.14em] text-muted">Status akun pemilik</p>
                <div class="mt-2">
                    <x-badge :tone="$business->user->isSuspended() ? 'red' : 'sage'">{{ $business->user->statusLabel() }}</x-badge>
                </div>
                @if ($business->user->isSuspended())
                    <p class="mt-2 text-xs leading-relaxed text-red-600">{{ $business->user->suspension_reason }}</p>
                @endif
                <a href="{{ route('admin.users.index', ['q' => $business->user->email]) }}" class="link mt-3 inline-flex text-xs">Kelola akun pemilik</a>
            </div>

            <div class="card p-5">
                <p class="text-xs font-semibold uppercase tracking-[0.14em] text-muted">Informasi verifikasi</p>
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-muted">Terdaftar</dt><dd class="text-charcoal">{{ $business->created_at->translatedFormat('d M Y') }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-muted">Disetujui</dt><dd class="text-charcoal">{{ $business->approved_at?->translatedFormat('d M Y') ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-muted">Produk</dt><dd class="text-charcoal">{{ $business->products_count }}</dd></div>
                </dl>
                @if ($business->isApproved())
                    <a href="{{ route('businesses.show', $business) }}" class="link mt-3 inline-flex text-xs">Lihat halaman publik</a>
                @endif
            </div>
        </aside>
    </div>
@endsection
