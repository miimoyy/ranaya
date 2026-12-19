@extends('layouts.app')

@section('title', 'RANAYA Pay (Simulasi Gateway — Demo) — '.$order->code)

@section('content')
    @php
        $isExpired = $order->isPaymentDeadlinePassed();
        $isCancelled = $order->status === 'cancelled';
        $cannotPay = $isExpired || $isCancelled || $totalDue <= 0;
    @endphp

    <div class="container-page py-8 sm:py-12">
        <a href="{{ route('orders.show', $order) }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-muted hover:text-forest">
            <x-icon name="arrow-left" class="h-3.5 w-3.5" /> Kembali ke pesanan {{ $order->code }}
        </a>

        <div class="mt-4 grid gap-6 lg:grid-cols-[1fr_23rem]">
            <section class="card overflow-hidden border border-line bg-white shadow-soft">
                {{-- Header simulasi gateway --}}
                <div class="bg-gradient-to-br from-forest via-forest to-forest-700 px-6 py-5 text-ivory">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <p class="text-[11px] font-bold uppercase tracking-[0.2em] text-amber-300">Simulasi Payment Gateway</p>
                            <h1 class="mt-1 font-serif text-3xl text-white">RANAYA Pay (Simulasi Gateway — Demo)</h1>
                        </div>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 text-xs font-semibold text-amber-200 backdrop-blur">
                            <x-icon name="shield-check" class="h-3.5 w-3.5" /> Simulasi — bukan dana asli
                        </span>
                    </div>
                    <p class="mt-2.5 text-xs leading-relaxed text-ivory/80">
                        Ini halaman simulasi gateway pembayaran: tidak ada uang nyata yang berpindah. Setelah pembayaran simulasi berhasil, semua bagian pesanan langsung lunas, UMKM menerima notifikasi untuk memproses pesanan, dan nota PDF terbuka.
                    </p>
                </div>

                <div class="p-6">
                    @if ($isLegacyTransfer)
                        <div class="rounded-2xl border border-amber/30 bg-amber/10 px-4 py-3 text-xs leading-relaxed text-amber-800">
                            Pesanan lama ini dibuat dengan transfer manual. Pembayaran sekarang dialihkan ke <strong>simulasi gateway</strong> — setelah berhasil, metode pembayaran pesanan berubah menjadi simulasi gateway dan bukti transfer lama tidak lagi diperlukan.
                        </div>
                    @endif

                    @if ($order->payment_deadline_at)
                        <div class="mt-4 flex items-center gap-2.5 rounded-2xl border {{ $isExpired ? 'border-red-200 bg-red-50 text-red-700' : 'border-amber/30 bg-amber/10 text-amber-800' }} px-4 py-3 text-xs">
                            <x-icon name="clock" class="h-4 w-4 shrink-0" />
                            @if (! $isExpired)
                                <span>Selesaikan pembayaran sebelum <strong>{{ $order->payment_deadline_at->translatedFormat('d M Y, H:i') }} WIB</strong> (sisa <span data-countdown="{{ $order->payment_deadline_at->toIso8601String() }}" class="font-bold tabular-nums">{{ $order->payment_deadline_at->diffForHumans(null, true) }}</span>)</span>
                            @else
                                <span class="font-semibold">Batas waktu pembayaran sudah lewat. Pembayaran simulasi tidak lagi tersedia.</span>
                            @endif
                        </div>
                    @endif

                    @if ($isCancelled)
                        <div class="mt-4 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-xs font-semibold text-red-700">
                            Pesanan ini sudah dibatalkan sehingga pembayaran simulasi dikunci.
                        </div>
                    @endif

                    {{-- Rincian per bagian UMKM --}}
                    <div class="mt-6 rounded-2xl border border-forest/15 bg-ivory p-4">
                        <p class="text-sm font-semibold text-forest">Rincian tagihan per UMKM</p>
                        <p class="mt-0.5 text-xs text-muted">Satu pembayaran simulasi melunasi seluruh bagian di bawah ini sekaligus.</p>
                        <ul class="mt-3 space-y-2">
                            @foreach ($paymentParts as $part)
                                <li class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-white px-3.5 py-2.5 text-sm">
                                    <span class="flex items-center gap-2 font-medium text-charcoal">
                                        <x-icon name="store" class="h-4 w-4 text-forest" /> {{ $part['business_name'] }}
                                        @if ($part['is_paid'])
                                            <x-badge tone="forest">Sudah dibayar</x-badge>
                                        @else
                                            <x-badge tone="amber">Belum dibayar</x-badge>
                                        @endif
                                    </span>
                                    <span class="font-semibold text-forest">{{ rupiah($part['amount']) }}</span>
                                </li>
                            @endforeach
                        </ul>
                        <div class="mt-3 flex items-center justify-between gap-2 border-t border-line pt-3">
                            <span class="text-sm font-semibold text-charcoal">Total bayar (simulasi)</span>
                            <span class="font-serif text-2xl text-forest">{{ rupiah($totalDue) }}</span>
                        </div>
                        @if ($totalDue < $totalPayable)
                            <p class="mt-1 text-right text-xs text-muted">Total seluruh bagian {{ rupiah($totalPayable) }} — sebagian sudah dibayar sebelumnya.</p>
                        @endif
                    </div>

                    <form
                        id="gateway-simulation-form"
                        method="POST"
                        action="{{ route('orders.gateway-simulation.pay', $order) }}"
                        class="mt-6 space-y-6"
                        x-data="{
                            channel: @js(old('channel', 'qris')),
                            codes: @js(collect($channels)->mapWithKeys(fn ($v, $k) => [$k => $v['code']])),
                            copied: false,
                            clickedOutcome: '',
                            submitting: false,
                        }"
                        @submit="submitting = true"
                    >
                        @csrf
                        <input type="hidden" name="outcome" :value="clickedOutcome">

                        <div>
                            <p class="label">Pilih kanal simulasi gateway</p>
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
                                <p class="text-[11px] font-bold uppercase tracking-wider text-muted">Kode referensi simulasi</p>
                                <p class="mt-0.5 font-mono text-lg font-bold text-forest" x-text="codes[channel]"></p>
                            </div>
                            <button type="button" @click="navigator.clipboard?.writeText(codes[channel]); copied = true; setTimeout(() => copied = false, 2000)" class="btn-outline bg-white px-3.5 py-2 text-xs">
                                <x-icon name="copy" class="h-3.5 w-3.5" />
                                <span x-text="copied ? 'Tersalin!' : 'Salin kode'">Salin kode</span>
                            </button>
                        </div>

                        <div class="flex flex-wrap gap-3 border-t border-line pt-5">
                            <button
                                type="submit"
                                @click="clickedOutcome = 'success'"
                                @disabled($cannotPay)
                                :class="submitting ? 'pointer-events-none opacity-70' : ''"
                                class="btn-primary flex-1 py-3 text-sm disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <x-icon name="check-circle-2" class="h-4 w-4" />
                                <span x-text="submitting && clickedOutcome === 'success' ? 'Memproses pembayaran...' : 'Bayar (Simulasi)'">Bayar (Simulasi)</span>
                            </button>
                            <button
                                type="submit"
                                @click="clickedOutcome = 'cancelled'"
                                @disabled($cannotPay)
                                :class="submitting ? 'pointer-events-none opacity-70' : ''"
                                class="btn-outline px-5 py-3 text-sm disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <x-icon name="x-circle" class="h-4 w-4" />
                                <span x-text="submitting && clickedOutcome === 'cancelled' ? 'Membatalkan...' : 'Batalkan'">Batalkan</span>
                            </button>
                        </div>
                        <p class="text-center">
                            <button
                                type="submit"
                                @click="clickedOutcome = 'failed'"
                                @disabled($cannotPay)
                                class="text-xs font-medium text-muted underline-offset-2 hover:text-red-700 hover:underline disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                Simulasikan pembayaran gagal
                            </button>
                        </p>
                        <p class="rounded-xl bg-ivory px-3.5 py-2.5 text-xs leading-relaxed text-muted">
                            Membatalkan atau menggagalkan simulasi tidak membatalkan pesanan: pesanan tetap belum dibayar dan Anda bisa membuka halaman ini lagi untuk membayar sebelum batas waktu 24 jam.
                        </p>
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
                    @foreach ($paymentParts as $part)
                        <div class="flex justify-between gap-3">
                            <dt class="text-muted">{{ $part['business_name'] }}</dt>
                            <dd class="font-medium text-charcoal">{{ rupiah($part['amount']) }}</dd>
                        </div>
                    @endforeach
                    <div class="flex justify-between gap-3 border-t border-line pt-3 text-base">
                        <dt class="font-semibold text-charcoal">Total bayar</dt>
                        <dd class="font-serif text-2xl text-forest">{{ rupiah($totalDue) }}</dd>
                    </div>
                </dl>
                <p class="mt-5 flex items-start gap-2.5 rounded-2xl bg-sage/50 p-3.5 text-xs leading-relaxed text-forest">
                    <x-icon name="shield-check" class="mt-0.5 h-4 w-4 shrink-0" />
                    Pembayaran ini adalah simulasi gateway (bukan dana asli). Setelah berhasil, pembayaran tercatat lunas per bagian UMKM, UMKM dinotifikasi untuk memproses pesanan, dan nota PDF langsung tersedia di halaman pesanan.
                </p>
            </aside>
        </div>
    </div>
@endsection
