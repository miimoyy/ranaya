@extends('layouts.app')

@section('title', 'RANAYA Pay (Sandbox) — '.$order->code)

@section('content')
    <div class="container-page py-10">
        <a href="{{ route('orders.show', $order) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-muted hover:text-forest"><x-icon name="arrow-left" class="h-3.5 w-3.5" /> Kembali ke pesanan</a>

        <div class="mt-4 grid gap-6 lg:grid-cols-[1fr_22rem]">
            <section class="card p-6">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-4">
                    <div>
                        <p class="eyebrow">Simulator Payment Gateway</p>
                        <h1 class="mt-1 font-serif text-3xl text-forest">RANAYA Pay (Sandbox)</h1>
                    </div>
                    <x-badge tone="amber">Mode Demo / Lomba</x-badge>
                </div>

                <p class="mt-4 text-sm leading-relaxed text-muted">
                    Halaman ini mensimulasikan gateway pembayaran terpadu (1x bayar untuk seluruh UMKM dalam pesanan). Dana akan ditahan aman di <strong>Escrow RANAYA</strong> sampai pesanan Anda terima.
                </p>

                @if ($order->payment_deadline_at)
                    <div class="mt-4 flex items-center gap-2.5 rounded-xl border border-amber/30 bg-amber/10 px-4 py-3 text-xs text-amber-700">
                        <x-icon name="clock" class="h-4 w-4 shrink-0" />
                        @if ($order->payment_deadline_at->isFuture())
                            <span>Selesaikan sebelum <strong>{{ $order->payment_deadline_at->translatedFormat('d M Y, H:i') }} WIB</strong> (sisa <span data-countdown="{{ $order->payment_deadline_at->toIso8601String() }}" class="font-semibold tabular-nums">{{ $order->payment_deadline_at->diffForHumans(null, true) }}</span>)</span>
                        @else
                            <span class="font-semibold text-red-600">Batas waktu pembayaran sudah lewat.</span>
                        @endif
                    </div>
                @endif

                <form method="POST" action="{{ route('orders.sandbox.simulate', $order) }}" class="mt-6 space-y-5" x-data="{ channel: 'qris', codes: @js(collect($channels)->mapWithKeys(fn ($v, $k) => [$k => $v['code']])), copied: false }">
                    @csrf

                    <div>
                        <p class="label">Pilih kanal pembayaran sandbox</p>
                        <div class="mt-2 grid gap-3 sm:grid-cols-2">
                            @foreach ($channels as $key => $info)
                                <label class="flex cursor-pointer flex-col justify-between rounded-xl border border-line p-4 transition-colors has-[:checked]:border-forest has-[:checked]:bg-sage/50">
                                    <div class="flex items-start gap-3">
                                        <input type="radio" name="channel" value="{{ $key }}" x-model="channel" class="mt-0.5 h-4 w-4 text-forest focus:ring-forest/30" @checked($loop->first)>
                                        <div>
                                            <p class="text-sm font-semibold text-charcoal">{{ $info['label'] }}</p>
                                            <p class="mt-1 font-mono text-xs text-muted">{{ $info['code'] }}</p>
                                        </div>
                                    </div>
                                </label>
                            @endforeach
                        </div>
                        @error('channel')<p class="error-text">{{ $message }}</p>@enderror
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line bg-white p-4">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wider text-muted" x-text="channel === 'qris' ? 'Kode Referensi QRIS Instan' : 'Nomor Pembayaran / Virtual Account'"></p>
                            <p class="mt-1 font-mono text-lg font-bold text-forest" x-text="codes[channel]"></p>
                        </div>
                        <button type="button" @click="navigator.clipboard?.writeText(codes[channel]); copied = true; setTimeout(() => copied = false, 2000)" class="btn-outline px-3 py-1.5 text-xs">
                            <span x-text="copied ? 'Tersalin' : 'Salin kode'">Salin kode</span>
                        </button>
                    </div>

                    <div x-show="channel === 'qris'" x-transition class="rounded-2xl border border-forest/20 bg-gradient-to-br from-white via-ivory to-sage/30 p-5">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-3">
                            <div>
                                <p class="text-xs font-bold uppercase tracking-wider text-forest">Scan Kode QRIS UMKM</p>
                                <p class="text-[11px] text-muted">Menampilkan gambar QRIS yang diunggah oleh UMKM mitra (atau QR demo otomatis).</p>
                            </div>
                            <span class="rounded-full bg-forest/10 px-2.5 py-1 text-[11px] font-semibold text-forest">QRIS Terverifikasi</span>
                        </div>

                        <div class="mt-4 grid gap-4 {{ $qrisCards->count() > 1 ? 'sm:grid-cols-2' : '' }}">
                            @foreach ($qrisCards as $card)
                                <div class="flex flex-col items-center rounded-2xl border border-line bg-white p-4 text-center shadow-sm">
                                    <div class="flex w-full items-center justify-between gap-2 text-xs">
                                        <span class="truncate font-semibold text-charcoal">{{ $card['business_name'] }}</span>
                                        <x-badge :tone="$card['is_uploaded'] ? 'forest' : 'amber'">
                                            {{ $card['is_uploaded'] ? 'QRIS Resmi UMKM' : 'QRIS Demo' }}
                                        </x-badge>
                                    </div>
                                    <div class="mt-3 overflow-hidden rounded-xl border border-line bg-ivory p-2.5">
                                        <img src="{{ $card['image_src'] }}" alt="QRIS {{ $card['business_name'] }}" class="h-52 w-52 rounded-lg object-contain">
                                    </div>
                                    <p class="mt-3 text-xs text-muted">Nominal tagihan</p>
                                    <p class="font-serif text-lg text-forest">{{ rupiah($card['subtotal']) }}</p>
                                    <form method="POST" action="{{ route('chat.start', $card['business_id']) }}" class="mt-3 w-full">
                                        @csrf
                                        @if ($firstProductId)
                                            <input type="hidden" name="product_id" value="{{ $firstProductId }}">
                                        @endif
                                        <input type="hidden" name="order_id" value="{{ $order->id }}">
                                        <button type="submit" class="btn-outline w-full py-1.5 text-xs">
                                            <x-icon name="message-circle" class="h-3.5 w-3.5" /> Tanya {{ $card['business_name'] }}
                                        </button>
                                    </form>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="rounded-xl border border-forest/20 bg-ivory p-4 text-xs text-charcoal/80">
                        <p class="font-semibold text-forest">Rincian yang akan dibayar sekaligus:</p>
                        <ul class="mt-2 space-y-1">
                            @foreach ($order->orderBusinesses as $part)
                                @continue($part->status === 'cancelled')
                                <li class="flex justify-between gap-2">
                                    <span>{{ $part->business->name }}</span>
                                    <span class="font-medium">{{ rupiah($part->subtotal()) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    <div class="flex flex-wrap gap-3 border-t border-line pt-4">
                        <button type="submit" name="outcome" value="success" class="btn-primary flex-1">
                            <x-icon name="check-circle-2" class="h-4 w-4" /> Simulasi bayar berhasil
                        </button>
                        <button type="submit" name="outcome" value="failed" class="btn-outline">
                            <x-icon name="x-circle" class="h-4 w-4" /> Simulasi gagal
                        </button>
                    </div>
                </form>
            </section>

            <aside class="card h-fit p-5">
                <h2 class="font-serif text-xl text-forest">Tagihan</h2>
                <dl class="mt-4 space-y-2 text-sm">
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted">Kode pesanan</dt>
                        <dd class="font-semibold text-charcoal">{{ $order->code }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted">Jumlah item</dt>
                        <dd class="font-medium text-charcoal">{{ $order->items->sum('quantity') }}</dd>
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
                <p class="mt-4 flex items-start gap-2 rounded-xl bg-sage/50 p-3 text-xs leading-relaxed text-forest">
                    <x-icon name="shield-check" class="mt-0.5 h-4 w-4 shrink-0" />
                    Dana diteruskan ke UMKM hanya setelah Anda mengonfirmasi pesanan diterima.
                </p>
            </aside>
        </div>
    </div>
@endsection
