@extends('layouts.app')

@section('title', 'Pesanan '.$order->code.' — RANAYA')

@section('content')
    @php
        $trackingSignature = $order->orderBusinesses
            ->map(fn ($part) => $part->id.':'.$part->status.':'.($part->tracking_stage ?? '').':'.($part->tracking_location ?? '').':'.count($part->tracking_history ?? []))
            ->implode('|');
        $pollActive = $order->status !== 'cancelled' && (! $order->isFullyPaid() || ($order->delivery_method === 'delivery' && $order->status !== 'completed'));
    @endphp
    <div class="container-page py-10"
        data-payment-status-url="{{ route('orders.payment-status', $order) }}"
        data-poll-active="{{ $pollActive ? '1' : '0' }}"
        data-tracking-signature="{{ $trackingSignature }}"
        data-current-status="{{ $order->status }}"
        data-current-payment-status="{{ $order->payment_status }}"
        data-current-can-cancel="{{ $order->canBeCancelledByBuyer() ? '1' : '0' }}"
        data-current-can-download-receipt="{{ $order->isFullyPaid() ? '1' : '0' }}">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <a href="{{ route('orders.index') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-muted hover:text-forest"><x-icon name="arrow-left" class="h-3.5 w-3.5" /> Semua pesanan</a>
                <div class="mt-2 flex flex-wrap items-center gap-2">
                    <h1 class="font-serif text-3xl text-forest sm:text-4xl">{{ $order->code }}</h1>
                    <x-badge :tone="$order->statusColor()">{{ $order->statusLabel() }}</x-badge>
                </div>
                <p class="mt-2 text-sm text-muted">Dibuat {{ $order->created_at->translatedFormat('d M Y, H:i') }} · {{ $order->items->sum('quantity') }} item</p>
            </div>
            <div class="text-right">
                <p class="text-xs text-muted">Total</p>
                <p class="font-serif text-2xl text-forest">{{ rupiah($order->total) }}</p>
                @if ($order->isFullyPaid())
                    <a href="{{ route('orders.receipt', $order) }}" class="btn-outline mt-3 px-3 py-2 text-xs"><x-icon name="download" class="h-3.5 w-3.5" /> Unduh nota PDF</a>
                @else
                    <span role="link" aria-disabled="true" class="btn-outline mt-3 cursor-not-allowed px-3 py-2 text-xs opacity-50"><x-icon name="lock" class="h-3.5 w-3.5" /> Nota PDF terkunci</span>
                    <p class="mt-1.5 max-w-[15rem] text-[11px] leading-relaxed text-muted sm:ml-auto">Nota tersedia setelah pembayaran lunas.</p>
                @endif
            </div>
        </div>

        @php
            $isPickup = $order->delivery_method === 'pickup';
            $steps = [
                ['key' => 'pending', 'label' => 'Menunggu'],
                ['key' => 'processing', 'label' => 'Diproses'],
                ['key' => 'shipped', 'label' => $isPickup ? 'Siap diambil' : 'Dikirim'],
                ['key' => 'completed', 'label' => 'Selesai'],
            ];
            $currentIndex = collect($steps)->search(fn ($step) => $step['key'] === $order->status);
            $progress = $currentIndex === false ? 0 : $currentIndex / max(1, count($steps) - 1);
            $hasCancelledParts = $order->orderBusinesses->contains(fn ($p) => $p->status === 'cancelled');
            $cancelledBusinessIds = $order->orderBusinesses->where('status', 'cancelled')->pluck('business_id');
            $activeSubtotal = (float) $order->items->whereNotIn('business_id', $cancelledBusinessIds)->sum('subtotal');
            $cancelledSubtotal = (float) $order->items->whereIn('business_id', $cancelledBusinessIds)->sum('subtotal');
            $sandboxEnabled = (bool) config('payment.sandbox_enabled', false);
            $needsSandboxPay = $sandboxEnabled && $order->payment_method === 'sandbox' && ! $order->isPaid() && $order->status !== 'cancelled';
            $needsTransferProof = $order->payment_method === 'transfer' && $order->orderBusinesses->contains(fn ($p) => $p->status !== 'cancelled' && in_array($p->payment_status, ['unpaid', 'rejected'], true)) && $order->status !== 'cancelled';
            $hasShippedPart = $order->orderBusinesses->contains(fn ($p) => $p->status === 'shipped');
            $needsReviewCount = $order->orderBusinesses->filter(fn ($p) => $p->status === 'completed' && ! $order->reviews->firstWhere('business_id', $p->business_id))->count();
        @endphp

        @if ($order->status !== 'cancelled')
            @if ($needsSandboxPay)
                <div class="mt-6 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber/40 bg-amber/10 px-5 py-4">
                    <div>
                        <p class="text-sm font-semibold text-forest">Langkah berikutnya: Selesaikan pembayaran RANAYA Pay (Sandbox)</p>
                        <p class="mt-0.5 text-xs text-muted">
                            Pilih QRIS, Virtual Account, atau E-Wallet untuk memulai proses pesanan oleh UMKM.
                            @if ($order->payment_deadline_at && $order->payment_deadline_at->isFuture())
                                Sisa waktu: <span data-countdown="{{ $order->payment_deadline_at->toIso8601String() }}" class="font-semibold text-charcoal tabular-nums">{{ $order->payment_deadline_at->diffForHumans(null, true) }}</span>.
                            @endif
                        </p>
                    </div>
                    <a href="{{ route('orders.sandbox', $order) }}" class="btn-primary px-4 py-2 text-xs">
                        <x-icon name="credit-card" class="h-4 w-4" /> Bayar sekarang
                    </a>
                </div>
            @elseif ($needsTransferProof)
                <div class="mt-6 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber/40 bg-amber/10 px-5 py-4">
                    <div>
                        <p class="text-sm font-semibold text-forest">Langkah berikutnya: Unggah bukti transfer per UMKM</p>
                        <p class="mt-0.5 text-xs text-muted">Transfer sesuai nominal tiap bagian UMKM di bagian Pembayaran di bawah sebelum batas waktu berakhir.</p>
                    </div>
                    <a href="#pembayaran" class="btn-amber px-4 py-2 text-xs">Lihat instruksi transfer</a>
                </div>
            @elseif ($hasShippedPart)
                <div class="mt-6 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-forest/25 bg-sage/50 px-5 py-4">
                    <div>
                        <p class="text-sm font-semibold text-forest">Langkah berikutnya: Konfirmasi saat barang sudah Anda terima</p>
                        <p class="mt-0.5 text-xs text-muted">Klik “Pesanan diterima” pada bagian UMKM yang sudah tiba untuk menyelesaikan pesanan.</p>
                    </div>
                </div>
            @elseif ($order->status === 'completed')
                <div class="mt-6 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-forest/20 bg-sage/40 px-5 py-4">
                    <div>
                        <p class="text-sm font-semibold text-forest">{{ $needsReviewCount > 0 ? 'Pesanan selesai — bagikan pengalaman Anda' : 'Pesanan selesai & terima kasih telah berbelanja' }}</p>
                        <p class="mt-0.5 text-xs text-muted">{{ $needsReviewCount > 0 ? "Ada {$needsReviewCount} UMKM yang menunggu ulasan Anda untuk membantu pembeli lain." : 'Semua bagian pesanan telah selesai dengan baik.' }}</p>
                    </div>
                    @if ($order->source === 'catalog')
                        <form method="POST" action="{{ route('orders.reorder', $order) }}">
                            @csrf
                            <button type="submit" class="btn-outline px-4 py-2 text-xs"><x-icon name="rotate-ccw" class="h-3.5 w-3.5" /> Beli lagi</button>
                        </form>
                    @endif
                </div>
            @endif
        @endif

        <div class="mt-8 grid gap-6 lg:grid-cols-[1fr_21rem]">
            <div class="space-y-5">
                <div id="live-tracking-panel">
                    @if ($order->delivery_method === 'delivery' && $order->status !== 'cancelled')
                        @php
                            $activeTrackParts = $order->orderBusinesses->where('status', '!=', 'cancelled')->values();
                            $checkpoints = [
                                ['key' => 'packed', 'label' => 'Dikemas'],
                                ['key' => 'picked_up', 'label' => 'Diambil Kurir'],
                                ['key' => 'in_transit', 'label' => 'Dalam Perjalanan'],
                                ['key' => 'near_destination', 'label' => 'Mendekati Tujuan'],
                                ['key' => 'arrived', 'label' => 'Tiba di Lokasi'],
                            ];
                        @endphp
                        <section class="card overflow-hidden border border-forest/20 bg-gradient-to-br from-white via-ivory/40 to-sage/25 p-5">
                            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line pb-4">
                                <div>
                                    <p class="eyebrow">Status &amp; Pelacakan Pesanan</p>
                                    <h2 class="mt-0.5 font-serif text-xl text-forest">{{ $order->statusLabel() }}</h2>
                                </div>
                                @if ($order->status !== 'completed')
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-forest/10 px-3 py-1 text-[11px] font-semibold text-forest">
                                        <span class="relative flex h-2 w-2">
                                            <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-forest opacity-60"></span>
                                            <span class="relative inline-flex h-2 w-2 rounded-full bg-forest"></span>
                                        </span>
                                        Pelacakan realtime aktif
                                    </span>
                                @else
                                    <x-badge tone="forest">Selesai Diterima</x-badge>
                                @endif
                            </div>

                            <div class="mt-4 space-y-5">
                                @foreach ($activeTrackParts as $trackPart)
                                    @php $trackIdx = $trackPart->trackingProgressIndex(); @endphp
                                    <div class="{{ $activeTrackParts->count() > 1 ? 'rounded-2xl border border-line bg-white/80 p-4' : '' }}">
                                        <div class="flex flex-wrap items-start justify-between gap-3">
                                            <div>
                                                @if ($activeTrackParts->count() > 1)
                                                    <p class="text-xs font-bold text-forest">{{ $trackPart->business->name }}</p>
                                                @endif
                                                <p class="text-sm font-semibold text-charcoal">{{ $trackPart->trackingStageLabel() }}</p>
                                                @if ($trackPart->tracking_location)
                                                    <p class="mt-1 inline-flex items-center gap-1.5 text-xs font-semibold text-forest">
                                                        <x-icon name="map-pin" class="h-3.5 w-3.5" /> Lokasi terkini: {{ $trackPart->tracking_location }}
                                                    </p>
                                                @else
                                                    <p class="mt-1 text-xs text-muted">Menunggu pembaruan titik lokasi dari kurir {{ $trackPart->business->name }}.</p>
                                                @endif
                                            </div>
                                            <div class="text-right text-xs">
                                                @if ($trackPart->courier_name || $trackPart->tracking_number)
                                                    <p class="font-semibold text-forest">{{ $trackPart->courier_name ?: 'Kurir UMKM' }}</p>
                                                    @if ($trackPart->tracking_number)
                                                        <p class="font-mono text-[11px] text-muted">{{ $trackPart->tracking_number }}</p>
                                                    @endif
                                                @endif
                                                @if ($trackPart->tracking_updated_at)
                                                    <p class="mt-1 text-[11px] text-muted">Diperbarui {{ $trackPart->tracking_updated_at->diffForHumans() }}</p>
                                                @endif
                                            </div>
                                        </div>

                                        <ol class="mt-5 grid grid-cols-5 gap-1.5 sm:gap-2">
                                            @foreach ($checkpoints as $cIdx => $cp)
                                                @php
                                                    $done = $trackIdx >= $cIdx;
                                                    $curr = $trackIdx === $cIdx;
                                                @endphp
                                                <li class="flex flex-col items-center gap-1.5 text-center">
                                                    <span class="flex h-7 w-7 items-center justify-center rounded-full border text-[11px] font-bold transition {{ $done ? 'border-forest bg-forest text-ivory' : 'border-line bg-white text-muted' }} {{ $curr ? 'ring-4 ring-amber/30' : '' }}">
                                                        @if ($done)
                                                            <x-icon name="check" class="h-3.5 w-3.5" />
                                                        @else
                                                            {{ $cIdx + 1 }}
                                                        @endif
                                                    </span>
                                                    <span class="text-[10px] leading-tight sm:text-[11px] {{ $curr ? 'font-bold text-forest' : ($done ? 'font-medium text-charcoal' : 'text-muted') }}">{{ $cp['label'] }}</span>
                                                </li>
                                            @endforeach
                                        </ol>

                                        @if (! empty($trackPart->tracking_history))
                                            <div class="mt-4 rounded-xl border border-line bg-white/90 p-3.5">
                                                <p class="text-[11px] font-bold uppercase tracking-wider text-muted">Riwayat Rute Pengantaran</p>
                                                <ul class="mt-2.5 space-y-2 border-l-2 border-forest/25 pl-3.5 text-xs">
                                                    @foreach (array_reverse($trackPart->tracking_history) as $entry)
                                                        <li class="relative">
                                                            <span class="absolute -left-[1.2rem] top-1.5 h-2.5 w-2.5 rounded-full border-2 border-white {{ $loop->first ? 'bg-forest' : 'bg-sage' }}"></span>
                                                            <div class="flex flex-wrap items-baseline justify-between gap-2">
                                                                <span class="font-semibold text-forest">{{ $entry['label'] ?? '' }} — {{ $entry['location'] ?? '' }}</span>
                                                                <span class="text-[11px] text-muted">{{ $entry['time_label'] ?? '' }}</span>
                                                            </div>
                                                            @if (! empty($entry['note']))
                                                                <p class="mt-0.5 text-[11px] text-muted">{{ $entry['note'] }}</p>
                                                            @endif
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>

                            @if ($hasCancelledParts)
                                <p class="mt-4 rounded-xl border border-amber/30 bg-amber/10 px-3.5 py-2 text-xs text-amber-600">
                                    Sebagian bagian UMKM dalam pesanan ini dibatalkan. Total tagihan telah disesuaikan otomatis.
                                </p>
                            @endif

                            @if ((float) $order->refund_due > 0)
                                <div class="mt-3 rounded-xl border border-red-200 bg-red-50 px-3.5 py-2.5 text-xs text-red-700">
                                    <p class="font-semibold">Pengembalian dana: {{ rupiah($order->refund_due) }}</p>
                                    <p class="mt-0.5">Status: {{ $order->refundStatusLabel() }}</p>
                                </div>
                            @endif
                        </section>
                    @else
                        <section class="card p-5">
                            <div class="flex items-center justify-between gap-3">
                                <h2 class="font-serif text-xl text-forest">Status pesanan</h2>
                                @if ($order->status === 'cancelled')
                                    <x-badge tone="red">Dibatalkan</x-badge>
                                @endif
                            </div>

                            @if ($order->status !== 'cancelled')
                                <ol class="mt-5 grid grid-cols-4 gap-2">
                                    @foreach ($steps as $index => $step)
                                        @php
                                            $isDone = $currentIndex !== false && $index <= $currentIndex;
                                            $isCurrent = $currentIndex === $index;
                                        @endphp
                                        <li class="flex flex-col items-center gap-2 text-center">
                                            <span class="{{ $isDone ? 'bg-forest text-ivory' : 'bg-ivory text-muted' }} flex h-8 w-8 items-center justify-center rounded-full border {{ $isCurrent ? 'border-amber ring-4 ring-amber/20' : 'border-line' }}">
                                                @if ($isDone)
                                                    <x-icon name="check" class="h-4 w-4" />
                                                @else
                                                    <span class="text-xs font-semibold">{{ $index + 1 }}</span>
                                                @endif
                                            </span>
                                            <span class="{{ $isCurrent ? 'font-semibold text-forest' : 'text-muted' }} text-[11px] sm:text-xs">{{ $step['label'] }}</span>
                                        </li>
                                    @endforeach
                                </ol>
                                <div class="progress-track mt-4">
                                    <div class="progress-bar" data-progress="{{ $progress }}"></div>
                                </div>
                            @endif

                            @if ($hasCancelledParts && $order->status !== 'cancelled')
                                <p class="mt-3 rounded-xl border border-amber/30 bg-amber/10 px-3.5 py-2 text-xs text-amber-600">
                                    Sebagian bagian UMKM dalam pesanan ini dibatalkan. Total tagihan telah disesuaikan otomatis.
                                </p>
                            @endif

                            @if ((float) $order->refund_due > 0)
                                <div class="mt-3 rounded-xl border border-red-200 bg-red-50 px-3.5 py-2.5 text-xs text-red-700">
                                    <p class="font-semibold">Pengembalian dana: {{ rupiah($order->refund_due) }}</p>
                                    <p class="mt-0.5">Status: {{ $order->refundStatusLabel() }}</p>
                                </div>
                            @endif

                            <p class="mt-4 rounded-xl bg-ivory px-3.5 py-2.5 text-xs leading-relaxed text-muted">
                                @if ($order->source === 'demand')
                                    Pesanan ini berasal dari permintaan <span class="font-semibold text-charcoal">{{ $order->demandRequest?->title }}</span>.
                                @else
                                    Pesanan ini dibuat dari katalog. Setiap UMKM memperbarui status bagiannya sendiri.
                                @endif
                            </p>
                        </section>
                    @endif
                </div>

                @foreach ($order->orderBusinesses as $part)
                    @php
                        $partDisputes = $order->disputes->where('order_business_id', $part->id);
                        $hasOpenDispute = $partDisputes->contains(fn ($d) => $d->isOpen());
                    @endphp
                    <section class="card reveal overflow-hidden {{ $part->status === 'cancelled' ? 'opacity-75 bg-ivory/60' : '' }}">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-5 py-4">
                            <a href="{{ route('businesses.show', $part->business) }}" class="flex items-center gap-2 text-sm font-semibold text-forest hover:underline">
                                <x-icon name="store" class="h-4 w-4" /> {{ $part->business->name }}
                            </a>
                            <div class="flex items-center gap-2">
                                @php $partFirstProductId = $order->items->where('business_id', $part->business_id)->first()?->product_id; @endphp
                                <form method="POST" action="{{ route('chat.start', $part->business) }}">
                                    @csrf
                                    <input type="hidden" name="order_id" value="{{ $order->id }}">
                                    @if ($partFirstProductId)
                                        <input type="hidden" name="product_id" value="{{ $partFirstProductId }}">
                                    @endif
                                    <button type="submit" class="btn-ghost px-2.5 py-1 text-xs text-forest hover:bg-sage/60">
                                        <x-icon name="message-square" class="h-3.5 w-3.5" /> Chat
                                    </button>
                                </form>
                                <x-badge :tone="match ($part->status) { 'completed' => 'forest', 'shipped' => 'sage', 'cancelled' => 'red', 'processing' => 'amber', default => 'neutral' }">{{ $part->statusLabel() }}</x-badge>
                            </div>
                        </div>

                        @if ($part->status === 'cancelled')
                            <p class="border-b border-line bg-red-50/70 px-5 py-2.5 text-xs text-red-700">Bagian dari UMKM ini dibatalkan dan tidak dihitung dalam tagihan akhir Anda.</p>
                        @endif

                        <ul class="divide-y divide-line/70">
                            @foreach ($order->items->where('business_id', $part->business_id) as $item)
                                <li class="flex items-center gap-4 px-5 py-4">
                                    @if ($item->product)
                                        <div class="h-14 w-16 shrink-0 overflow-hidden rounded-lg border border-line">
                                            <x-product-image :product="$item->product" class="h-full w-full object-cover" />
                                        </div>
                                    @else
                                        <div class="flex h-14 w-16 shrink-0 items-center justify-center rounded-lg bg-sage text-forest"><x-icon name="clipboard-list" class="h-5 w-5" /></div>
                                    @endif
                                    <div class="min-w-0 flex-1">
                                        <p class="text-sm font-medium text-charcoal">{{ $item->name }}</p>
                                        @if ($item->variant_name)
                                            <p class="text-[11px] font-medium text-forest">Varian: {{ $item->variant_name }}</p>
                                        @endif
                                        <p class="mt-0.5 text-xs text-muted">{{ rupiah($item->price) }} × {{ $item->quantity }}</p>
                                    </div>
                                    <p class="text-sm font-semibold text-charcoal">{{ rupiah($item->subtotal) }}</p>
                                </li>
                            @endforeach
                        </ul>

                        @if ($part->courier_name || $part->tracking_number || $part->delivery_notes)
                            <div class="border-t border-line/70 bg-ivory/60 px-5 py-3 text-xs">
                                <p class="font-semibold text-forest">Info pengiriman / resi</p>
                                <p class="mt-1 text-charcoal/80">
                                    {{ $part->courier_name ?: 'Pengiriman UMKM' }}
                                    @if ($part->tracking_number)
                                        · Resi: <span class="font-mono font-semibold">{{ $part->tracking_number }}</span>
                                    @endif
                                </p>
                                @if ($part->delivery_notes)
                                    <p class="mt-0.5 text-muted">{{ $part->delivery_notes }}</p>
                                @endif
                            </div>
                        @endif

                        @php
                            $partItemsSubtotal = (float) $order->items->where('business_id', $part->business_id)->sum('subtotal');
                            $partDiscount = $order->discountForPart($part);
                            $partFinalTotal = $order->payableSubtotalForPart($part);
                        @endphp
                        <div class="border-t border-line/70 px-5 py-3">
                            <dl class="space-y-1.5 text-sm">
                                <div class="flex justify-between gap-3">
                                    <dt class="text-muted">Subtotal produk</dt>
                                    <dd class="font-medium text-charcoal {{ $part->status === 'cancelled' ? 'line-through text-muted' : '' }}">{{ rupiah($partItemsSubtotal) }}</dd>
                                </div>
                                <div class="flex justify-between gap-3">
                                    <dt class="text-muted">Ongkos kirim</dt>
                                    <dd class="font-medium text-charcoal {{ $part->status === 'cancelled' ? 'line-through text-muted' : '' }}">{{ $part->shipping_fee > 0 ? rupiah($part->shipping_fee) : 'Gratis' }}</dd>
                                </div>
                                @if ($partDiscount > 0)
                                    <div class="flex justify-between gap-3 text-forest">
                                        <dt>Diskon ({{ $order->voucher_code }})</dt>
                                        <dd class="font-medium">−{{ rupiah($partDiscount) }}</dd>
                                    </div>
                                @endif
                                <div class="flex justify-between gap-3 border-t border-line/70 pt-1.5">
                                    <dt class="font-semibold text-charcoal">Total bagian</dt>
                                    <dd class="font-semibold text-forest">{{ $part->status === 'cancelled' ? rupiah(0).' (Dibatalkan)' : rupiah($partFinalTotal) }}</dd>
                                </div>
                            </dl>
                        </div>

                        <div class="border-t border-line/70 px-5 py-3 space-y-3">
                            @if ($part->status === 'shipped')
                                <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-forest/20 bg-sage/40 p-3">
                                    <p class="text-xs text-forest">Sudah menerima barang dengan baik? Konfirmasi agar pesanan ditandai selesai dan tercatat di riwayat toko.</p>
                                    <x-confirm-action
                                        :action="route('orders.confirm-receipt', [$order, $part])"
                                        method="POST"
                                        title="Konfirmasi pesanan diterima?"
                                        description="Dengan mengonfirmasi, bagian dari {{ $part->business->name }} akan ditandai selesai. Jika barang bermasalah, Anda masih dapat mengajukan refund di Pusat Refund."
                                        confirm-label="Ya, pesanan diterima"
                                        cancel-label="Belum"
                                        tone="primary"
                                        class="btn-primary px-3 py-1.5 text-xs"
                                    >
                                        <x-icon name="check" class="h-3.5 w-3.5" /> Pesanan diterima
                                    </x-confirm-action>
                                </div>
                            @endif

                            @if ((in_array($part->status, ['shipped', 'completed'], true) || ($part->status === 'processing' && $part->payment_status === 'paid')) && ! $hasOpenDispute)
                                <div x-data="{ openDispute: false }" :data-keep-open-on-poll="openDispute ? '1' : '0'" class="space-y-2">
                                    <div class="flex flex-wrap items-center gap-3">
                                        @if ($part->payment_status === 'paid')
                                            <a href="{{ route('refunds.index', ['order_business_id' => $part->id]) }}" class="inline-flex items-center gap-1.5 rounded-xl border border-amber/40 bg-amber/10 px-3 py-1.5 text-xs font-semibold text-amber-800 transition hover:bg-amber/20">
                                                <x-icon name="rotate-ccw" class="h-3.5 w-3.5" /> Ajukan Refund Lengkap
                                            </a>
                                        @endif
                                        <button type="button" @click="openDispute = !openDispute" class="inline-flex items-center gap-1.5 text-xs font-semibold text-amber-700 hover:underline">
                                            <x-icon name="alert-triangle" class="h-3.5 w-3.5" /> Komplain cepat di halaman ini
                                        </button>
                                    </div>
                                    <div x-cloak x-show="openDispute" x-transition class="mt-2 rounded-xl border border-line bg-ivory p-4">
                                        <form method="POST" action="{{ route('orders.disputes.store', [$order, $part]) }}" enctype="multipart/form-data" class="space-y-3">
                                            @csrf
                                            <div class="grid gap-3 sm:grid-cols-2">
                                                <div>
                                                    <label class="label">Alasan komplain</label>
                                                    <select name="reason" class="input text-xs" required>
                                                        @foreach (\App\Models\OrderDispute::reasonLabels() as $key => $label)
                                                            <option value="{{ $key }}">{{ $label }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div>
                                                    <label class="label">Solusi diharapkan</label>
                                                    <select name="resolution_type" class="input text-xs" required>
                                                        <option value="refund">Pengembalian dana (Refund)</option>
                                                        <option value="replace">Tukar / kirim ulang barang</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div>
                                                <label class="label">Jelaskan kendala</label>
                                                <textarea name="description" rows="2" class="input text-xs" placeholder="Jelaskan kondisi barang/kendala minimal 10 karakter" required></textarea>
                                            </div>
                                            <div>
                                                <label class="label">Foto bukti <span class="font-normal text-muted">(opsional)</span></label>
                                                <input type="file" name="evidence" accept="image/jpeg,image/png,image/webp" class="input text-xs">
                                            </div>
                                            <button type="submit" class="btn-amber px-3.5 py-2 text-xs">Kirim komplain</button>
                                        </form>
                                    </div>
                                </div>
                            @endif

                            @foreach ($partDisputes as $dispute)
                                <div class="rounded-xl border border-amber/40 bg-amber/10 p-3 text-xs">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="font-semibold text-charcoal">Komplain: {{ $dispute->reasonLabel() }}</span>
                                        <x-badge :tone="$dispute->statusColor()">{{ $dispute->statusLabel() }}</x-badge>
                                    </div>
                                    <p class="mt-1 text-charcoal/80">{{ $dispute->description }}</p>
                                    @if ($dispute->seller_response)
                                        <p class="mt-1.5 rounded-lg bg-white px-2.5 py-1.5 text-charcoal/80"><strong>Tanggapan UMKM:</strong> {{ $dispute->seller_response }}</p>
                                    @endif
                                    @if ($dispute->admin_note)
                                        <p class="mt-1.5 rounded-lg bg-white px-2.5 py-1.5 text-forest"><strong>Keputusan Admin:</strong> {{ $dispute->admin_note }}</p>
                                    @endif
                                </div>
                            @endforeach

                            @if ($part->status !== 'cancelled')
                                <x-report-form :business="$part->business" :order="$order" :compact="true" />
                            @endif

                            @php $existingReview = $order->reviews->firstWhere('business_id', $part->business_id); @endphp
                            @if ($existingReview)
                                <div class="rounded-xl border border-line bg-ivory p-3">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <x-stars :rating="$existingReview->rating" class="h-3.5 w-3.5" />
                                        <span class="text-xs font-semibold text-forest">Ulasan Anda</span>
                                    </div>
                                    @if ($existingReview->comment)
                                        <p class="mt-1.5 text-xs leading-relaxed text-charcoal/75">{{ $existingReview->comment }}</p>
                                    @endif
                                    @if ($existingReview->photo_path)
                                        <img src="{{ Storage::disk('public')->url($existingReview->photo_path) }}" alt="Foto ulasan" class="mt-2 h-20 w-20 rounded-lg border border-line object-cover">
                                    @endif
                                    @if ($existingReview->seller_reply)
                                        <p class="mt-2 rounded-lg bg-white px-2.5 py-1.5 text-xs text-forest"><strong>Balasan {{ $part->business->name }}:</strong> {{ $existingReview->seller_reply }}</p>
                                    @endif
                                </div>
                            @elseif ($part->status === 'completed')
                                @php $partProduct = $order->items->where('business_id', $part->business_id)->first()?->product_id; @endphp
                                <div
                                    x-data="{ open: sessionStorage.getItem('ranaya_review_open_{{ $part->id }}') === '1' }"
                                    x-init="$watch('open', (val) => sessionStorage.setItem('ranaya_review_open_{{ $part->id }}', val ? '1' : '0'))"
                                    :data-keep-open-on-poll="open ? '1' : '0'"
                                >
                                    <button type="button" @click="open = !open" class="inline-flex items-center gap-1.5 text-xs font-semibold text-forest hover:underline"><x-icon name="star" class="h-3.5 w-3.5" /> Beri ulasan</button>
                                    <div x-cloak x-show="open" x-transition class="mt-2 rounded-xl border border-line bg-ivory p-4">
                                        <form method="POST" action="{{ route('reviews.store', $order) }}" enctype="multipart/form-data" @submit="sessionStorage.removeItem('ranaya_review_open_{{ $part->id }}')" class="space-y-3">
                                            @csrf
                                            <input type="hidden" name="business_id" value="{{ $part->business_id }}">
                                            @if ($partProduct)
                                                <input type="hidden" name="product_id" value="{{ $partProduct }}">
                                            @endif
                                            <div class="grid gap-3 sm:grid-cols-[8rem_1fr]">
                                                <div>
                                                    <label for="rating-{{ $part->business_id }}" class="label">Rating</label>
                                                    <select id="rating-{{ $part->business_id }}" name="rating" class="input" required>
                                                        <option value="">Pilih</option>
                                                        @for ($star = 5; $star >= 1; $star--)
                                                            <option value="{{ $star }}" @selected(old('rating') == $star)>{{ $star }} bintang</option>
                                                        @endfor
                                                    </select>
                                                </div>
                                                <div>
                                                    <label for="comment-{{ $part->business_id }}" class="label">Ulasan <span class="font-normal text-muted">(opsional)</span></label>
                                                    <input id="comment-{{ $part->business_id }}" name="comment" type="text" maxlength="500" value="{{ old('comment') }}" class="input" placeholder="Ceritakan pengalaman Anda.">
                                                </div>
                                            </div>
                                            <div>
                                                <label class="label">Foto ulasan <span class="font-normal text-muted">(opsional)</span></label>
                                                <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="input text-xs">
                                            </div>
                                            @error('rating')<p class="error-text">{{ $message }}</p>@enderror
                                            @error('comment')<p class="error-text">{{ $message }}</p>@enderror
                                            <button type="submit" class="btn-primary px-3.5 py-2 text-xs">Kirim ulasan</button>
                                        </form>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </section>
                @endforeach

                <section id="pembayaran" class="card reveal p-5">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 class="font-serif text-xl text-forest">Pembayaran</h2>
                        <x-badge :tone="$order->paymentStatusColor()">{{ $order->paymentStatusLabel() }}</x-badge>
                    </div>
                    <p class="mt-2 text-xs text-muted">Metode: {{ $order->paymentLabel() }}</p>

                    @if ($order->payment_method === 'sandbox')
                        @if ($order->isPaid())
                            <div class="mt-3 rounded-xl border border-forest/20 bg-sage/50 p-4 text-xs text-forest">
                                <p class="font-semibold">Pembayaran RANAYA Pay (Sandbox) berhasil</p>
                                <p class="mt-1">Kanal: {{ strtoupper((string) $order->sandbox_channel) }} · Ref: <span class="font-mono">{{ $order->sandbox_reference }}</span></p>
                                <p class="mt-1 text-muted">Pembayaran tercatat langsung ke UMKM mitra dan dilindungi oleh Pusat Refund &amp; Komplain RANAYA.</p>
                            </div>
                        @elseif ($order->status !== 'cancelled')
                            @if ($order->payment_deadline_at)
                                <div class="mt-3 flex items-start gap-2.5 rounded-xl border border-amber/30 bg-amber/10 px-3.5 py-2.5 text-xs text-amber-600">
                                    <x-icon name="clock" class="mt-0.5 h-4 w-4 shrink-0" />
                                    <div class="leading-relaxed">
                                        @if ($order->payment_deadline_at->isFuture())
                                            <p class="font-semibold text-charcoal">Batas waktu pembayaran</p>
                                            <p class="mt-0.5">Bayar sebelum {{ $order->payment_deadline_at->translatedFormat('d M Y, H:i') }} WIB · sisa <span data-countdown="{{ $order->payment_deadline_at->toIso8601String() }}" class="font-semibold tabular-nums">{{ $order->payment_deadline_at->diffForHumans(null, true) }}</span></p>
                                        @else
                                            <p class="font-semibold text-red-600">Batas waktu pembayaran sudah lewat.</p>
                                        @endif
                                    </div>
                                </div>
                            @endif

                            @if ($sandboxEnabled && ! $order->isPaymentDeadlinePassed())
                                <div class="mt-4 rounded-xl border border-amber/30 bg-amber/10 p-4">
                                    <p class="text-sm font-semibold text-forest">Selesaikan pembayaran melalui RANAYA Pay (Sandbox)</p>
                                    <p class="mt-1 text-xs text-muted">Pilih QRIS, Virtual Account, atau E-Wallet di halaman simulator.</p>
                                    <a href="{{ route('orders.sandbox', $order) }}" class="btn-primary mt-3 inline-flex px-4 py-2 text-xs">
                                        <x-icon name="credit-card" class="h-4 w-4" /> Bayar sekarang (Sandbox)
                                    </a>
                                </div>
                            @elseif (! $sandboxEnabled && ! $order->isPaid())
                                <p class="mt-3 text-xs leading-relaxed text-muted">Pembayaran RANAYA Pay (Sandbox) tidak tersedia di lingkungan ini. Silakan buat pesanan baru dengan metode transfer manual atau COD.</p>
                            @endif
                        @endif
                    @elseif ($order->payment_method === 'transfer')
                        <p class="mt-2 text-xs leading-relaxed text-muted">Pesanan ini dibayar per UMKM. Transfer sesuai nominal bagian masing-masing, lalu unggah bukti untuk bagian tersebut.</p>

                        @if ($order->payment_deadline_at && ! in_array($order->status, ['cancelled', 'completed'], true))
                            <div class="mt-3 flex items-start gap-2.5 rounded-xl border border-amber/30 bg-amber/10 px-3.5 py-2.5 text-xs text-amber-600">
                                <x-icon name="clock" class="mt-0.5 h-4 w-4 shrink-0" />
                                <div class="leading-relaxed">
                                    @if ($order->payment_deadline_at->isFuture())
                                        <p class="font-semibold text-charcoal">Batas waktu pembayaran transfer</p>
                                        <p class="mt-0.5">Bayar sebelum {{ $order->payment_deadline_at->translatedFormat('d M Y, H:i') }} WIB · sisa <span data-countdown="{{ $order->payment_deadline_at->toIso8601String() }}" class="font-semibold tabular-nums">{{ $order->payment_deadline_at->diffForHumans(null, true) }}</span></p>
                                        <p class="mt-0.5">Pesanan otomatis dibatalkan jika belum dibayar sampai batas waktu.</p>
                                    @else
                                        <p class="font-semibold text-red-600">Batas waktu pembayaran sudah lewat.</p>
                                        <p class="mt-0.5">Pesanan tidak dapat dibayar lagi dan akan otomatis dibatalkan.</p>
                                    @endif
                                </div>
                            </div>
                        @endif

                        @foreach ($order->orderBusinesses as $part)
                            @continue($part->status === 'cancelled')

                            <div class="mt-4 rounded-xl border border-line p-4">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <p class="text-sm font-semibold text-forest">{{ $part->business->name }}</p>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-sm font-semibold text-charcoal">{{ rupiah($order->payableSubtotalForPart($part)) }}</span>
                                        <x-badge :tone="$part->paymentStatusColor()">{{ $part->paymentStatusLabel() }}</x-badge>
                                    </div>
                                </div>

                                @php
                                    $snapProvider = $part->payment_provider ?? $part->business->payment_provider;
                                    $snapNumber = $part->payment_account_number ?? $part->business->payment_account_number;
                                    $snapHolder = $part->payment_account_holder ?? $part->business->payment_account_holder;
                                    $snapQris = $part->payment_qris_image ?? $part->business->payment_qris_image;
                                    $hasSnapDetails = filled($snapProvider) || filled($snapNumber) || filled($snapQris);
                                @endphp
                                @if ($hasSnapDetails)
                                    <dl class="mt-3 grid gap-1.5 rounded-lg bg-ivory px-3 py-2.5 text-xs">
                                        @if ($snapProvider)
                                            <div class="flex justify-between gap-3">
                                                <dt class="text-muted">Bank / e-wallet</dt>
                                                <dd class="font-medium text-charcoal">{{ $snapProvider }}</dd>
                                            </div>
                                        @endif
                                        @if ($snapNumber)
                                            <div class="flex justify-between gap-3">
                                                <dt class="text-muted">Nomor rekening</dt>
                                                <dd class="font-semibold text-charcoal">{{ $snapNumber }}</dd>
                                            </div>
                                        @endif
                                        @if ($snapHolder)
                                            <div class="flex justify-between gap-3">
                                                <dt class="text-muted">Nama pemilik</dt>
                                                <dd class="font-medium text-charcoal">{{ $snapHolder }}</dd>
                                            </div>
                                        @endif
                                    </dl>

                                    @if ($snapQris)
                                        <div class="mt-3">
                                            <p class="text-xs text-muted">QRIS {{ $part->business->name }}</p>
                                            <img src="{{ Storage::disk('public')->url($snapQris) }}" alt="QRIS {{ $part->business->name }}" class="mt-1.5 h-40 w-40 rounded-lg border border-line object-contain">
                                        </div>
                                    @else
                                        <p class="mt-3 rounded-lg bg-ivory px-3 py-2 text-xs leading-relaxed text-muted">UMKM ini belum mengunggah QRIS — silakan transfer ke rekening di atas.</p>
                                    @endif
                                @else
                                    <p class="mt-3 rounded-lg bg-amber/10 px-3 py-2 text-xs leading-relaxed text-amber-600">UMKM belum mengisi tujuan pembayaran. Hubungi UMKM melalui kontak di halaman tokonya.</p>
                                @endif

                                @if ($part->payment_status === 'rejected')
                                    <p class="mt-3 rounded-lg bg-red-50 px-3 py-2 text-xs leading-relaxed text-red-600">Bukti transfer sebelumnya ditolak UMKM. Silakan unggah ulang bukti yang benar.</p>
                                @endif

                                @if ($part->payment_proof)
                                    <a href="{{ route('orders.proof.show', [$order, $part]) }}" target="_blank" rel="noopener" class="btn-outline mt-3 inline-flex">
                                        <x-icon name="eye" class="h-4 w-4" /> Lihat bukti transfer
                                    </a>
                                @endif

                                @if (in_array($part->payment_status, ['unpaid', 'rejected'], true) && $order->payment_deadline_at && $order->payment_deadline_at->isPast())
                                    <p class="mt-3 rounded-lg bg-red-50 px-3 py-2 text-xs leading-relaxed text-red-600">Batas waktu pembayaran sudah lewat. Bukti transfer tidak dapat diunggah lagi.</p>
                                @elseif (in_array($part->payment_status, ['unpaid', 'rejected'], true))
                                    <form method="POST" action="{{ route('orders.proof', [$order, $part]) }}" enctype="multipart/form-data" class="mt-3 rounded-lg border border-line bg-ivory p-3.5">
                                        @csrf
                                        <label for="payment_proof-{{ $part->id }}" class="label">Unggah bukti transfer {{ $part->business->name }}</label>
                                        <input id="payment_proof-{{ $part->id }}" name="payment_proof" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" class="input file:mr-3 file:rounded-lg file:border-0 file:bg-forest file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-ivory">
                                        <p class="hint">JPG, PNG, WebP, atau PDF. Maksimal 4 MB.</p>
                                        @error('payment_proof')<p class="error-text">{{ $message }}</p>@enderror
                                        <button type="submit" class="btn-primary mt-3"><x-icon name="upload" class="h-4 w-4" /> Kirim bukti</button>
                                    </form>
                                @elseif ($part->payment_status === 'waiting_verification')
                                    <p class="mt-3 text-xs leading-relaxed text-amber-600">Bukti transfer sudah dikirim. Menunggu verifikasi {{ $part->business->name }}.</p>
                                @elseif ($part->payment_status === 'paid')
                                    <p class="mt-3 flex items-center gap-1.5 text-xs font-medium text-forest"><x-icon name="check-circle-2" class="h-3.5 w-3.5" /> Pembayaran bagian ini sudah dikonfirmasi UMKM.</p>
                                @endif
                            </div>
                        @endforeach
                    @elseif (! $order->isPaid())
                        <p class="mt-4 rounded-xl bg-amber/10 px-3.5 py-2.5 text-xs leading-relaxed text-amber-600">Bayar tunai saat pesanan diambil atau diantar. Status lunas ditandai UMKM setelah uang tunai diterima.</p>
                    @endif
                </section>
            </div>

            <aside class="space-y-4 lg:sticky lg:top-24 lg:self-start">
                <div class="card reveal p-5">
                    <h2 class="font-serif text-lg text-forest">Ringkasan</h2>
                    <dl class="mt-3 space-y-2 text-sm">
                        <div class="flex justify-between gap-3">
                            <dt class="text-muted">Subtotal produk aktif</dt>
                            <dd class="font-medium text-charcoal">{{ rupiah($activeSubtotal) }}</dd>
                        </div>
                        @if ($cancelledSubtotal > 0)
                            <div class="flex justify-between gap-3 text-xs text-red-600">
                                <dt>Bagian dibatalkan</dt>
                                <dd class="line-through">{{ rupiah($cancelledSubtotal) }}</dd>
                            </div>
                        @endif
                        @if ((float) $order->discount_amount > 0 && $order->status !== 'cancelled')
                            <div class="flex justify-between gap-3 text-forest">
                                <dt>Diskon ({{ $order->voucher_code }})</dt>
                                <dd class="font-medium">−{{ rupiah($order->discount_amount) }}</dd>
                            </div>
                        @endif
                        <div class="flex justify-between gap-3">
                            <dt class="text-muted">Ongkos kirim</dt>
                            <dd class="font-medium text-charcoal">{{ $order->shippingTotal() > 0 ? rupiah($order->shippingTotal()) : 'Gratis' }}</dd>
                        </div>
                        <div class="flex justify-between gap-3 border-t border-line pt-2">
                            <dt class="font-semibold text-charcoal">Total</dt>
                            <dd class="font-semibold text-forest">{{ rupiah($order->total) }}</dd>
                        </div>
                    </dl>
                </div>

                @if ($order->canBeCancelledByBuyer())
                    <div class="card p-5">
                        <h2 class="font-serif text-lg text-forest">Batalkan pesanan</h2>
                        <p class="mt-2 text-xs leading-relaxed text-muted">Pesanan masih menunggu dan belum ada pembayaran yang dikonfirmasi. Stok produk akan dikembalikan penuh.</p>
                        <x-confirm-action
                            :action="route('orders.cancel', $order)"
                            method="POST"
                            title="Batalkan pesanan ini?"
                            description="Semua bagian pesanan akan dibatalkan, stok produk dikembalikan, dan UMKM diberi tahu. Tindakan ini tidak dapat diurungkan."
                            confirm-label="Ya, batalkan pesanan"
                            cancel-label="Kembali"
                            tone="danger"
                            :block="true"
                            class="btn-danger mt-3 w-full"
                        >
                            <x-icon name="x-circle" class="h-4 w-4" /> Batalkan pesanan
                        </x-confirm-action>
                    </div>
                @endif

                @if ($order->status === 'completed' && $order->source === 'catalog')
                    <div class="card p-5">
                        <h2 class="font-serif text-lg text-forest">Pesan ulang cepat</h2>
                        <p class="mt-1 text-xs leading-relaxed text-muted">Masukkan kembali item yang masih tersedia dari pesanan ini ke keranjang.</p>
                        <form method="POST" action="{{ route('orders.reorder', $order) }}" class="mt-3">
                            @csrf
                            <button type="submit" class="btn-outline w-full text-xs">
                                <x-icon name="rotate-ccw" class="h-4 w-4" /> Beli lagi
                            </button>
                        </form>
                    </div>
                @endif

                <div class="card p-5">
                    <h2 class="font-serif text-lg text-forest">Pengiriman</h2>
                    <p class="mt-2 text-sm font-medium text-charcoal">{{ $order->deliveryLabel() }}</p>
                    @if ($order->shipping_address)
                        <p class="mt-1 text-xs leading-relaxed text-muted">{{ $order->shipping_address }}</p>
                    @endif
                    @if ($order->deadline)
                        <p class="mt-3 flex items-center gap-1.5 text-xs text-charcoal/75"><x-icon name="calendar" class="h-3.5 w-3.5" /> Target selesai {{ $order->deadline->translatedFormat('d M Y') }}</p>
                    @endif
                </div>

                <div class="card p-5">
                    <h2 class="font-serif text-lg text-forest">Penerima</h2>
                    <p class="mt-2 text-sm font-medium text-charcoal">{{ $order->customer->name }}</p>
                    <p class="mt-0.5 text-xs text-muted">{{ $order->customer->email }}</p>
                    @if ($order->customer->phone)
                        <p class="mt-0.5 text-xs text-muted">{{ $order->customer->phone }}</p>
                    @endif
                    @if ($order->notes)
                        <p class="mt-3 rounded-lg bg-ivory px-3 py-2 text-xs leading-relaxed text-charcoal/75">{{ $order->notes }}</p>
                    @endif
                </div>
            </aside>
        </div>
    </div>
@endsection
