@extends('layouts.dashboard')

@section('title', 'Pesanan '.$order->code)
@section('heading', 'Detail transaksi')
@section('subheading', $order->code.' · '.$order->created_at->translatedFormat('d M Y, H:i'))

@section('actions')
    <a href="{{ route('admin.orders.index') }}" class="btn-outline"><x-icon name="arrow-left" class="h-4 w-4" /> Kembali</a>
@endsection

@section('content')
    <div class="grid gap-6 xl:grid-cols-[1fr_21rem]">
        <div class="space-y-5">
            <section class="dash-panel p-6">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="font-serif text-xl text-forest">Status pesanan</h2>
                    <x-badge :tone="$order->statusColor()">{{ $order->statusLabel() }}</x-badge>
                </div>
                <dl class="mt-4 grid grid-cols-2 gap-4 text-sm sm:grid-cols-4">
                    <div>
                        <dt class="text-xs text-muted">Sumber</dt>
                        <dd class="mt-1 font-medium text-charcoal">{{ $order->source === 'demand' ? 'Permintaan' : 'Katalog' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted">Pembayaran</dt>
                        <dd class="mt-1 font-medium text-charcoal">{{ $order->paymentLabel() }} · {{ $order->paymentStatusLabel() }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted">Pengiriman</dt>
                        <dd class="mt-1 font-medium text-charcoal">{{ $order->deliveryLabel() }}</dd>
                    </div>
                    <div>
                        {{-- FR-41b: pesanan batal menampilkan total sebelum batal. --}}
                        <dt class="text-xs text-muted">{{ $order->status === 'cancelled' ? 'Total sebelum dibatalkan' : 'Total' }}</dt>
                        <dd class="mt-1 font-semibold text-forest">{{ rupiah($order->displayTotal()) }}</dd>
                    </div>
                </dl>

                @if ($order->demandRequest)
                    <p class="mt-4 rounded-xl bg-ivory px-3.5 py-2.5 text-xs leading-relaxed text-muted">Dari permintaan <span class="font-semibold text-charcoal">{{ $order->demandRequest->title }}</span> · {{ compact_number($order->demandRequest->quantity) }} unit.</p>
                @endif

                @if ((float) $order->refund_due > 0)
                    @php $refundDestDispute = $order->disputes->first(fn ($d) => $d->hasRefundDestination()); @endphp
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs text-red-700">
                        <div>
                            <p class="font-semibold">Perlu dikembalikan ke customer: {{ rupiah($order->refund_due) }}</p>
                            <p class="mt-0.5">Status refund: {{ $order->refundStatusLabel() }}</p>
                            @if ($refundDestDispute)
                                <p class="mt-1 font-medium text-charcoal">
                                    Tujuan transfer: <strong>{{ $refundDestDispute->refund_provider }}</strong> · <span class="font-mono font-bold">{{ $refundDestDispute->refund_account_number }}</span> (a.n. {{ $refundDestDispute->refund_account_holder }})
                                </p>
                            @endif
                        </div>
                        @foreach ($order->orderBusinesses->where('refund_status', \App\Models\Order::REFUND_PENDING)->where('refund_due', '>', 0) as $pendingPart)
                            <form method="POST" action="{{ route('admin.orders.refunded', $order) }}" class="mt-2 flex flex-wrap items-center gap-2">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="order_business_id" value="{{ $pendingPart->id }}">
                                <span class="text-xs font-medium text-charcoal">{{ $pendingPart->business->name }} ({{ rupiah($pendingPart->refund_due) }})</span>
                                <input type="text" name="refund_reference" class="input bg-white py-1.5 text-xs" placeholder="No. ref / bukti transfer (opsional)">
                                <button type="submit" class="btn-primary px-3 py-1.5 text-xs">Tandai bagian ini dikembalikan</button>
                            </form>
                        @endforeach
                        @if ($order->refund_status === 'refunded' && $order->refund_reference)
                            <span class="rounded-full bg-white px-2.5 py-1 font-mono text-[11px] font-semibold text-forest">Ref: {{ $order->refund_reference }}</span>
                        @endif
                    </div>
                @endif
            </section>

            @foreach ($order->orderBusinesses as $part)
                <section class="card overflow-hidden">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-5 py-4">
                        <p class="flex items-center gap-2 text-sm font-semibold text-forest"><x-icon name="store" class="h-4 w-4" /> {{ $part->business->name }}</p>
                        <div class="flex flex-wrap items-center gap-2">
                            <x-badge :tone="$part->paymentStatusColor()">{{ $part->paymentStatusLabel() }}</x-badge>
                            <x-badge :tone="match ($part->status) { 'completed' => 'forest', 'shipped' => 'sage', 'cancelled' => 'red', 'processing' => 'amber', default => 'neutral' }">{{ $part->statusLabel() }}</x-badge>
                        </div>
                    </div>
                    <ul class="divide-y divide-line/70">
                        @foreach ($order->items->where('business_id', $part->business_id) as $item)
                            <li class="flex items-center justify-between gap-3 px-5 py-3.5 text-sm">
                                <span class="text-charcoal/80">{{ $item->name }} <span class="text-muted">× {{ $item->quantity }}</span></span>
                                <span class="font-medium text-charcoal">{{ rupiah($item->subtotal) }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <div class="border-t border-line/70 px-5 py-3">
                        <dl class="space-y-1.5 text-sm">
                            <div class="flex justify-between gap-3">
                                <dt class="text-muted">Subtotal produk</dt>
                                <dd class="font-medium text-charcoal">{{ rupiah($order->items->where('business_id', $part->business_id)->sum('subtotal')) }}</dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt class="text-muted">Ongkos kirim</dt>
                                <dd class="font-medium text-charcoal">{{ $part->shipping_fee > 0 ? rupiah($part->shipping_fee) : 'Gratis' }}</dd>
                            </div>
                            @if ((float) $part->platform_fee > 0)
                                <div class="flex justify-between gap-3 text-xs text-muted">
                                    <dt>Potongan komisi platform ({{ number_format(app(\App\Services\InsightService::class)->partFeePercent($part), 1, ',', '.') }}%)</dt>
                                    <dd>−{{ rupiah($part->platform_fee) }}</dd>
                                </div>
                                <div class="flex justify-between gap-3 text-xs text-forest">
                                    <dt>Hak bersih UMKM ({{ $part->escrowStatusLabel() }})</dt>
                                    <dd class="font-semibold">{{ rupiah($part->seller_net_amount) }}</dd>
                                </div>
                            @endif
                            @if ($order->discountForPart($part) > 0)
                                <div class="flex justify-between gap-3 text-xs text-amber-700">
                                    <dt>Diskon voucher ({{ $order->voucher_code }})</dt>
                                    <dd>−{{ rupiah($order->discountForPart($part)) }}</dd>
                                </div>
                            @endif
                            <div class="flex justify-between gap-3 border-t border-line/70 pt-1.5">
                                <dt class="font-semibold text-charcoal">Dibayar customer untuk bagian ini</dt>
                                <dd class="font-semibold text-forest">{{ rupiah($order->payableSubtotalForPart($part)) }}</dd>
                            </div>
                        </dl>
                    </div>
                    @if ($part->tracking_location || ! empty($part->tracking_history))
                        <div class="border-t border-line/70 bg-ivory/60 px-5 py-3 text-xs">
                            <p class="font-semibold text-forest">Tracking Pengantaran: {{ $part->trackingStageLabel() }}</p>
                            @if ($part->tracking_location)
                                <p class="mt-0.5 text-charcoal">Lokasi terakhir: <strong>{{ $part->tracking_location }}</strong> ({{ $part->courier_name ?: 'Kurir UMKM' }})</p>
                            @endif
                        </div>
                    @endif
                    @if ($part->payment_proof)
                        <div class="border-t border-line/70 px-5 py-3">
                            <a href="{{ route('orders.proof.show', [$order, $part]) }}" target="_blank" rel="noopener" class="btn-outline"><x-icon name="eye" class="h-4 w-4" /> Lihat bukti transfer {{ $part->business->name }}</a>
                        </div>
                    @endif
                    {{-- FR-38 0b: status sengketa & kewajiban refund per bagian --}}
                    @php $partDisputes = $order->disputes->where('order_business_id', $part->id); @endphp
                    @if ($partDisputes->isNotEmpty() || (float) $part->refund_due > 0 || (float) $part->refunded_amount > 0)
                        <div class="border-t border-line/70 bg-amber/5 px-5 py-3 text-xs">
                            <p class="font-semibold text-forest">Sengketa &amp; refund bagian ini</p>
                            @foreach ($partDisputes as $dispute)
                                <div class="mt-2 flex flex-wrap items-center gap-2">
                                    <span class="text-charcoal/85">{{ $dispute->reasonLabel() }}</span>
                                    <x-badge :tone="$dispute->statusColor()">{{ $dispute->statusLabel() }}</x-badge>
                                    @if ($dispute->refund_amount)
                                        <span class="text-muted">Nominal refund: {{ rupiah($dispute->refund_amount) }}</span>
                                    @endif
                                    @if ($dispute->isOpen())
                                        <a href="{{ route('admin.disputes.index', ['q' => $order->code, 'status' => 'open']) }}" class="font-semibold text-amber-700 hover:underline">Putuskan di Sengketa &amp; Refund</a>
                                    @endif
                                </div>
                            @endforeach
                            @if ((float) $part->refund_due > 0 && $part->refund_status === \App\Models\Order::REFUND_PENDING)
                                <p class="mt-2 font-medium text-red-600">Menunggu refund dari {{ $part->business->name }}: {{ rupiah($part->refund_due) }}</p>
                            @elseif ((float) $part->refunded_amount > 0 && $part->refund_status === \App\Models\Order::REFUND_REFUNDED)
                                <p class="mt-2 font-medium text-forest">Refund selesai: {{ rupiah($part->refunded_amount) }}@if ($part->refund_reference) (Ref: <span class="font-mono">{{ $part->refund_reference }}</span>)@endif</p>
                            @endif
                        </div>
                    @endif
                </section>
            @endforeach
        </div>

        <aside class="space-y-4">
            @php
                $cancelledBusinessIds = $order->orderBusinesses->where('status', 'cancelled')->pluck('business_id');
                $activeSubtotal = (float) $order->items->whereNotIn('business_id', $cancelledBusinessIds)->sum('subtotal');
                $cancelledSubtotal = (float) $order->items->whereIn('business_id', $cancelledBusinessIds)->sum('subtotal');
            @endphp
            <div class="card p-5">
                <h2 class="font-serif text-lg text-forest">Ringkasan finansial</h2>
                @php
                    // FR-41b: pesanan batal penuh diringkas dari nilai asli
                    // sebelum batal (displayTotal), bukan total tersimpan Rp 0.
                    $orderCancelled = $order->status === 'cancelled';
                    $summaryShipping = (float) $order->orderBusinesses->sum('shipping_fee');
                @endphp
                <dl class="mt-3 space-y-1.5 text-sm">
                    @if ($orderCancelled)
                        <div class="flex justify-between gap-3"><dt class="text-muted">Subtotal produk</dt><dd class="font-medium text-charcoal">{{ rupiah($activeSubtotal + $cancelledSubtotal) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-muted">Ongkos kirim</dt><dd class="font-medium text-charcoal">{{ $summaryShipping > 0 ? rupiah($summaryShipping) : 'Gratis' }}</dd></div>
                    @else
                        <div class="flex justify-between gap-3"><dt class="text-muted">Subtotal aktif</dt><dd class="font-medium text-charcoal">{{ rupiah($activeSubtotal) }}</dd></div>
                        @if ($cancelledSubtotal > 0)
                            <div class="flex justify-between gap-3 text-xs text-red-600"><dt>Dibatalkan</dt><dd class="line-through">{{ rupiah($cancelledSubtotal) }}</dd></div>
                        @endif
                    @endif
                    @if ((float) $order->discount_amount > 0)
                        <div class="flex justify-between gap-3 text-forest"><dt>Voucher ({{ $order->voucher_code }})</dt><dd>−{{ rupiah($order->discount_amount) }}</dd></div>
                    @endif
                    <div class="flex justify-between gap-3"><dt class="text-muted">{{ $orderCancelled ? 'Total sebelum dibatalkan' : 'Total akhir' }}</dt><dd class="font-semibold text-forest">{{ rupiah($order->displayTotal()) }}</dd></div>
                </dl>
                @if ($orderCancelled)
                    <p class="mt-2 text-[11px] leading-relaxed text-muted">Pesanan dibatalkan — nilai di atas adalah total pesanan sebelum dibatalkan.</p>
                @endif
                @if ($order->payment_method === 'sandbox' && $order->sandbox_reference)
                    <p class="mt-3 rounded-lg bg-ivory px-3 py-2 text-xs text-muted">Sandbox {{ strtoupper((string) $order->sandbox_channel) }} · <span class="font-mono">{{ $order->sandbox_reference }}</span></p>
                @endif
            </div>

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
                @if ($order->deadline)
                    <p class="mt-3 flex items-center gap-1.5 text-xs text-charcoal/75"><x-icon name="calendar" class="h-3.5 w-3.5" /> Target selesai {{ $order->deadline->translatedFormat('d M Y') }}</p>
                @endif
                @if ($order->notes)
                    <p class="mt-3 rounded-lg bg-ivory px-3 py-2 text-xs leading-relaxed text-charcoal/75">{{ $order->notes }}</p>
                @endif
            </div>
        </aside>
    </div>
@endsection
