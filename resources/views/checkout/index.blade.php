@extends('layouts.app')

@section('title', 'Checkout — RANAYA')

@section('content')
    <div class="container-page py-10">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="eyebrow">Checkout</p>
                <h1 class="mt-2 font-serif text-4xl text-forest">Selesaikan pesanan</h1>
                <p class="mt-2 text-sm text-muted">Pilih metode bayar dan pengiriman. Ongkos kirim flat per UMKM untuk pengiriman diantar.</p>
            </div>
            <a href="{{ route('cart.index') }}" class="btn-outline"><x-icon name="arrow-left" class="h-4 w-4" /> Ubah keranjang</a>
        </div>

        <form method="POST" action="{{ route('checkout.store') }}" x-data="{
            payment: @js(old('payment_method', 'transfer')),
            delivery: @js(old('delivery_method', 'pickup')),
            businesses: {{ $grouped->count() }},
            fees: @js($shippingFees),
            money(value) {
                return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(value));
            },
            shippingPerBusiness() {
                if (this.delivery !== 'delivery') {
                    return 0;
                }

                return Number(this.payment === 'cod' ? this.fees.cod : this.fees.transfer);
            },
            shippingTotal() {
                return this.shippingPerBusiness() * this.businesses;
            },
            grandTotal() {
                return {{ (float) $total }} + this.shippingTotal();
            },
        }" class="mt-8 grid gap-6 lg:grid-cols-[1fr_21rem]">
            @csrf

            <div class="space-y-5">
                <section class="card reveal p-5">
                    <h2 class="font-serif text-xl text-forest">Produk yang dipesan</h2>
                    <div class="mt-4 space-y-4">
                        @foreach ($grouped as $businessId => $group)
                            @php $business = $group->first()['product']->business; @endphp
                            <div class="rounded-xl border border-line p-4">
                                <p class="flex items-center gap-2 text-sm font-semibold text-forest"><x-icon name="store" class="h-4 w-4" /> {{ $business->name }}</p>
                                <ul class="mt-3 space-y-2">
                                    @foreach ($group as $item)
                                        <li class="flex items-center justify-between gap-3 text-sm">
                                            <span class="text-charcoal/80">{{ $item['product']->name }} <span class="text-muted">× {{ $item['quantity'] }}</span></span>
                                            <span class="font-medium text-charcoal">{{ rupiah($item['subtotal']) }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                </section>

                <section class="card reveal p-5">
                    <h2 class="font-serif text-xl text-forest">Metode pembayaran</h2>
                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-4 transition-colors has-[:checked]:border-forest has-[:checked]:bg-sage/50">
                            <input type="radio" name="payment_method" value="transfer" x-model="payment" class="mt-0.5 h-4 w-4 text-forest focus:ring-forest/30" @checked(old('payment_method', 'transfer') === 'transfer')>
                            <span>
                                <span class="flex items-center gap-2 text-sm font-semibold text-charcoal"><x-icon name="banknote" class="h-4 w-4 text-forest" /> Transfer manual</span>
                                <span class="mt-1 block text-xs leading-relaxed text-muted">Bayar per UMKM dalam 24 jam, unggah bukti transfer untuk tiap bagian, lalu UMKM memverifikasi.</span>
                            </span>
                        </label>

                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-4 transition-colors has-[:checked]:border-forest has-[:checked]:bg-sage/50">
                            <input type="radio" name="payment_method" value="cod" x-model="payment" class="mt-0.5 h-4 w-4 text-forest focus:ring-forest/30" @checked(old('payment_method') === 'cod')>
                            <span>
                                <span class="flex items-center gap-2 text-sm font-semibold text-charcoal"><x-icon name="hand-coins" class="h-4 w-4 text-forest" /> COD</span>
                                <span class="mt-1 block text-xs leading-relaxed text-muted">Bayar langsung saat pesanan diambil atau diantar.</span>
                            </span>
                        </label>
                    </div>
                    @error('payment_method')<p class="error-text">{{ $message }}</p>@enderror
                    <p class="mt-3 rounded-xl bg-ivory px-3.5 py-2.5 text-xs leading-relaxed text-muted">
                        Satu pesanan bisa berisi beberapa UMKM. Pembayaran dilakukan per UMKM: transfer dan unggah bukti untuk tiap bagian.
                    </p>
                </section>

                <section class="card reveal p-5">
                    <h2 class="font-serif text-xl text-forest">Metode pengiriman</h2>
                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-4 transition-colors has-[:checked]:border-forest has-[:checked]:bg-sage/50">
                            <input type="radio" name="delivery_method" value="pickup" x-model="delivery" class="mt-0.5 h-4 w-4 text-forest focus:ring-forest/30">
                            <span>
                                <span class="flex items-center gap-2 text-sm font-semibold text-charcoal"><x-icon name="store" class="h-4 w-4 text-forest" /> Ambil sendiri</span>
                                <span class="mt-1 block text-xs leading-relaxed text-muted">Ambil pesanan di tempat UMKM di area Bogor.</span>
                            </span>
                        </label>

                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-4 transition-colors has-[:checked]:border-forest has-[:checked]:bg-sage/50">
                            <input type="radio" name="delivery_method" value="delivery" x-model="delivery" class="mt-0.5 h-4 w-4 text-forest focus:ring-forest/30">
                            <span>
                                <span class="flex items-center gap-2 text-sm font-semibold text-charcoal"><x-icon name="truck" class="h-4 w-4 text-forest" /> Diantar UMKM</span>
                                <span class="mt-1 block text-xs leading-relaxed text-muted">UMKM mengantar sendiri ke alamat Anda di area Bogor.</span>
                            </span>
                        </label>
                    </div>
                    @error('delivery_method')<p class="error-text">{{ $message }}</p>@enderror

                    <div x-cloak x-show="delivery === 'delivery'" x-transition class="mt-4">
                        <label for="shipping_address" class="label">Alamat pengiriman</label>
                        <textarea id="shipping_address" name="shipping_address" rows="3" class="input" placeholder="Nama penerima, alamat lengkap, patokan, dan nomor HP">{{ old('shipping_address') }}</textarea>
                        @error('shipping_address')<p class="error-text">{{ $message }}</p>@enderror
                    </div>

                    <p class="mt-4 rounded-xl bg-ivory px-3.5 py-2.5 text-xs leading-relaxed text-muted">
                        Ambil sendiri gratis. Pengiriman diantar dikenakan ongkos kirim flat per UMKM: Rp {{ number_format($shippingFees['transfer'] ?? 15000, 0, ',', '.') }} untuk transfer dan Rp {{ number_format($shippingFees['cod'] ?? 10000, 0, ',', '.') }} untuk COD.
                    </p>
                </section>

                <section class="card reveal p-5">
                    <label for="notes" class="label">Catatan pesanan <span class="font-normal text-muted">(opsional)</span></label>
                    <textarea id="notes" name="notes" rows="3" class="input" placeholder="Contoh: tanpa kacang, tulis ucapan selamat, atau instruksi pengiriman.">{{ old('notes') }}</textarea>
                    @error('notes')<p class="error-text">{{ $message }}</p>@enderror
                </section>
            </div>

            <aside class="lg:sticky lg:top-24 lg:self-start">
                <div class="card reveal p-5">
                    <h2 class="font-serif text-xl text-forest">Total pembayaran</h2>
                    <dl class="mt-4 space-y-2 text-sm">
                        <div class="flex justify-between gap-4">
                            <dt class="text-muted">Jumlah item</dt>
                            <dd class="font-medium text-charcoal">{{ $grouped->flatten(1)->sum('quantity') }}</dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-muted">Dari UMKM</dt>
                            <dd class="font-medium text-charcoal">{{ $grouped->count() }} usaha</dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-muted">Subtotal produk</dt>
                            <dd class="font-medium text-charcoal">{{ rupiah($total) }}</dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-muted">Ongkos kirim</dt>
                            <dd class="text-right font-medium text-charcoal">
                                <span x-text="money(shippingTotal())"></span>
                                <span class="block text-[11px] font-normal text-muted" x-show="delivery === 'delivery'" x-cloak x-text="'flat ' + money(shippingPerBusiness()) + ' × ' + businesses + ' UMKM'"></span>
                                <span class="block text-[11px] font-normal text-muted" x-show="delivery === 'pickup'" x-cloak>Gratis</span>
                            </dd>
                        </div>
                        <div class="flex justify-between gap-4 border-t border-line pt-3 text-base">
                            <dt class="font-semibold text-charcoal">Total</dt>
                            <dd class="font-semibold text-forest" x-text="money(grandTotal())">{{ rupiah($total) }}</dd>
                        </div>
                    </dl>

                    <button type="submit" class="btn-primary mt-5 w-full">Buat pesanan</button>
                    <p class="mt-3 text-xs leading-relaxed text-muted">Stok berkurang otomatis setelah pesanan dibuat. Status dan pembayaran dilacak per UMKM.</p>
                </div>
            </aside>
        </form>
    </div>
@endsection
