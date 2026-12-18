@extends('layouts.dashboard')

@section('title', 'Pesanan '.$order->code)
@section('heading', 'Detail pesanan')
@section('subheading', $order->code.' · '.$order->created_at->translatedFormat('d M Y, H:i'))

@section('actions')
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('umkm.orders.packing-slip', $order) }}" class="btn-outline"><x-icon name="download" class="h-4 w-4" /> Label kirim PDF</a>
        <a href="{{ route('umkm.orders.index') }}" class="btn-outline"><x-icon name="arrow-left" class="h-4 w-4" /> Kembali</a>
    </div>
@endsection

@section('content')
    @php
        $isPickup = $order->delivery_method === 'pickup';
        $steps = [
            ['key' => 'pending', 'label' => 'Menunggu'],
            ['key' => 'processing', 'label' => 'Diproses'],
            ['key' => 'shipped', 'label' => $isPickup ? 'Siap diambil' : 'Dikirim'],
            ['key' => 'completed', 'label' => 'Selesai'],
        ];
        $currentIndex = collect($steps)->search(fn ($step) => $step['key'] === $part->status);
        $progress = $currentIndex === false ? 0 : $currentIndex / max(1, count($steps) - 1);
        $transitions = [
            'pending' => [['status' => 'processing', 'label' => 'Proses pesanan', 'style' => 'btn-primary px-3.5 py-2 text-xs'], ['status' => 'cancelled', 'label' => 'Batalkan', 'style' => 'btn-danger px-3.5 py-2 text-xs']],
            'processing' => [['status' => 'shipped', 'label' => $isPickup ? 'Tandai siap diambil' : 'Tandai dikirim', 'style' => 'btn-primary px-3.5 py-2 text-xs'], ['status' => 'cancelled', 'label' => 'Batalkan', 'style' => 'btn-danger px-3.5 py-2 text-xs']],
            'shipped' => [['status' => 'completed', 'label' => 'Selesaikan pesanan', 'style' => 'btn-primary px-3.5 py-2 text-xs']],
        ];
        $paymentBlocksProcessing = in_array($order->payment_method, ['transfer', 'sandbox'], true) && $part->payment_status !== 'paid';
        $businessHasRefundPart = $order->orderBusinesses->where('business_id', $business->id)->where('status', 'cancelled')->isNotEmpty()
            || $disputes->where('status', 'resolved_refund')->isNotEmpty();
    @endphp

    <div class="grid gap-6 xl:grid-cols-[1fr_21rem]">
        <div class="space-y-5">
            <section class="dash-panel reveal p-6">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="font-serif text-xl text-forest">Status bagian Anda</h2>
                    <x-badge :tone="match ($part->status) { 'completed' => 'forest', 'shipped' => 'sage', 'cancelled' => 'red', 'processing' => 'amber', default => 'neutral' }">{{ $part->status === 'shipped' && $isPickup ? 'Siap diambil' : $part->statusLabel() }}</x-badge>
                </div>

                @if ($part->status !== 'cancelled')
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

                @if (isset($transitions[$part->status]))
                    <div class="mt-5 space-y-3 border-t border-line pt-4">
                        <div class="flex flex-wrap gap-2">
                            @foreach ($transitions[$part->status] as $transition)
                                @if ($transition['status'] === 'processing' && $paymentBlocksProcessing)
                                    <button type="button" disabled aria-disabled="true" title="Pembayaran bagian ini belum terkonfirmasi. Konfirmasi pembayaran dulu sebelum memproses." class="{{ $transition['style'] }} cursor-not-allowed opacity-50">
                                        {{ $transition['label'] }}
                                    </button>
                                @elseif ($transition['status'] === 'cancelled')
                                    <x-confirm-action
                                        :action="route('umkm.orders.status', $order)"
                                        method="PATCH"
                                        title="Batalkan bagian pesanan ini?"
                                        description="Bagian pesanan ini akan dibatalkan dan stok produk dikembalikan. Customer dan bagian UMKM lain diberi tahu."
                                        confirm-label="Ya, batalkan bagian"
                                        cancel-label="Kembali"
                                        tone="danger"
                                        class="{{ $transition['style'] }}"
                                    >
                                        <x-slot:fields><input type="hidden" name="status" value="cancelled"></x-slot:fields>
                                        {{ $transition['label'] }}
                                    </x-confirm-action>
                                @elseif ($transition['status'] === 'shipped')
                                    <form method="POST" action="{{ route('umkm.orders.status', $order) }}" class="w-full space-y-3 rounded-xl border border-line bg-ivory p-4">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="status" value="shipped">
                                        @if (! $isPickup)
                                            <div class="grid gap-3 sm:grid-cols-2">
                                                <div>
                                                    <label class="label">Kurir / pengantar <span class="font-normal text-muted">(opsional)</span></label>
                                                    <input type="text" name="courier_name" class="input bg-white text-xs" placeholder="Kurir UMKM / JNE / GoSend">
                                                </div>
                                                <div>
                                                    <label class="label">Nomor resi <span class="font-normal text-muted">(opsional)</span></label>
                                                    <input type="text" name="tracking_number" class="input bg-white text-xs" placeholder="Contoh: RNY-KRM-001">
                                                </div>
                                            </div>
                                        @endif
                                        <input type="text" name="delivery_notes" class="input bg-white text-xs" placeholder="{{ $isPickup ? 'Catatan pengambilan di toko (opsional, mis. loket/jam buka)' : 'Catatan pengiriman (opsional)' }}">
                                        <button type="submit" class="{{ $transition['style'] }}">{{ $transition['label'] }}</button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('umkm.orders.status', $order) }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="status" value="{{ $transition['status'] }}">
                                        <button type="submit" class="{{ $transition['style'] }}">{{ $transition['label'] }}</button>
                                    </form>
                                @endif
                            @endforeach

                            @foreach ($disputes as $dispute)
                                <div class="rounded-xl border border-amber-200 bg-white p-3 text-xs">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="font-semibold text-charcoal">{{ $dispute->reasonLabel() }} · Solusi: {{ $dispute->resolution_type === 'refund' ? 'Refund' : 'Ganti barang' }}</span>
                                        <x-badge :tone="$dispute->statusColor()">{{ $dispute->statusLabel() }}</x-badge>
                                    </div>
                                    <p class="mt-1.5 text-charcoal/80">{{ $dispute->description }}</p>
                                    @if ($dispute->status === \App\Models\OrderDispute::STATUS_RESOLVED_REFUND && $dispute->reason !== 'barang_rusak')
                                        @if ($dispute->return_received_at === null)
                                            <form method="POST" action="{{ route('umkm.orders.disputes.return-received', [$order, $dispute]) }}" class="mt-2">
                                                @csrf
                                                <button type="submit" class="btn-outline px-3 py-1.5 text-xs">Tandai Barang Retur Diterima &amp; Kembalikan Stok</button>
                                            </form>
                                        @else
                                            <p class="mt-2 text-forest">Barang retur diterima kembali ({{ $dispute->return_received_at->translatedFormat('d M Y, H:i') }}) — stok telah dikembalikan.</p>
                                        @endif
                                    @endif
                                </div>
                            @endforeach

                            @if ((float) $part->refund_due > 0 && $part->refund_status === \App\Models\Order::REFUND_PENDING)
                                <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-xs text-red-800">
                                    <p class="font-bold">Kewajiban Pengembalian Dana Bagian Anda: {{ rupiah($part->refund_due) }}</p>
                                    <p class="mt-1 leading-relaxed">Karena pembayaran langsung masuk ke toko Anda, silakan transfer pengembalian dana ke rekening/e-wallet tujuan customer lalu catat nomor referensinya di bawah.</p>
                                    <form method="POST" action="{{ route('umkm.orders.refunded', $order) }}" class="mt-3 flex flex-wrap gap-2">
                                        @csrf
                                        @method('PATCH')
                                        <input type="text" name="refund_reference" class="input flex-1 bg-white py-1.5 text-xs" placeholder="Nomor referensi / catatan transfer (opsional)">
                                        <button type="submit" class="btn-primary shrink-0 px-3.5 py-2 text-xs">Tandai Refund Bagian Ini Selesai</button>
                                    </form>
                                </div>
                            @elseif ((float) $part->refunded_amount > 0 && $part->refund_status === \App\Models\Order::REFUND_REFUNDED)
                                <div class="rounded-xl border border-forest/20 bg-sage/40 p-3 text-xs text-forest">
                                    <strong>Refund bagian Anda {{ rupiah($part->refunded_amount) }} selesai ditransfer</strong>
                                    @if ($part->refund_reference)
                                        (Ref: <span class="font-mono">{{ $part->refund_reference }}</span>)
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                @endif

                @if ($part->status === 'pending' && $paymentBlocksProcessing)
                    <p class="mt-3 rounded-xl bg-amber/10 px-3.5 py-2.5 text-xs leading-relaxed text-amber-600">
                        @if ($order->payment_method === 'sandbox')
                            Pembayaran bagian ini belum terkonfirmasi. Menunggu customer menyelesaikan pembayaran lewat RANAYA Pay (Sandbox).
                        @else
                            Pembayaran bagian ini belum terkonfirmasi. Konfirmasi pembayaran dulu sebelum memproses.
                        @endif
                    </p>
                @endif

                @if ($order->orderBusinesses->count() > 1)
                    <p class="mt-4 rounded-xl bg-ivory px-3.5 py-2.5 text-xs leading-relaxed text-muted">
                        Ini pesanan gabungan dari {{ $order->orderBusinesses->count() }} UMKM. Anda hanya memenuhi dan memperbarui bagian usaha Anda; customer membayar dan mengunggah bukti per UMKM.
                    </p>
                @endif
            </section>

            @if (! $isPickup && in_array($part->status, ['processing', 'shipped'], true))
                <section class="card reveal border-forest/25 bg-gradient-to-br from-white to-sage/20 p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <p class="eyebrow">Pelacakan Pengantaran Langsung</p>
                            <h2 class="mt-0.5 font-serif text-xl text-forest">Update posisi pengantaran untuk pembeli</h2>
                        </div>
                        @if ($part->tracking_updated_at)
                            <span class="rounded-full bg-forest/10 px-3 py-1 text-[11px] font-semibold text-forest">
                                Update terakhir {{ $part->tracking_updated_at->diffForHumans() }}
                            </span>
                        @endif
                    </div>

                    @if ($part->tracking_location)
                        <div class="mt-3 rounded-xl border border-line bg-white px-4 py-3 text-xs">
                            <span class="font-semibold text-forest">{{ $part->trackingStageLabel() }}</span>
                            <span class="text-muted"> · Lokasi terkini: </span>
                            <span class="font-semibold text-charcoal">{{ $part->tracking_location }}</span>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('umkm.orders.tracking', $order) }}" class="mt-4 space-y-3">
                        @csrf
                        @method('PATCH')
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="label">Tahap pengantaran</label>
                                <select name="tracking_stage" class="input bg-white text-xs" required>
                                    @foreach (\App\Models\OrderBusiness::TRACKING_STAGES as $stageKey => $stageLabel)
                                        <option value="{{ $stageKey }}" @selected(old('tracking_stage', $part->tracking_stage ?: 'in_transit') === $stageKey)>{{ $stageLabel }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="label">Lokasi / titik pengantaran saat ini</label>
                                <input type="text" name="tracking_location" value="{{ old('tracking_location', $part->tracking_location) }}" class="input bg-white text-xs" placeholder="Mis. Jl. Malioboro / Gerbang Perumahan Asri" required>
                            </div>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="label">Kurir / nama pengantar <span class="font-normal text-muted">(opsional)</span></label>
                                <input type="text" name="courier_name" value="{{ old('courier_name', $part->courier_name) }}" class="input bg-white text-xs" placeholder="Mis. Kurir Toko / Pak Budi">
                            </div>
                            <div>
                                <label class="label">Nomor resi / HP kurir <span class="font-normal text-muted">(opsional)</span></label>
                                <input type="text" name="tracking_number" value="{{ old('tracking_number', $part->tracking_number) }}" class="input bg-white text-xs" placeholder="Mis. RNY-KRM-001 / 0812...">
                            </div>
                        </div>
                        <div>
                            <label class="label">Catatan rute / estimasi tiba <span class="font-normal text-muted">(opsional)</span></label>
                            <input type="text" name="delivery_notes" value="{{ old('delivery_notes') }}" class="input bg-white text-xs" placeholder="Mis. Estimasi tiba 15 menit lagi">
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                            <p class="text-[11px] text-muted">Pembaruan ini langsung muncul secara realtime di halaman pesanan customer.</p>
                            <button type="submit" class="btn-primary px-4 py-2 text-xs">
                                <x-icon name="map-pin" class="h-3.5 w-3.5" /> Kirim update lokasi
                            </button>
                        </div>
                    </form>

                    @if (! empty($part->tracking_history))
                        <div class="mt-4 border-t border-line pt-3">
                            <p class="text-xs font-semibold text-muted">Riwayat titik pengantaran:</p>
                            <ul class="mt-2 space-y-1.5 text-xs">
                                @foreach (array_reverse($part->tracking_history) as $entry)
                                    <li class="flex items-start justify-between gap-2 rounded-lg bg-white/80 px-3 py-1.5">
                                        <div>
                                            <span class="font-semibold text-forest">{{ $entry['label'] ?? '' }}</span>
                                            <span class="text-charcoal"> — {{ $entry['location'] ?? '' }}</span>
                                            @if (! empty($entry['note']))
                                                <span class="text-muted"> ({{ $entry['note'] }})</span>
                                            @endif
                                        </div>
                                        <span class="shrink-0 text-[11px] text-muted">{{ $entry['time_label'] ?? '' }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </section>
            @endif

            <section class="dash-panel reveal overflow-hidden">
                <div class="dash-header-bar">
                    <h2 class="font-serif text-xl text-forest">Item bagian Anda</h2>
                    <span class="badge-forest">{{ $businessItems->sum('quantity') }} item</span>
                </div>
                <ul class="divide-y divide-line/70">
                    @foreach ($businessItems as $item)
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
                @php
                    $partGrossItems = (float) $businessItems->sum('subtotal');
                    $partDiscount = $order->discountForPart($part);
                    $partPayable = $order->payableSubtotalForPart($part);
                    $partFeePercent = (float) ($part->platform_fee_percent ?? 5);
                @endphp
                <div class="border-t border-line px-5 py-4">
                    <dl class="space-y-1.5 text-sm">
                        <div class="flex justify-between gap-3">
                            <dt class="text-muted">Subtotal produk</dt>
                            <dd class="font-medium text-charcoal">{{ rupiah($partGrossItems) }}</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-muted">Ongkos kirim</dt>
                            <dd class="font-medium text-charcoal">{{ $part->shipping_fee > 0 ? rupiah($part->shipping_fee) : 'Gratis' }}</dd>
                        </div>
                        @if ($partDiscount > 0)
                            <div class="flex justify-between gap-3 text-xs text-amber-700">
                                <dt>Potongan voucher ({{ $order->voucher_code }})</dt>
                                <dd>−{{ rupiah($partDiscount) }}</dd>
                            </div>
                        @endif
                        <div class="flex justify-between gap-3 border-t border-line/70 pt-2 text-xs">
                            <dt class="font-medium text-charcoal">Dibayar customer ke toko</dt>
                            <dd class="font-semibold text-charcoal">{{ rupiah($partPayable) }}</dd>
                        </div>
                        <div class="flex justify-between gap-3 text-xs text-muted">
                            <dt>Estimasi biaya layanan platform ({{ number_format($partFeePercent, 1, ',', '.') }}%)</dt>
                            <dd>−{{ rupiah($part->platform_fee) }}</dd>
                        </div>
                    </dl>
                    <div class="mt-3 flex items-center justify-between border-t border-line/70 pt-3 text-sm">
                        <span class="font-semibold text-charcoal">Hak bersih UMKM</span>
                        <span class="font-serif text-xl text-forest">{{ rupiah($part->seller_net_amount ?: max(0, $partPayable - (float) $part->platform_fee)) }}</span>
                    </div>
                </div>
            </section>

            @if ($disputes->isNotEmpty())
                <section class="card p-5">
                    <h2 class="font-serif text-xl text-forest">Komplain customer</h2>
                    <div class="mt-4 space-y-3">
                        @foreach ($disputes as $dispute)
                            <div class="rounded-xl border border-amber/40 bg-amber/10 p-4 text-xs">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-semibold text-charcoal">{{ $dispute->reasonLabel() }}</span>
                                    <x-badge :tone="$dispute->statusColor()">{{ $dispute->statusLabel() }}</x-badge>
                                </div>
                                <p class="mt-1.5 text-charcoal/80">{{ $dispute->description }}</p>
                                @if ($dispute->hasRefundDestination())
                                    <p class="mt-2 rounded-lg border border-forest/20 bg-white px-3 py-2 text-xs text-forest">
                                        <strong>Tujuan Refund Customer:</strong> {{ $dispute->refund_provider }} · <span class="font-mono font-bold">{{ $dispute->refund_account_number }}</span> (a.n. {{ $dispute->refund_account_holder }}) · {{ rupiah($dispute->refund_amount ?? $order->payableSubtotalForPart($part)) }}
                                    </p>
                                @endif
                                @if ($dispute->evidence_path)
                                    <img src="{{ route('disputes.evidence', $dispute) }}" alt="Bukti komplain" class="mt-2 h-24 w-24 rounded-lg border border-line object-cover">
                                @endif
                                @if ($dispute->seller_response)
                                    <p class="mt-2 rounded-lg bg-white p-2.5 text-charcoal/80"><strong>Tanggapan Anda:</strong> {{ $dispute->seller_response }}</p>
                                @elseif ($dispute->isOpen())
                                    <form method="POST" action="{{ route('umkm.orders.disputes.respond', [$order, $dispute]) }}" class="mt-3 space-y-2">
                                        @csrf
                                        <textarea name="seller_response" rows="2" class="input bg-white text-xs" placeholder="Berikan tanggapan atau solusi ke customer" required></textarea>
                                        <button type="submit" class="btn-primary px-3 py-1.5 text-xs">Kirim tanggapan</button>
                                    </form>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>

        <aside class="space-y-4">
            <div class="card p-5">
                <h2 class="font-serif text-lg text-forest">Customer</h2>
                <p class="mt-2 text-sm font-medium text-charcoal">{{ $order->customer->name }}</p>
                <p class="mt-0.5 text-xs text-muted">{{ $order->customer->email }}</p>
                @if ($order->customer->phone)
                    <p class="mt-0.5 text-xs text-muted">{{ $order->customer->phone }}</p>
                @endif
            </div>

            <div class="card p-5">
                <h2 class="font-serif text-lg text-forest">Pengiriman</h2>
                <p class="mt-2 text-sm font-medium text-charcoal">{{ $order->deliveryLabel() }}</p>
                @if ($order->shipping_address)
                    <p class="mt-1 text-xs leading-relaxed text-muted">{{ $order->shipping_address }}</p>
                @endif
                @if ($part->courier_name || $part->tracking_number)
                    <p class="mt-2 text-xs text-charcoal/80">{{ $part->courier_name }} {{ $part->tracking_number ? '· '.$part->tracking_number : '' }}</p>
                @endif
                @if ($order->deadline)
                    <p class="mt-3 flex items-center gap-1.5 text-xs text-charcoal/75"><x-icon name="calendar" class="h-3.5 w-3.5" /> Target selesai {{ $order->deadline->translatedFormat('d M Y') }}</p>
                @endif
                @if ($order->notes)
                    <p class="mt-3 rounded-lg bg-ivory px-3 py-2 text-xs leading-relaxed text-charcoal/75">{{ $order->notes }}</p>
                @endif
            </div>

            <div class="card p-5">
                <h2 class="font-serif text-lg text-forest">Pembayaran bagian Anda</h2>
                <p class="mt-2 text-sm font-medium text-charcoal">{{ $order->paymentLabel() }} · {{ rupiah($order->payableSubtotalForPart($part)) }}</p>
                <x-badge :tone="$part->paymentStatusColor()" class="mt-2">{{ $part->paymentStatusLabel() }}</x-badge>
                @if ($order->payment_method === 'sandbox' && $part->payment_status === 'paid')
                    <p class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
                        <strong>Pembayaran demo/sandbox — bukan dana asli.</strong> Transaksi ini hanya simulasi pengujian dan tidak masuk ke statistik pendapatan nyata.
                    </p>
                @endif
                @if ($order->payment_method === 'transfer' && $order->payment_deadline_at && $part->status === 'pending' && ! in_array($part->payment_status, ['paid', 'waiting_verification'], true))
                    <p class="mt-3 rounded-lg bg-amber/10 px-3 py-2 text-xs leading-relaxed text-amber-600">
                        @if ($order->payment_deadline_at->isFuture())
                            Batas pembayaran: {{ $order->payment_deadline_at->translatedFormat('d M Y, H:i') }} WIB · sisa
                            <span data-countdown="{{ $order->payment_deadline_at->toIso8601String() }}" class="font-semibold tabular-nums">{{ $order->payment_deadline_at->diffForHumans(null, true) }}</span>
                        @else
                            Batas pembayaran sudah lewat. Pesanan akan otomatis dibatalkan.
                        @endif
                    </p>
                @endif
                @if ($part->payment_proof)
                    <a href="{{ route('orders.proof.show', [$order, $part]) }}" target="_blank" rel="noopener" class="btn-outline mt-3 w-full"><x-icon name="eye" class="h-4 w-4" /> Lihat bukti transfer</a>
                @endif
                @if ($order->payment_method === 'transfer' && $part->payment_status === 'waiting_verification')
                    <div class="mt-3 flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('umkm.orders.payment.confirm', $order) }}">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="btn-primary px-3.5 py-2 text-xs"><x-icon name="check" class="h-3.5 w-3.5" /> Konfirmasi pembayaran</button>
                        </form>
                        <x-confirm-action
                            :action="route('umkm.orders.payment.reject', $order)"
                            method="PATCH"
                            title="Tolak bukti transfer ini?"
                            description="Bukti transfer bagian ini akan dihapus dan customer harus mengunggah ulang bukti yang benar."
                            confirm-label="Ya, tolak bukti"
                            cancel-label="Kembali"
                            tone="danger"
                            class="btn-danger px-3.5 py-2 text-xs"
                        >
                            <x-icon name="x" class="h-3.5 w-3.5" /> Tolak bukti
                        </x-confirm-action>
                    </div>
                @endif
                @if ($order->payment_method === 'cod' && $part->status === 'completed' && $part->payment_status !== 'paid')
                    <form method="POST" action="{{ route('umkm.orders.payment.cod', $order) }}" class="mt-3">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="btn-primary w-full px-3.5 py-2 text-xs"><x-icon name="banknote" class="h-4 w-4" /> Uang tunai diterima</button>
                    </form>
                @endif
                <p class="mt-3 text-xs leading-relaxed text-muted">
                    @if ($order->payment_method === 'transfer')
                        Customer mengunggah bukti transfer untuk bagian tiap UMKM. Konfirmasi setelah dana bagian Anda diterima.
                    @elseif ($order->payment_method === 'sandbox')
                        Pembayaran langsung ke toko Anda via RANAYA Pay (Sandbox) dan tercatat dengan potongan komisi platform.
                    @else
                        Setelah barang selesai diantar/diambil, klik "Uang tunai diterima" untuk menandai pembayaran COD lunas.
                    @endif
                </p>
            </div>
        </aside>
    </div>
@endsection
