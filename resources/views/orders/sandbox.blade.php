@extends('layouts.app')

@section('title', 'RANAYA Pay (Sandbox) — '.$order->code)

@section('content')
    @php
        $isExpired = $order->isPaymentDeadlinePassed();
        $isCancelled = $order->status === 'cancelled';
        $cannotSimulate = $isExpired || $isCancelled;
    @endphp

    <div class="container-page py-8 sm:py-12">
        <a href="{{ route('orders.show', $order) }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-muted hover:text-forest">
            <x-icon name="arrow-left" class="h-3.5 w-3.5" /> Kembali ke pesanan {{ $order->code }}
        </a>

        <div class="mt-4 grid gap-6 lg:grid-cols-[1fr_23rem]">
            <section class="card overflow-hidden border border-line bg-white shadow-soft">
                {{-- Simulator Header --}}
                <div class="bg-gradient-to-br from-forest via-forest to-forest-700 px-6 py-5 text-ivory">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <p class="text-[11px] font-bold uppercase tracking-[0.2em] text-amber-300">Simulator Payment Gateway</p>
                            <h1 class="mt-1 font-serif text-3xl text-white">RANAYA Pay (Sandbox)</h1>
                        </div>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 text-xs font-semibold text-amber-200 backdrop-blur">
                            <x-icon name="shield-check" class="h-3.5 w-3.5" /> Mode Demo · Langsung ke UMKM
                        </span>
                    </div>
                    <p class="mt-2.5 text-xs leading-relaxed text-ivory/80">
                        Simulasi gateway pembayaran instan langsung ke UMKM mitra tanpa pencairan tertunda. Dilindungi oleh fitur <strong>Pusat Komplain &amp; Refund RANAYA</strong>.
                    </p>
                </div>

                <div class="p-6">
                    @if ($order->payment_deadline_at)
                        <div class="flex items-center gap-2.5 rounded-2xl border {{ $isExpired ? 'border-red-200 bg-red-50 text-red-700' : 'border-amber/30 bg-amber/10 text-amber-800' }} px-4 py-3 text-xs">
                            <x-icon name="clock" class="h-4 w-4 shrink-0" />
                            @if (! $isExpired)
                                <span>Selesaikan pembayaran sebelum <strong>{{ $order->payment_deadline_at->translatedFormat('d M Y, H:i') }} WIB</strong> (sisa <span data-countdown="{{ $order->payment_deadline_at->toIso8601String() }}" class="font-bold tabular-nums">{{ $order->payment_deadline_at->diffForHumans(null, true) }}</span>)</span>
                            @else
                                <span class="font-semibold">Batas waktu pembayaran sudah lewat. Simulasi pembayaran tidak lagi tersedia.</span>
                            @endif
                        </div>
                    @endif

                    @if ($isCancelled)
                        <div class="mt-4 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-xs font-semibold text-red-700">
                            Pesanan ini sudah dibatalkan sehingga simulasi pembayaran dikunci.
                        </div>
                    @endif

                    {{-- Detached Chat Forms (MUST be outside main payment form — HTML5 forbids nested forms) --}}
                    @foreach ($qrisCards as $card)
                        <form id="sandbox-chat-form-{{ $card['business_id'] }}" method="POST" action="{{ route('chat.start', $card['business_id']) }}" class="hidden">
                            @csrf
                            @if ($firstProductId)
                                <input type="hidden" name="product_id" value="{{ $firstProductId }}">
                            @endif
                            <input type="hidden" name="order_id" value="{{ $order->id }}">
                        </form>
                    @endforeach

                    <form
                        id="sandbox-payment-form"
                        method="POST"
                        action="{{ route('orders.sandbox.simulate', $order) }}"
                        class="mt-6 space-y-6"
                        x-data="{
                            channel: @js(old('channel', 'qris')),
                            codes: @js(collect($channels)->mapWithKeys(fn ($v, $k) => [$k => $v['code']])),
                            copied: false,
                            qrisView: 'demo',
                            clickedOutcome: '',
                            submitting: false,
                        }"
                        @submit="submitting = true"
                    >
                        @csrf
                        <input type="hidden" name="outcome" :value="clickedOutcome">

                        <div>
                            <p class="label">1. Pilih kanal pembayaran sandbox (Mode demo — tanpa pembayaran asli)</p>
                            <div class="mt-2.5 grid gap-3 sm:grid-cols-2">
                                @foreach ($channels as $key => $info)
                                    @php
                                        $icon = match ($key) {
                                            'qris' => 'qr-code',
                                            'ewallet_gopay' => 'smartphone',
                                            default => 'landmark',
                                        };
                                    @endphp
                                    <label class="flex cursor-pointer items-start gap-3 rounded-2xl border border-line bg-white p-4 transition hover:border-forest/40 has-[:checked]:border-forest has-[:checked]:bg-sage/45 has-[:checked]:ring-2 has-[:checked]:ring-forest/15">
                                        <input type="radio" name="channel" value="{{ $key }}" x-model="channel" class="mt-1 h-4 w-4 text-forest focus:ring-forest/30" @checked(old('channel', 'qris') === $key)>
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center gap-2">
                                                <x-icon :name="$icon" class="h-4 w-4 text-forest" />
                                                <p class="text-sm font-semibold text-charcoal">{{ $info['label'] }}</p>
                                            </div>
                                            <p class="mt-1 font-mono text-xs text-muted">{{ $info['code'] }}</p>
                                        </div>
                                    </label>
                                @endforeach
                            </div>
                            @error('channel')<p class="error-text">{{ $message }}</p>@enderror
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-line bg-ivory/70 px-4 py-3.5">
                            <div>
                                <p class="text-[11px] font-bold uppercase tracking-wider text-muted" x-text="channel === 'qris' ? 'Kode Referensi QRIS' : 'Nomor Virtual Account / Tagihan'"></p>
                                <p class="mt-0.5 font-mono text-lg font-bold text-forest" x-text="codes[channel]"></p>
                            </div>
                            <button type="button" @click="navigator.clipboard?.writeText(codes[channel]); copied = true; setTimeout(() => copied = false, 2000)" class="btn-outline bg-white px-3.5 py-2 text-xs">
                                <x-icon name="copy" class="h-3.5 w-3.5" />
                                <span x-text="copied ? 'Tersalin!' : 'Salin kode'">Salin kode</span>
                            </button>
                        </div>

                        {{-- QRIS Card --}}
                        <div x-show="channel === 'qris'" x-transition class="rounded-2xl border border-forest/20 bg-gradient-to-br from-white via-ivory/60 to-sage/30 p-5">
                            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line pb-3.5">
                                <div>
                                    <p class="text-xs font-bold uppercase tracking-wider text-forest">Scan QRIS Pembayaran</p>
                                    <p class="mt-0.5 text-[11px] text-muted">Arahkan kamera ke QRIS Techcomfest 2026 (@techcomfest) atau QRIS resmi toko UMKM.</p>
                                </div>
                                <a href="{{ $techcomfestIgUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 rounded-full border border-forest/20 bg-white px-3 py-1 text-[11px] font-semibold text-forest hover:bg-sage/40">
                                    <x-icon name="external-link" class="h-3 w-3" /> IG @techcomfest
                                </a>
                            </div>

                            <div class="mt-4 grid gap-4 {{ $qrisCards->count() > 1 ? 'sm:grid-cols-2' : '' }}">
                                @foreach ($qrisCards as $card)
                                    <div class="flex flex-col items-center rounded-2xl border border-line bg-white p-5 text-center shadow-sm">
                                        <div class="flex w-full items-center justify-between gap-2 text-xs">
                                            <span class="truncate font-semibold text-charcoal">{{ $card['business_name'] }}</span>
                                            <x-badge :tone="$card['is_uploaded'] ? 'forest' : 'amber'">
                                                {{ $card['is_uploaded'] ? 'QRIS Resmi UMKM' : 'QRIS @techcomfest' }}
                                            </x-badge>
                                        </div>

                                        @if ($card['is_uploaded'])
                                            <div class="mt-3 inline-flex rounded-full border border-line bg-ivory p-1 text-[11px] font-semibold">
                                                <button type="button" @click="qrisView = 'umkm'" :class="qrisView === 'umkm' ? 'bg-forest text-ivory' : 'text-muted hover:text-forest'" class="rounded-full px-3 py-1 transition">QRIS Toko</button>
                                                <button type="button" @click="qrisView = 'demo'" :class="qrisView === 'demo' ? 'bg-forest text-ivory' : 'text-muted hover:text-forest'" class="rounded-full px-3 py-1 transition">QRIS Techcomfest</button>
                                            </div>
                                            <div class="mt-3 overflow-hidden rounded-2xl border-2 border-dashed border-forest/25 bg-ivory p-3">
                                                <img x-show="qrisView === 'umkm'" src="{{ $card['image_src'] }}" alt="QRIS {{ $card['business_name'] }}" class="h-52 w-52 rounded-xl object-contain">
                                                <img x-show="qrisView === 'demo'" x-cloak src="{{ $card['techcomfest_qr_src'] }}" alt="QRIS Instagram Techcomfest 2026" class="h-52 w-52 rounded-xl object-contain">
                                            </div>
                                        @else
                                            <div class="mt-3 overflow-hidden rounded-2xl border-2 border-dashed border-forest/25 bg-ivory p-3">
                                                <img src="{{ $card['techcomfest_qr_src'] }}" alt="QRIS Instagram Techcomfest 2026" class="h-52 w-52 rounded-xl object-contain">
                                            </div>
                                        @endif

                                        <a href="{{ $card['techcomfest_url'] }}" target="_blank" rel="noopener noreferrer" class="mt-2 inline-flex items-center gap-1 text-[11px] font-semibold text-forest hover:underline">
                                            <x-icon name="instagram" class="h-3 w-3" /> QR menuju instagram.com/techcomfest
                                        </a>

                                        <div class="mt-3 w-full rounded-xl bg-ivory px-3 py-2">
                                            <p class="text-[11px] text-muted">Tagihan bagian toko</p>
                                            <p class="font-serif text-xl text-forest">{{ rupiah($card['subtotal']) }}</p>
                                        </div>

                                        <button type="submit" form="sandbox-chat-form-{{ $card['business_id'] }}" class="btn-outline mt-3 w-full py-2 text-xs">
                                            <x-icon name="message-circle" class="h-3.5 w-3.5" /> Tanya {{ $card['business_name'] }}
                                        </button>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <div class="rounded-2xl border border-forest/15 bg-ivory p-4 text-xs text-charcoal/85">
                            <p class="font-semibold text-forest">Rincian tagihan yang dibayar sekaligus:</p>
                            <ul class="mt-2 space-y-1.5">
                                @foreach ($order->orderBusinesses as $part)
                                    @continue($part->status === 'cancelled')
                                    <li class="flex justify-between gap-2">
                                        <span>{{ $part->business->name }}</span>
                                        <span class="font-semibold text-forest">{{ rupiah($order->payableSubtotalForPart($part)) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>

                        <div class="flex flex-wrap gap-3 border-t border-line pt-5">
                            <button
                                type="submit"
                                @click="clickedOutcome = 'success'"
                                @disabled($cannotSimulate)
                                :class="submitting ? 'pointer-events-none opacity-70' : ''"
                                class="btn-primary flex-1 py-3 text-sm disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <x-icon name="check-circle-2" class="h-4 w-4" />
                                <span x-text="submitting && clickedOutcome === 'success' ? 'Memproses pembayaran...' : 'Simulasi bayar berhasil'">Simulasi bayar berhasil</span>
                            </button>
                            <button
                                type="submit"
                                @click="clickedOutcome = 'failed'"
                                @disabled($cannotSimulate)
                                :class="submitting ? 'pointer-events-none opacity-70' : ''"
                                class="btn-outline border-red-200 px-5 py-3 text-sm text-red-700 hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <x-icon name="x-circle" class="h-4 w-4" />
                                <span x-text="submitting && clickedOutcome === 'failed' ? 'Memproses...' : 'Simulasi gagal'">Simulasi gagal</span>
                            </button>
                        </div>
                    </form>
                </div>
            </section>

            <aside class="card h-fit p-6 lg:sticky lg:top-24">
                <h2 class="font-serif text-xl text-forest">Ringkasan Tagihan</h2>
                <dl class="mt-4 space-y-2.5 text-sm">
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted">Kode pesanan</dt>
                        <dd class="font-mono font-semibold text-charcoal">{{ $order->code }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted">Jumlah item</dt>
                        <dd class="font-medium text-charcoal">{{ $order->items->sum('quantity') }} pcs</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted">Subtotal produk</dt>
                        <dd class="font-medium text-charcoal">{{ rupiah($order->items->sum('subtotal')) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted">Ongkos kirim</dt>
                        <dd class="font-medium text-charcoal">{{ $order->shippingTotal() > 0 ? rupiah($order->shippingTotal()) : 'Gratis' }}</dd>
                    </div>
                    @if ((float) $order->discount_amount > 0)
                        <div class="flex justify-between gap-3 text-forest">
                            <dt>Diskon voucher</dt>
                            <dd class="font-medium">−{{ rupiah($order->discount_amount) }}</dd>
                        </div>
                    @endif
                    <div class="flex justify-between gap-3 border-t border-line pt-3 text-base">
                        <dt class="font-semibold text-charcoal">Total bayar</dt>
                        <dd class="font-serif text-2xl text-forest">{{ rupiah($order->total) }}</dd>
                    </div>
                </dl>
                <p class="mt-5 flex items-start gap-2.5 rounded-2xl bg-sage/50 p-3.5 text-xs leading-relaxed text-forest">
                    <x-icon name="shield-check" class="mt-0.5 h-4 w-4 shrink-0" />
                    Pembayaran langsung diteruskan ke UMKM mitra dan tercatat di sistem komisi serta perlindungan refund RANAYA.
                </p>
            </aside>
        </div>
    </div>
@endsection
