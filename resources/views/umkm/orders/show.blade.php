@extends('layouts.dashboard')

@section('title', 'Pesanan '.$order->code)
@section('heading', 'Detail pesanan')
@section('subheading', $order->code.' · '.$order->created_at->translatedFormat('d M Y, H:i'))

@section('actions')
    <a href="{{ route('umkm.orders.index') }}" class="btn-outline"><x-icon name="arrow-left" class="h-4 w-4" /> Kembali</a>
@endsection

@section('content')
    @php
        $steps = [
            ['key' => 'pending', 'label' => 'Menunggu'],
            ['key' => 'processing', 'label' => 'Diproses'],
            ['key' => 'shipped', 'label' => 'Dikirim'],
            ['key' => 'completed', 'label' => 'Selesai'],
        ];
        $currentIndex = collect($steps)->search(fn ($step) => $step['key'] === $part->status);
        $transitions = [
            'pending' => [['status' => 'processing', 'label' => 'Proses pesanan', 'style' => 'btn-primary'], ['status' => 'cancelled', 'label' => 'Batalkan', 'style' => 'btn-danger']],
            'processing' => [['status' => 'shipped', 'label' => 'Tandai dikirim', 'style' => 'btn-primary'], ['status' => 'cancelled', 'label' => 'Batalkan', 'style' => 'btn-danger']],
            'shipped' => [['status' => 'completed', 'label' => 'Selesaikan pesanan', 'style' => 'btn-primary']],
        ];
    @endphp

    <div class="grid gap-6 xl:grid-cols-[1fr_21rem]">
        <div class="space-y-5">
            <section class="card p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="font-serif text-xl text-forest">Status bagian Anda</h2>
                    <x-badge :tone="match ($part->status) { 'completed' => 'forest', 'shipped' => 'sage', 'cancelled' => 'red', 'processing' => 'amber', default => 'neutral' }">{{ $part->statusLabel() }}</x-badge>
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
                @endif

                @if (isset($transitions[$part->status]))
                    <div class="mt-5 flex flex-wrap gap-2 border-t border-line pt-4">
                        @foreach ($transitions[$part->status] as $transition)
                            <form method="POST" action="{{ route('umkm.orders.status', $order) }}" @if ($transition['status'] === 'cancelled') onsubmit="return confirm('Batalkan bagian pesanan ini?')" @endif>
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="{{ $transition['status'] }}">
                                <button type="submit" class="{{ $transition['style'] }}">{{ $transition['label'] }}</button>
                            </form>
                        @endforeach
                    </div>
                @endif

                @if ($order->orderBusinesses->count() > 1)
                    <p class="mt-4 rounded-xl bg-ivory px-3.5 py-2.5 text-xs leading-relaxed text-muted">
                        Ini pesanan gabungan dari {{ $order->orderBusinesses->count() }} UMKM. Anda hanya memenuhi dan memperbarui bagian usaha Anda; customer membayar dan mengunggah bukti per UMKM.
                    </p>
                @endif
            </section>

            <section class="card overflow-hidden">
                <div class="border-b border-line px-5 py-4">
                    <h2 class="font-serif text-xl text-forest">Item bagian Anda</h2>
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
                                <p class="mt-0.5 text-xs text-muted">{{ rupiah($item->price) }} × {{ $item->quantity }}</p>
                            </div>
                            <p class="text-sm font-semibold text-charcoal">{{ rupiah($item->subtotal) }}</p>
                        </li>
                    @endforeach
                </ul>
                <div class="flex items-center justify-between border-t border-line px-5 py-4 text-sm">
                    <span class="font-semibold text-charcoal">Total bagian Anda</span>
                    <span class="font-serif text-xl text-forest">{{ rupiah($businessItems->sum('subtotal')) }}</span>
                </div>
            </section>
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
                @if ($order->deadline)
                    <p class="mt-3 flex items-center gap-1.5 text-xs text-charcoal/75"><x-icon name="calendar" class="h-3.5 w-3.5" /> Target selesai {{ $order->deadline->translatedFormat('d M Y') }}</p>
                @endif
                @if ($order->notes)
                    <p class="mt-3 rounded-lg bg-ivory px-3 py-2 text-xs leading-relaxed text-charcoal/75">{{ $order->notes }}</p>
                @endif
            </div>

            <div class="card p-5">
                <h2 class="font-serif text-lg text-forest">Pembayaran bagian Anda</h2>
                <p class="mt-2 text-sm font-medium text-charcoal">{{ $order->paymentLabel() }} · {{ rupiah($part->subtotal()) }}</p>
                <x-badge :tone="$part->paymentStatusColor()" class="mt-2">{{ $part->paymentStatusLabel() }}</x-badge>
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
                        <form method="POST" action="{{ route('umkm.orders.payment.reject', $order) }}" onsubmit="return confirm('Tolak bukti transfer ini? Customer harus mengunggah ulang.')">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="btn-danger px-3.5 py-2 text-xs"><x-icon name="x" class="h-3.5 w-3.5" /> Tolak bukti</button>
                        </form>
                    </div>
                @endif
                <p class="mt-3 text-xs leading-relaxed text-muted">
                    @if ($order->payment_method === 'transfer')
                        Customer mengunggah bukti transfer untuk bagian tiap UMKM. Konfirmasi setelah dana bagian Anda diterima.
                    @else
                        Pembayaran COD ditandai lunas otomatis saat bagian pesanan selesai.
                    @endif
                </p>
            </div>
        </aside>
    </div>
@endsection
