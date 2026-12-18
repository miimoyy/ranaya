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

                <form method="POST" action="{{ route('orders.sandbox.simulate', $order) }}" class="mt-6 space-y-5" x-data="{ channel: 'qris' }">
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
            </aside>
        </div>
    </div>
@endsection
