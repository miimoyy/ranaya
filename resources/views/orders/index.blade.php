@extends('layouts.app')

@section('title', 'Pesanan Saya — RANAYA')

@section('content')
    <div class="container-page py-8 sm:py-12">
        {{-- Editorial Hero Header --}}
        <div class="relative overflow-hidden rounded-3xl border border-forest/15 bg-gradient-to-br from-forest via-forest to-forest-700 px-6 py-7 text-ivory shadow-elevated sm:px-8">
            <div class="pointer-events-none absolute -right-12 -top-12 h-52 w-52 rounded-full bg-amber/20 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-14 left-1/3 h-40 w-40 rounded-full bg-sage/20 blur-2xl"></div>

            <div class="relative flex flex-wrap items-end justify-between gap-5">
                <div class="max-w-xl">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-[11px] font-semibold uppercase tracking-widest text-amber-300 backdrop-blur">
                        <x-icon name="shield-check" class="h-3.5 w-3.5" /> Perlindungan Transaksi &amp; Refund Aktif
                    </span>
                    <h1 class="mt-3 font-serif text-3xl text-white sm:text-4xl">Pesanan &amp; Pelacakan Saya</h1>
                    <p class="mt-2 text-sm leading-relaxed text-ivory/80">
                        Pantau pembayaran, posisi kurir pengantaran secara realtime, hingga konfirmasi penerimaan barang dalam satu layar.
                    </p>
                </div>

                <div class="flex flex-wrap gap-2.5">
                    <a href="{{ route('refunds.index') }}" class="inline-flex items-center gap-2 rounded-full border border-ivory/25 bg-white/10 px-4 py-2.5 text-xs font-semibold text-white backdrop-blur transition hover:bg-white/20">
                        <x-icon name="rotate-ccw" class="h-4 w-4 text-amber-300" /> Pusat Refund
                    </a>
                    <a href="{{ route('demands.index') }}" class="inline-flex items-center gap-2 rounded-full border border-ivory/25 bg-white/10 px-4 py-2.5 text-xs font-semibold text-white backdrop-blur transition hover:bg-white/20">
                        <x-icon name="clipboard-list" class="h-4 w-4 text-amber-300" /> Permintaan saya
                    </a>
                    <a href="{{ route('catalog.index') }}" class="inline-flex items-center gap-2 rounded-full bg-amber px-5 py-2.5 text-xs font-bold text-forest shadow-sm transition hover:bg-amber-300">
                        <x-icon name="shopping-bag" class="h-4 w-4" /> Belanja lagi
                    </a>
                </div>
            </div>
        </div>

        {{-- Filter Bar Realtime --}}
        <form
            method="GET"
            action="{{ route('orders.index') }}"
            data-realtime-filter
            data-realtime-target="#orders-list,#orders-status-pills"
            data-realtime-sync="true"
            class="mt-6 rounded-2xl border border-line bg-white p-4 shadow-soft sm:p-5"
        >
            <div id="orders-status-pills" class="flex flex-wrap gap-2">
                <a href="{{ route('orders.index', array_filter(['metode' => $paymentMethod ?: null, 'q' => ($search ?? '') ?: null])) }}" data-realtime-link="#orders-list,#orders-status-pills" class="{{ $status === '' ? 'pill-filter-active' : 'pill-filter' }}">Semua</a>
                @foreach (['pending' => 'Menunggu', 'processing' => 'Diproses', 'shipped' => 'Dikirim', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'] as $value => $label)
                    <a href="{{ route('orders.index', array_filter(['status' => $value, 'metode' => $paymentMethod ?: null, 'q' => ($search ?? '') ?: null])) }}" data-realtime-link="#orders-list,#orders-status-pills" class="{{ $status === $value ? 'pill-filter-active' : 'pill-filter' }}">{{ $label }}</a>
                @endforeach
            </div>

            <div class="mt-3.5 grid gap-3 border-t border-line pt-3.5 sm:grid-cols-[1fr_14rem]">
                @if ($status !== '')
                    <input type="hidden" name="status" value="{{ $status }}">
                @endif
                <div class="relative">
                    <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
                    <input id="orders-search-input" type="search" name="q" value="{{ $search ?? '' }}" placeholder="Cari kode pesanan, nama produk, atau nama toko UMKM..." class="input py-2.5 pl-10 text-xs" aria-label="Cari pesanan">
                </div>
                <select name="metode" class="input py-2.5 text-xs" aria-label="Filter metode bayar">
                    <option value="">Semua metode bayar</option>
                    @if (config('payment.sandbox_enabled'))
                        <option value="sandbox" @selected($paymentMethod === 'sandbox')>RANAYA Pay (Sandbox)</option>
                    @endif
                    <option value="transfer" @selected($paymentMethod === 'transfer')>Transfer manual (pesanan lama)</option>
                    <option value="cod" @selected($paymentMethod === 'cod')>COD</option>
                </select>
            </div>
        </form>

        {{-- Orders List --}}
        <div id="orders-list" class="mt-6">
            @if ($orders->isEmpty())
                <x-empty-state icon="receipt" title="Belum ada pesanan" description="Pesanan dari katalog maupun permintaan akan muncul di sini.">
                    <x-slot:action>
                        <a href="{{ route('catalog.index') }}" class="btn-primary">Jelajahi katalog</a>
                    </x-slot:action>
                </x-empty-state>
            @else
                <div class="space-y-4">
                    @foreach ($orders as $order)
                        @php
                            $businessNames = $order->orderBusinesses->map(fn ($part) => $part->business->name)->unique();
                            $firstProduct = $order->items->first()?->product;
                            $stepProgress = match ($order->status) {
                                'completed' => 4,
                                'shipped' => 3,
                                'processing' => 2,
                                'pending' => 1,
                                default => 0,
                            };
                            $livePart = $order->orderBusinesses
                                ->where('status', '!=', 'cancelled')
                                ->first(fn ($p) => filled($p->tracking_location) || $p->status === 'shipped');
                            // FR-39: pesanan prabayar (termasuk transfer lama) dibayar via simulasi gateway.
                            $needsPay = config('payment.sandbox_enabled') && in_array($order->payment_method, ['sandbox', 'transfer'], true) && ! $order->isPaid() && $order->status !== 'cancelled' && ! $order->isPaymentDeadlinePassed();
                            $paymentBadge = $order->payment_status === 'waiting_verification' ? 'Belum dibayar — bayar via simulasi gateway' : $order->paymentStatusLabel();
                            $methodLabel = $order->payment_method === 'transfer' && ! $order->isPaid() ? 'Simulasi Gateway' : $order->paymentLabel();
                        @endphp
                        <article class="card reveal group overflow-hidden border border-line bg-white transition duration-200 hover:-translate-y-0.5 hover:border-forest/35 hover:shadow-elevated">
                            {{-- Top Bar --}}
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line bg-ivory/60 px-5 py-3.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-sm font-bold text-forest">{{ $order->code }}</span>
                                    <x-badge :tone="$order->statusColor()">{{ $order->statusLabel() }}</x-badge>
                                    @if ($order->source === 'demand')
                                        <span class="inline-flex items-center gap-1 rounded-full bg-amber/15 px-2.5 py-0.5 text-[11px] font-semibold text-amber-800">
                                            <x-icon name="sparkles" class="h-3 w-3" /> Dari Permintaan
                                        </span>
                                    @endif
                                </div>
                                <div class="flex flex-wrap items-center gap-2 text-xs text-muted">
                                    <span>{{ $order->created_at->translatedFormat('d M Y, H:i') }}</span>
                                    <span aria-hidden="true">·</span>
                                    <x-badge :tone="$order->paymentStatusColor()">{{ $paymentBadge }}</x-badge>
                                </div>
                            </div>

                            {{-- Body --}}
                            <div class="p-5">
                                <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                                    <div class="flex min-w-0 items-start gap-4">
                                        @if ($firstProduct)
                                            <a href="{{ route('orders.show', $order) }}" class="h-20 w-20 shrink-0 overflow-hidden rounded-2xl border border-line bg-ivory">
                                                <x-product-image :product="$firstProduct" class="h-full w-full object-cover transition duration-300 group-hover:scale-105" />
                                            </a>
                                        @else
                                            <div class="flex h-20 w-20 shrink-0 items-center justify-center rounded-2xl border border-line bg-sage/40 text-forest">
                                                <x-icon name="package" class="h-8 w-8" />
                                            </div>
                                        @endif

                                        <div class="min-w-0 flex-1">
                                            <p class="flex items-center gap-1.5 text-xs font-semibold text-forest">
                                                <x-icon name="store" class="h-3.5 w-3.5 shrink-0" />
                                                <span class="truncate">{{ $businessNames->join(' · ') }}</span>
                                            </p>
                                            <a href="{{ route('orders.show', $order) }}" class="mt-1 block font-serif text-lg text-charcoal transition group-hover:text-forest">
                                                {{ $order->items->first()?->name ?? 'Pesanan Kustom' }}
                                                @if ($order->items->count() > 1)
                                                    <span class="font-sans text-xs font-normal text-muted">(+{{ $order->items->count() - 1 }} item lainnya)</span>
                                                @endif
                                            </a>
                                            <p class="mt-1 text-xs text-muted">
                                                {{ $order->items->sum('quantity') }} pcs · {{ $methodLabel }} · {{ $order->deliveryLabel() }}
                                            </p>
                                        </div>
                                    </div>

                                    <div class="flex flex-row items-center justify-between border-t border-line pt-3 sm:flex-col sm:items-end sm:border-t-0 sm:pt-0">
                                        <div class="text-left sm:text-right">
                                            <p class="text-[11px] text-muted">Total Pembayaran</p>
                                            {{-- FR-41: pesanan batal tampilkan total sebenarnya, bukan Rp0 hasil rekalkulasi. --}}
                                            <p class="font-serif text-2xl text-forest">{{ rupiah($order->displayTotal()) }}</p>
                                        </div>
                                    </div>
                                </div>

                                {{-- Mini Progress Stepper --}}
                                @if ($order->status !== 'cancelled')
                                    <div class="mt-4 grid grid-cols-4 gap-1.5 rounded-xl bg-ivory/70 p-2.5">
                                        @foreach ([1 => 'Menunggu', 2 => 'Diproses', 3 => $order->delivery_method === 'pickup' ? 'Siap Diambil' : 'Dikirim', 4 => 'Selesai'] as $idx => $stepTitle)
                                            <div class="flex items-center gap-1.5">
                                                <span class="h-2 flex-1 rounded-full {{ $idx <= $stepProgress ? 'bg-forest' : 'bg-line' }}"></span>
                                                <span class="hidden text-[10px] font-semibold sm:inline {{ $idx <= $stepProgress ? 'text-forest' : 'text-muted' }}">{{ $stepTitle }}</span>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif

                                {{-- Live Delivery Location Strip --}}
                                @if ($livePart && $order->delivery_method === 'delivery' && $order->status !== 'cancelled')
                                    <div class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-forest/20 bg-sage/35 px-3.5 py-2.5 text-xs">
                                        <div class="flex items-center gap-2 text-forest">
                                            <span class="relative flex h-2.5 w-2.5 shrink-0">
                                                @if ($order->status !== 'completed')
                                                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-forest opacity-60"></span>
                                                @endif
                                                <span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-forest"></span>
                                            </span>
                                            <span class="font-semibold">{{ $livePart->trackingStageLabel() }}</span>
                                            @if ($livePart->tracking_location)
                                                <span class="text-charcoal">· {{ $livePart->tracking_location }}</span>
                                            @endif
                                        </div>
                                        @if ($livePart->tracking_updated_at)
                                            <span class="text-[11px] text-muted">{{ $livePart->tracking_updated_at->diffForHumans() }}</span>
                                        @endif
                                    </div>
                                @endif
                            </div>

                            {{-- Action Footer --}}
                            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line bg-ivory/40 px-5 py-3">
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach ($order->items->take(3) as $item)
                                        <span class="rounded-full border border-line bg-white px-2.5 py-0.5 text-[11px] text-charcoal/80">{{ $item->name }} × {{ $item->quantity }}</span>
                                    @endforeach
                                </div>
                                <div class="flex items-center gap-2">
                                    @if ($needsPay)
                                        <a href="{{ route('orders.gateway-simulation', $order) }}" class="btn-primary px-3.5 py-1.5 text-xs">
                                            <x-icon name="credit-card" class="h-3.5 w-3.5" /> Bayar via Simulasi Gateway
                                        </a>
                                    @endif
                                    <a href="{{ route('orders.show', $order) }}" class="btn-outline px-3.5 py-1.5 text-xs">
                                        Lacak &amp; Detail <x-icon name="arrow-right" class="h-3.5 w-3.5" />
                                    </a>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>

                <div class="mt-10">{{ $orders->links() }}</div>
            @endif
        </div>
    </div>
@endsection
