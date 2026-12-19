@extends('layouts.app')

@section('title', 'Checkout Produk — RANAYA')

@section('content')
    <div class="container-page py-10">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="eyebrow">Checkout Fokus Produk</p>
                <h1 class="mt-2 font-serif text-3xl text-forest sm:text-4xl">Selesaikan pesanan</h1>
                <p class="mt-2 text-sm text-muted">Fokus pada 1 produk pilihan Anda untuk akurasi produksi &amp; pengiriman.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('cart.index') }}" class="btn-outline text-xs"><x-icon name="arrow-left" class="h-4 w-4" /> Keranjang ({{ $savedOtherCount > 0 ? '+'.$savedOtherCount.' tersimpan' : 'Daftar' }})</a>
            </div>
        </div>

        <ol class="mt-6 grid grid-cols-3 gap-3 rounded-2xl border border-line bg-white p-4 text-xs">
            <li class="flex items-center gap-2 font-semibold text-forest"><span class="flex h-6 w-6 items-center justify-center rounded-full bg-forest text-[11px] text-ivory">1</span> Produk &amp; Pengiriman</li>
            <li class="flex items-center gap-2 font-semibold text-forest"><span class="flex h-6 w-6 items-center justify-center rounded-full bg-sage text-[11px] text-forest">2</span> Metode Pembayaran</li>
            <li class="flex items-center gap-2 text-muted"><span class="flex h-6 w-6 items-center justify-center rounded-full bg-ivory text-[11px] text-muted">3</span> Bayar via Simulasi Gateway &amp; Pantau</li>
        </ol>

        @if ($savedOtherCount > 0)
            <p class="mt-4 rounded-xl border border-forest/20 bg-sage/40 px-4 py-2.5 text-xs text-forest">
                Checkout ini memproses <strong>{{ $focusedItem['product']->name }}</strong>. Sebanyak {{ $savedOtherCount }} produk lain di keranjang tetap tersimpan aman untuk dibeli terpisah.
            </p>
        @endif

        @php
            $cartQty = (int) ($cartQty ?? ($focusedItem['cart_quantity'] ?? $focusedItem['quantity']));
            $maxCheckoutQty = (int) ($maxCheckoutQty ?? max(1, min($cartQty, (int) $focusedItem['available_stock'])));
        @endphp

        <div class="mt-6 grid gap-6 lg:grid-cols-[1fr_24rem]">
            <form id="checkout-main-form" method="POST" action="{{ route('checkout.store') }}" x-data="{
                payment: @js(in_array(old('payment_method'), ['sandbox', 'cod'], true) ? old('payment_method') : ''),
                delivery: @js(old('delivery_method', 'pickup')),
                selectedAddressId: @js((string) old('address_id', $defaultAddress?->id ?? '')),
                addressShippingMap: @js($addressShippingMap),
                businesses: {{ $shippingBusinessCount }},
                fees: @js($shippingFees),
                unitPrice: {{ (float) $focusedItem['unit_price'] }},
                qty: {{ (int) old('checkout_qty', $focusedItem['quantity']) }},
                maxQty: {{ $maxCheckoutQty }},
                cartQty: {{ $cartQty }},
                voucher: @js($voucher ? [
                    'code' => $voucher->code,
                    'type' => $voucher->type,
                    'value' => (float) $voucher->value,
                    'min_order' => (float) $voucher->min_order,
                    'max_discount' => $voucher->max_discount !== null ? (float) $voucher->max_discount : null,
                ] : null),
                eligibleSubtotalByQty: @js($voucherBasis['eligible_subtotal_by_qty'] ?? []),
                eligibleSubtotalPerUnit: {{ (float) ($voucherBasis['eligible_subtotal_per_unit'] ?? 0) }},
                eligibleShippingFallback: @js($eligibleShippingFallback ?? ['transfer' => 0, 'sandbox' => 0, 'cod' => 0]),
                storageKey: @js('ranaya:checkout:'.$focusedItem['key']),
                money(value) {
                    return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(value));
                },
                round2(value) {
                    // FR-40: uang rupiah bulat, sama dengan pembulatan server.
                    return Math.round(Number(value) || 0);
                },
                clampedQty() {
                    return Math.max(1, Math.min(this.maxQty, Number(this.qty || 1)));
                },
                subtotal() {
                    return this.unitPrice * this.clampedQty();
                },
                eligibleSubtotal() {
                    const q = this.clampedQty();
                    if (this.eligibleSubtotalByQty && this.eligibleSubtotalByQty[q] !== undefined) {
                        return Number(this.eligibleSubtotalByQty[q]);
                    }
                    return this.round2(this.eligibleSubtotalPerUnit * q);
                },
                eligibleShipping() {
                    if (this.delivery !== 'delivery') {
                        return 0;
                    }
                    if (this.selectedAddressId && this.addressShippingMap[this.selectedAddressId]?.eligible) {
                        return Number(this.addressShippingMap[this.selectedAddressId].eligible[this.payment] ?? 0);
                    }
                    return Number(this.eligibleShippingFallback[this.payment] ?? 0);
                },
                shippingPerBusiness() {
                    if (this.delivery !== 'delivery') {
                        return 0;
                    }
                    return Number(this.payment === 'cod' ? this.fees.cod : (this.fees.sandbox ?? this.fees.transfer ?? 15000));
                },
                shippingTotal() {
                    if (this.delivery !== 'delivery') {
                        return 0;
                    }
                    if (this.selectedAddressId && this.addressShippingMap[this.selectedAddressId]) {
                        return Number(this.addressShippingMap[this.selectedAddressId][this.payment] ?? (this.shippingPerBusiness() * this.businesses));
                    }
                    return this.shippingPerBusiness() * this.businesses;
                },
                discountAmount() {
                    if (!this.voucher) {
                        return 0;
                    }
                    // Basis eligible dari server (sama dengan perhitungan final
                    // OrderService) — bukan subtotal/ongkir penuh.
                    const eligible = this.eligibleSubtotal();
                    if (eligible + 1e-9 < this.voucher.min_order) {
                        return 0;
                    }
                    if (this.voucher.type === 'free_shipping') {
                        const ship = this.eligibleShipping();
                        if (ship <= 0) return 0;
                        const cap = this.voucher.value > 0 ? this.voucher.value : ship;
                        return this.round2(Math.min(cap, ship));
                    }
                    if (this.voucher.type === 'percent') {
                        let d = eligible * (this.voucher.value / 100);
                        if (this.voucher.max_discount !== null) {
                            d = Math.min(d, this.voucher.max_discount);
                        }
                        return this.round2(Math.min(d, eligible));
                    }
                    return this.round2(Math.min(this.voucher.value, eligible));
                },
                selectedDistanceKm() {
                    if (this.delivery !== 'delivery' || !this.selectedAddressId || !this.addressShippingMap[this.selectedAddressId]) {
                        return null;
                    }
                    return this.addressShippingMap[this.selectedAddressId].distance_km ?? null;
                },
                grandTotal() {
                    return Math.max(0, (this.subtotal() + this.shippingTotal()) - this.discountAmount());
                },
                persistSelections() {
                    try {
                        sessionStorage.setItem(this.storageKey, JSON.stringify({
                            delivery: this.delivery,
                            payment: this.payment,
                            qty: this.clampedQty(),
                            addressId: this.selectedAddressId,
                            shippingAddress: document.getElementById('shipping_address')?.value ?? '',
                            notes: document.getElementById('notes')?.value ?? '',
                        }));
                    } catch (e) {}
                },
                restoreSelections() {
                    let saved = null;
                    try {
                        saved = JSON.parse(sessionStorage.getItem(this.storageKey) || 'null');
                    } catch (e) {}
                    if (!saved) {
                        return;
                    }
                    if (['pickup', 'delivery'].includes(saved.delivery)) {
                        this.delivery = saved.delivery;
                    }
                    // FR-42: metode pembayaran tidak dipulihkan dari
                    // sesi — pembeli selalu memilih sendiri secara
                    // eksplisit (simulasi tidak tercentang bawaan).
                    if (saved.qty) {
                        this.qty = Math.max(1, Math.min(this.maxQty, Number(saved.qty) || 1));
                    }
                    if (saved.addressId !== undefined && saved.addressId !== null) {
                        this.selectedAddressId = String(saved.addressId);
                    }
                    this.$nextTick(() => {
                        const addressField = document.getElementById('shipping_address');
                        if (addressField && saved.shippingAddress) {
                            addressField.value = saved.shippingAddress;
                        }
                        const notesField = document.getElementById('notes');
                        if (notesField && saved.notes) {
                            notesField.value = saved.notes;
                        }
                    });
                },
                clearSelections() {
                    try {
                        sessionStorage.removeItem(this.storageKey);
                    } catch (e) {}
                },
                syncTotals() {
                    this.persistSelections();
                    window.dispatchEvent(new CustomEvent('checkout:totals', {
                        detail: {
                            qty: this.qty,
                            subtotal: this.subtotal(),
                            discount: this.discountAmount(),
                            shipping: this.shippingTotal(),
                            distanceKm: this.selectedDistanceKm(),
                            delivery: this.delivery,
                            grand: this.grandTotal(),
                        }
                    }));
                }
            }" x-init="restoreSelections(); $nextTick(() => syncTotals())" @change="syncTotals()" @submit="clearSelections()" class="space-y-5">
                @csrf
                <section class="card reveal p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-serif text-xl text-forest">Produk yang dibeli</h2>
                        @php $focusedBusiness = ($focusedItem['bundle'] ?? null)?->business ?? $focusedItem['product']->business; @endphp
                        <a href="{{ route('businesses.show', $focusedBusiness) }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-forest hover:underline">
                            <x-icon name="store" class="h-3.5 w-3.5" /> {{ $focusedBusiness->name }}
                        </a>
                    </div>

                    <div class="mt-4 flex flex-col gap-4 rounded-2xl border border-line bg-ivory/60 p-4 sm:flex-row sm:items-center">
                        @php $focusedBundle = $focusedItem['bundle'] ?? null; @endphp
                        <a href="{{ $focusedBundle ? route('businesses.show', $focusedBundle->business) : route('products.show', $focusedItem['product']) }}" class="h-20 w-24 shrink-0 overflow-hidden rounded-xl border border-line bg-white">
                            <x-product-image :product="$focusedItem['product']" class="h-full w-full object-cover" />
                        </a>
                        <div class="min-w-0 flex-1">
                            @if ($focusedBundle)
                                <p class="inline-flex items-center gap-1.5 rounded-full bg-amber/20 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-forest">Paket bundling</p>
                                <a href="{{ route('businesses.show', $focusedBundle->business) }}" class="mt-1 block font-serif text-lg text-forest hover:underline">{{ $focusedBundle->name }}</a>
                                <p class="mt-0.5 text-xs text-muted">
                                    @foreach ($focusedBundle->items as $bundleItem)
                                        {{ $bundleItem->product?->name }} × {{ $bundleItem->quantity }}@if (! $loop->last), @endif
                                    @endforeach
                                </p>
                            @else
                                <a href="{{ route('products.show', $focusedItem['product']) }}" class="font-serif text-lg text-forest hover:underline">{{ $focusedItem['product']->name }}</a>
                                @if ($focusedItem['variant'])
                                    <p class="mt-0.5 text-xs font-medium text-forest">Varian: {{ $focusedItem['variant']->name }}</p>
                                @endif
                            @endif
                            <p class="mt-1 text-xs text-muted">{{ rupiah($focusedItem['unit_price']) }} / {{ $focusedBundle ? 'paket' : 'item' }} · stok tersedia {{ $focusedItem['available_stock'] }}</p>

                            <div class="mt-3 flex flex-wrap items-center gap-3">
                                <div class="flex items-center rounded-xl border border-line bg-white">
                                    <button type="button" @click="qty = Math.max(1, qty - 1); syncTotals()" class="flex h-8 w-8 items-center justify-center text-forest hover:bg-ivory" aria-label="Kurangi jumlah checkout"><x-icon name="minus" class="h-3.5 w-3.5" /></button>
                                    <input type="number" name="checkout_qty" x-model.number="qty" min="1" max="{{ $maxCheckoutQty }}" @input="qty = Math.max(1, Math.min(maxQty, Number(qty || 1))); syncTotals()" class="h-8 w-12 border-x border-line text-center text-xs font-bold text-charcoal focus:outline-none">
                                    <button type="button" @click="qty = Math.min(maxQty, qty + 1); syncTotals()" class="flex h-8 w-8 items-center justify-center text-forest hover:bg-ivory" aria-label="Tambah jumlah checkout"><x-icon name="plus" class="h-3.5 w-3.5" /></button>
                                </div>
                                @if ($cartQty > 1)
                                    @php $remainingAfterCheckout = $cartQty - (int) old('checkout_qty', $focusedItem['quantity']); @endphp
                                    <span class="rounded-full bg-sage/60 px-2.5 py-1 text-[11px] font-medium text-forest" x-text="(cartQty - qty) > 0 ? 'Sisa ' + (cartQty - qty) + ' tetap di keranjang' : 'Semua (' + cartQty + ') di keranjang dibeli'">
                                        {{ $remainingAfterCheckout > 0 ? 'Sisa '.$remainingAfterCheckout.' tetap di keranjang' : 'Semua ('.$cartQty.') di keranjang dibeli' }}
                                    </span>
                                @endif
                            </div>
                        </div>
                        <p class="text-lg font-semibold text-forest" x-text="money(subtotal())">{{ rupiah($focusedItem['subtotal']) }}</p>
                    </div>
                </section>

                <section class="card reveal p-5">
                    <h2 class="font-serif text-xl text-forest">Metode pengiriman</h2>
                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-4 transition-colors has-[:checked]:border-forest has-[:checked]:bg-sage/50">
                            <input type="radio" name="delivery_method" value="pickup" x-model="delivery" class="mt-0.5 h-4 w-4 text-forest focus:ring-forest/30">
                            <span>
                                <span class="flex items-center gap-2 text-sm font-semibold text-charcoal"><x-icon name="store" class="h-4 w-4 text-forest" /> Ambil sendiri</span>
                                <span class="mt-1 block text-xs leading-relaxed text-muted">Ambil langsung di lokasi UMKM area Bogor (Gratis ongkir).</span>
                            </span>
                        </label>

                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-4 transition-colors has-[:checked]:border-forest has-[:checked]:bg-sage/50">
                            <input type="radio" name="delivery_method" value="delivery" x-model="delivery" class="mt-0.5 h-4 w-4 text-forest focus:ring-forest/30">
                            <span>
                                <span class="flex items-center gap-2 text-sm font-semibold text-charcoal"><x-icon name="truck" class="h-4 w-4 text-forest" /> Diantar UMKM</span>
                                <span class="mt-1 block text-xs leading-relaxed text-muted">UMKM mengantar ke alamat Anda di Bogor.</span>
                            </span>
                        </label>
                    </div>
                    @error('delivery_method')<p class="error-text">{{ $message }}</p>@enderror

                    <div x-cloak x-show="delivery === 'delivery'" x-transition class="mt-4 space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <label for="address_id" class="label mb-0">Buku alamat tersimpan</label>
                            <a href="{{ route('profile.edit', ['redirect' => 'checkout']) }}" class="link text-xs">Kelola / tambah alamat</a>
                        </div>
                        @if ($addresses->isNotEmpty())
                            <div>
                                <select id="address_id" name="address_id" x-model="selectedAddressId" class="input">
                                    <option value="">Ketik alamat manual di bawah</option>
                                    @foreach ($addresses as $address)
                                        <option value="{{ $address->id }}">{{ $address->label }} — {{ $address->recipient_name }} ({{ $address->address }})</option>
                                    @endforeach
                                </select>
                            </div>
                        @else
                            <p class="rounded-xl bg-ivory px-3 py-2 text-xs text-muted">Belum ada alamat tersimpan. Anda dapat mengetik alamat di bawah atau menambahkan pin peta lewat tautan di atas.</p>
                        @endif

                        <div x-show="selectedAddressId === ''" x-cloak>
                            <label for="shipping_address" class="label">Alamat pengiriman manual</label>
                            <textarea id="shipping_address" name="shipping_address" :disabled="selectedAddressId !== ''" rows="3" class="input" placeholder="Nama penerima, alamat lengkap, patokan, dan nomor HP">{{ old('shipping_address', $addresses->isEmpty() ? $fallbackAddressText : '') }}</textarea>
                            @error('shipping_address')<p class="error-text">{{ $message }}</p>@enderror
                        </div>
                        <template x-if="selectedAddressId && addressShippingMap[selectedAddressId]?.distances?.length">
                            <div class="rounded-xl bg-sage/30 px-3 py-2 text-xs text-forest">
                                <p class="font-medium">Estimasi jarak pengiriman per UMKM:</p>
                                <ul class="mt-1 space-y-0.5">
                                    <template x-for="d in addressShippingMap[selectedAddressId].distances" :key="d.name">
                                        <li x-text="d.name + ': ' + d.km + ' km'"></li>
                                    </template>
                                </ul>
                            </div>
                        </template>
                    </div>

                    <p class="mt-4 rounded-xl bg-ivory px-3.5 py-2.5 text-xs leading-relaxed text-muted">
                        Ambil sendiri gratis. Ongkos kirim flat per UMKM: Rp {{ number_format($shippingFees['sandbox'] ?? $shippingFees['transfer'] ?? 15000, 0, ',', '.') }} (simulasi gateway) dan Rp {{ number_format($shippingFees['cod'] ?? 10000, 0, ',', '.') }} (COD), atau otomatis berbasis jarak (dasar Rp {{ number_format($shippingBaseFee ?? 8000, 0, ',', '.') }} + Rp {{ number_format($shippingPerKmFee ?? 2000, 0, ',', '.') }}/km, maks. Rp 50.000/UMKM) bila alamat memakai pin peta.
                    </p>
                </section>

                <section class="card reveal p-5">
                    <h2 class="font-serif text-xl text-forest">Metode pembayaran</h2>
                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        @if ($sandboxEnabled)
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-4 transition-colors has-[:checked]:border-forest has-[:checked]:bg-sage/50">
                            <input type="radio" name="payment_method" value="sandbox" x-model="payment" class="mt-0.5 h-4 w-4 text-forest focus:ring-forest/30" @checked(old('payment_method') === 'sandbox')>
                            <span>
                                <span class="flex flex-wrap items-center gap-1.5 text-sm font-semibold text-charcoal"><x-icon name="credit-card" class="h-4 w-4 text-forest" /> RANAYA Pay (Simulasi Gateway — Demo)</span>
                                <span class="mt-1 inline-block rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-800">Simulasi gateway — bukan dana asli</span>
                                <span class="mt-1 block text-xs leading-relaxed text-muted">Bayar langsung lewat simulasi gateway setelah pesanan dibuat: semua bagian UMKM langsung lunas dan nota terbuka. Batas bayar 24 jam.</span>
                            </span>
                        </label>
                        @else
                        <p class="rounded-xl bg-ivory px-3.5 py-3 text-xs leading-relaxed text-muted">Pembayaran prabayar simulasi gateway sedang tidak tersedia di lingkungan ini. Silakan gunakan COD.</p>
                        @endif

                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-4 transition-colors has-[:checked]:border-forest has-[:checked]:bg-sage/50">
                            <input type="radio" name="payment_method" value="cod" x-model="payment" class="mt-0.5 h-4 w-4 text-forest focus:ring-forest/30" @checked(old('payment_method') === 'cod')>
                            <span>
                                <span class="flex items-center gap-1.5 text-sm font-semibold text-charcoal"><x-icon name="hand-coins" class="h-4 w-4 text-forest" /> COD</span>
                                <span class="mt-1 block text-xs leading-relaxed text-muted">Bayar tunai langsung saat pesanan diambil atau diantar.</span>
                            </span>
                        </label>
                    </div>
                    @error('payment_method')<p class="error-text">{{ $message }}</p>@enderror
                </section>

                <section class="card reveal p-5">
                    <label for="notes" class="label">Catatan untuk penjual <span class="font-normal text-muted">(opsional)</span></label>
                    <textarea id="notes" name="notes" rows="3" class="input" placeholder="Contoh: tanpa kacang, tulis ucapan selamat, atau instruksi pengantaran.">{{ old('notes') }}</textarea>
                    @error('notes')<p class="error-text">{{ $message }}</p>@enderror
                </section>
            </form>

            <aside class="space-y-4 lg:sticky lg:top-24 lg:self-start">
                <div class="card reveal p-5">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="font-serif text-xl text-forest">Voucher &amp; Gratis Ongkir</h2>
                        <span class="rounded-full bg-sage/70 px-2 py-0.5 text-[10px] font-bold text-forest">{{ $eligibleVouchers->count() }} promo</span>
                    </div>

                    @if ($voucher)
                        <div class="mt-3 flex items-center justify-between gap-2 rounded-xl border border-forest/25 bg-sage/50 px-3.5 py-3 text-xs">
                            <div>
                                <div class="flex items-center gap-1.5">
                                    <span class="font-bold text-forest">{{ $voucher->code }}</span>
                                    <span class="rounded bg-white px-1.5 py-0.5 text-[10px] font-semibold text-forest">{{ $voucher->typeLabel() }}</span>
                                </div>
                                <p class="mt-0.5 text-charcoal/80">{{ $voucher->name }} · {{ $voucher->benefitLabel() }}</p>
                            </div>
                            <form method="POST" action="{{ route('cart.voucher.remove') }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-xs font-semibold text-red-600 hover:underline">Lepas</button>
                            </form>
                        </div>
                    @else
                        @if ($eligibleVouchers->isNotEmpty())
                            <div class="mt-3 space-y-2">
                                @foreach ($eligibleVouchers as $avail)
                                    @php $meetsMin = (float) ($eligibleSubtotalByVoucher[$avail->id] ?? 0) >= (float) $avail->min_order; @endphp
                                    <form method="POST" action="{{ route('cart.voucher.apply') }}" class="rounded-xl border {{ $meetsMin ? 'border-forest/25 bg-ivory/60' : 'border-line bg-white opacity-75' }} p-3">
                                        @csrf
                                        <input type="hidden" name="voucher_code" value="{{ $avail->code }}">
                                        <div class="flex items-start justify-between gap-2">
                                            <div class="min-w-0">
                                                <div class="flex flex-wrap items-center gap-1.5">
                                                    <span class="rounded bg-forest/10 px-1.5 py-0.5 text-[10px] font-bold text-forest">{{ $avail->typeLabel() }}</span>
                                                    <span class="font-mono text-[11px] font-semibold text-charcoal">{{ $avail->code }}</span>
                                                </div>
                                                <p class="mt-1 text-xs font-semibold text-forest">{{ $avail->benefitLabel() }}</p>
                                                <p class="text-[11px] text-muted">
                                                    {{ (float) $avail->min_order > 0 ? 'Min. belanja '.rupiah($avail->min_order) : 'Tanpa minimal belanja' }}
                                                    @if ($avail->business_id === null)
                                                        · Promo Platform
                                                    @endif
                                                </p>
                                            </div>
                                            <button type="submit" @disabled(! $meetsMin) class="{{ $meetsMin ? 'btn-primary px-2.5 py-1.5 text-[11px]' : 'cursor-not-allowed rounded-lg border border-line bg-ivory px-2 py-1 text-[10px] font-medium text-muted' }}">
                                                {{ $meetsMin ? 'Pakai' : 'Belum cukup' }}
                                            </button>
                                        </div>
                                    </form>
                                @endforeach
                            </div>
                        @endif

                        <form method="POST" action="{{ route('cart.voucher.apply') }}" class="mt-3 flex gap-2 border-t border-line pt-3">
                            @csrf
                            <input type="text" name="voucher_code" value="{{ old('voucher_code') }}" class="input text-xs uppercase" placeholder="Punya kode lain? Ketik di sini" aria-label="Kode voucher">
                            <button type="submit" class="btn-outline shrink-0 px-3 py-2 text-xs">Pakai</button>
                        </form>
                        @error('voucher_code')<p class="error-text">{{ $message }}</p>@enderror
                    @endif
                </div>

                <div class="card reveal p-5" x-data="{
                    qty: {{ (int) old('checkout_qty', $focusedItem['quantity']) }},
                    subtotal: {{ (float) $total }},
                    discount: {{ (float) $discount }},
                    shipping: 0,
                    distanceKm: null,
                    delivery: @js(old('delivery_method', 'pickup')),
                    grand: {{ (float) max(0, $total - $discount) }},
                    voucherType: @js($voucher?->type ?? ''),
                    voucherCode: @js($voucher?->code ?? ''),
                    money(v) { return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(v)); },
                }" @checkout:totals.window="qty = $event.detail.qty; subtotal = $event.detail.subtotal; discount = $event.detail.discount; shipping = $event.detail.shipping; distanceKm = $event.detail.distanceKm; delivery = $event.detail.delivery; grand = $event.detail.grand">
                    <h2 class="font-serif text-xl text-forest">Ringkasan pembayaran</h2>
                    <dl class="mt-4 space-y-2.5 text-sm">
                        <div class="flex justify-between gap-4">
                            <dt class="text-muted">Subtotal (<span x-text="qty">{{ $focusedItem['quantity'] }}</span> item)</dt>
                            <dd class="font-medium text-charcoal" x-text="money(subtotal)">{{ rupiah($total) }}</dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-muted">Ongkos kirim</dt>
                            <dd class="text-right font-medium text-charcoal">
                                <span x-text="money(shipping)"></span>
                                <span class="block text-[11px] font-normal text-muted" x-show="delivery === 'delivery' && distanceKm !== null" x-cloak x-text="'~' + distanceKm + ' km'"></span>
                                <span class="block text-[11px] font-normal text-muted" x-show="delivery === 'pickup'" x-cloak>Gratis</span>
                            </dd>
                        </div>
                        <div x-show="discount > 0" x-cloak class="flex justify-between gap-4 text-forest">
                            <dt x-text="voucherType === 'free_shipping' ? 'Gratis Ongkir (' + voucherCode + ')' : 'Voucher (' + voucherCode + ')'"></dt>
                            <dd class="font-medium" x-text="'−' + money(discount)">−{{ rupiah($discount) }}</dd>
                        </div>
                        <div x-show="voucherType === 'free_shipping' && delivery === 'pickup'" x-cloak class="rounded-lg bg-amber/10 px-2.5 py-1.5 text-[11px] text-amber-800">
                            Voucher Gratis Ongkir aktif bila memilih pengiriman <strong>Diantar UMKM</strong>.
                        </div>
                        <div class="flex justify-between gap-4 border-t border-line pt-3 text-base">
                            <dt class="font-semibold text-charcoal">Total bayar</dt>
                            <dd class="font-serif text-2xl text-forest" x-text="money(grand)">{{ rupiah(max(0, $total - $discount)) }}</dd>
                        </div>
                    </dl>

                    <button type="submit" form="checkout-main-form" class="btn-primary mt-5 w-full">
                        Buat pesanan <x-icon name="check" class="h-4 w-4" />
                    </button>

                    <form method="POST" action="{{ route('chat.start', $focusedItem['product']->business) }}" class="mt-2.5">
                        @csrf
                        <input type="hidden" name="product_id" value="{{ $focusedItem['product']->id }}">
                        <button type="submit" class="btn-outline w-full py-2 text-xs">
                            <x-icon name="message-circle" class="h-3.5 w-3.5" /> Tanya UMKM tentang produk ini
                        </button>
                    </form>

                    <p class="mt-3 flex items-start gap-2 text-xs leading-relaxed text-muted">
                        <x-icon name="shield-check" class="mt-0.5 h-4 w-4 shrink-0 text-forest" />
                        Pembayaran prabayar memakai simulasi gateway (bukan dana asli) dan tercatat per bagian UMKM; transaksi diawasi sistem komplain &amp; refund RANAYA.
                    </p>
                </div>
            </aside>
        </div>
    </div>
@endsection
