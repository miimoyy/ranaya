@extends('layouts.app')

@section('title', 'Keranjang — RANAYA')

@section('content')
    <div class="container-page py-10">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="eyebrow">Keranjang</p>
                <h1 class="mt-2 font-serif text-4xl text-forest">Siap dipesan</h1>
                <p class="mt-2 text-sm text-muted">{{ $items->sum('quantity') }} item dari {{ $grouped->count() }} UMKM.</p>
            </div>
            <a href="{{ route('catalog.index') }}" class="btn-outline"><x-icon name="arrow-left" class="h-4 w-4" /> Lanjut belanja</a>
        </div>

        @if ($items->isEmpty())
            <div class="mt-8">
                <x-empty-state icon="shopping-bag" title="Keranjang masih kosong" description="Jelajahi katalog dan tambahkan produk UMKM favorit Anda.">
                    <x-slot:action>
                        <a href="{{ route('catalog.index') }}" class="btn-primary">Mulai belanja</a>
                    </x-slot:action>
                </x-empty-state>
            </div>
        @else
            <div class="mt-8 grid gap-6 lg:grid-cols-[1fr_22rem]">
                <div class="space-y-4">
                    <form method="POST" action="{{ route('cart.select') }}" id="cart-select-form" class="card flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
                        @csrf
                        <p class="text-xs text-muted">Centang item yang ingin diproses ke checkout ({{ $selectedCount }} item dipilih).</p>
                        <button type="submit" class="btn-outline px-3 py-1.5 text-xs">Simpan pilihan checkout</button>
                    </form>

                    @foreach ($grouped as $businessId => $group)
                        @php $business = $group->first()['product']->business; @endphp
                        <section class="card reveal overflow-hidden">
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-5 py-4">
                                <a href="{{ route('businesses.show', $business) }}" class="flex items-center gap-2 text-sm font-semibold text-forest hover:underline">
                                    <x-icon name="store" class="h-4 w-4" /> {{ $business->name }}
                                </a>
                                <span class="text-xs text-muted">{{ $group->sum('quantity') }} item</span>
                            </div>

                            <div class="divide-y divide-line/70">
                                @foreach ($group as $item)
                                    <div class="flex flex-col gap-4 px-5 py-4 sm:flex-row sm:items-center">
                                        <input form="cart-select-form" type="checkbox" name="selected_keys[]" value="{{ $item['key'] }}" class="h-4 w-4 shrink-0 rounded border-line text-forest focus:ring-forest/30" @checked($item['selected']) aria-label="Pilih {{ $item['product']->name }}">

                                        <a href="{{ route('products.show', $item['product']) }}" class="h-20 w-24 shrink-0 overflow-hidden rounded-xl border border-line">
                                            <x-product-image :product="$item['product']" class="h-full w-full object-cover" />
                                        </a>

                                        <div class="min-w-0 flex-1">
                                            <a href="{{ route('products.show', $item['product']) }}" class="text-sm font-semibold text-charcoal hover:text-forest">{{ $item['product']->name }}</a>
                                            @if ($item['variant'])
                                                <p class="mt-0.5 text-xs font-medium text-forest">Varian: {{ $item['variant']->name }}</p>
                                            @endif
                                            <p class="mt-0.5 text-xs text-muted">{{ rupiah($item['unit_price']) }} · stok {{ $item['available_stock'] }}</p>
                                            @if ($item['available_stock'] < $item['quantity'])
                                                <p class="error-text">Stok tinggal {{ $item['available_stock'] }}. Kurangi jumlah.</p>
                                            @endif
                                        </div>

                                        <div class="flex items-center justify-between gap-3 sm:justify-end">
                                            <form method="POST" action="{{ route('cart.update', $item['product']) }}" class="flex items-center gap-2">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="cart_key" value="{{ $item['key'] }}">
                                                <label class="sr-only" for="qty-{{ md5($item['key']) }}">Jumlah {{ $item['product']->name }}</label>
                                                <input id="qty-{{ md5($item['key']) }}" name="quantity" type="number" min="0" max="{{ $item['available_stock'] }}" value="{{ $item['quantity'] }}" class="input w-20 py-2 text-center" onchange="this.form.requestSubmit()">
                                                <button type="submit" class="btn-ghost px-2.5 py-2 text-xs">Ubah</button>
                                            </form>

                                            <p class="w-24 text-right text-sm font-semibold text-charcoal">{{ rupiah($item['subtotal']) }}</p>

                                            <form method="POST" action="{{ route('cart.destroy', $item['product']) }}">
                                                @csrf
                                                @method('DELETE')
                                                <input type="hidden" name="cart_key" value="{{ $item['key'] }}">
                                                <button type="submit" class="flex h-9 w-9 items-center justify-center rounded-lg text-muted transition-colors hover:bg-red-50 hover:text-red-600" aria-label="Hapus {{ $item['product']->name }}">
                                                    <x-icon name="trash-2" class="h-4 w-4" />
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </section>
                    @endforeach
                </div>

                <aside class="space-y-4 lg:sticky lg:top-24 lg:self-start">
                    <div class="card reveal p-5">
                        <h2 class="font-serif text-xl text-forest">Voucher promo</h2>
                        @if ($voucher)
                            <div class="mt-3 flex items-center justify-between gap-2 rounded-xl border border-forest/20 bg-sage/50 px-3.5 py-2.5 text-xs">
                                <div>
                                    <p class="font-semibold text-forest">{{ $voucher->code }}</p>
                                    <p class="text-muted">{{ $voucher->name }} (−{{ rupiah($discount) }})</p>
                                </div>
                                <form method="POST" action="{{ route('cart.voucher.remove') }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-xs font-semibold text-red-600 hover:underline">Hapus</button>
                                </form>
                            </div>
                        @else
                            <form method="POST" action="{{ route('cart.voucher.apply') }}" class="mt-3 flex gap-2">
                                @csrf
                                <input type="text" name="voucher_code" value="{{ old('voucher_code') }}" class="input text-xs uppercase" placeholder="Contoh: RANAYABOGOR" aria-label="Kode voucher">
                                <button type="submit" class="btn-outline shrink-0 px-3 py-2 text-xs">Pakai</button>
                            </form>
                            @error('voucher_code')<p class="error-text">{{ $message }}</p>@enderror

                            @if ($availableVouchers->isNotEmpty())
                                <div class="mt-3 border-t border-line pt-3">
                                    <p class="text-[11px] font-semibold uppercase tracking-wide text-muted">Voucher tersedia</p>
                                    <div class="mt-2 flex flex-wrap gap-1.5">
                                        @foreach ($availableVouchers as $avail)
                                            <form method="POST" action="{{ route('cart.voucher.apply') }}">
                                                @csrf
                                                <input type="hidden" name="voucher_code" value="{{ $avail->code }}">
                                                <button type="submit" class="inline-flex items-center gap-1 rounded-lg border border-forest/25 bg-sage/50 px-2.5 py-1 text-[11px] font-semibold text-forest transition hover:bg-forest hover:text-ivory" title="{{ $avail->name }}">
                                                    <x-icon name="tag" class="h-3 w-3" /> {{ $avail->code }}
                                                </button>
                                            </form>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        @endif
                    </div>

                    <div class="card reveal p-5">
                        <h2 class="font-serif text-xl text-forest">Ringkasan</h2>
                        <dl class="mt-4 space-y-2 text-sm">
                            <div class="flex justify-between gap-4">
                                <dt class="text-muted">Item dipilih</dt>
                                <dd class="font-medium text-charcoal">{{ $selectedCount }} item</dd>
                            </div>
                            <div class="flex justify-between gap-4">
                                <dt class="text-muted">Subtotal produk</dt>
                                <dd class="font-medium text-charcoal">{{ rupiah($selectedTotal) }}</dd>
                            </div>
                            @if ($discount > 0)
                                <div class="flex justify-between gap-4 text-forest">
                                    <dt>Diskon voucher</dt>
                                    <dd class="font-medium">−{{ rupiah($discount) }}</dd>
                                </div>
                            @endif
                            <div class="flex justify-between gap-4">
                                <dt class="text-muted">Pengiriman</dt>
                                <dd class="text-right text-xs text-muted">Ongkos kirim dihitung saat checkout</dd>
                            </div>
                            <div class="flex justify-between gap-4 border-t border-line pt-3 text-base">
                                <dt class="font-semibold text-charcoal">Estimasi total</dt>
                                <dd class="font-semibold text-forest">{{ rupiah(max(0, $selectedTotal - $discount)) }}</dd>
                            </div>
                        </dl>

                        <a href="{{ route('checkout.index') }}" class="btn-primary mt-5 w-full">Lanjut ke checkout <x-icon name="arrow-right" class="h-4 w-4" /></a>
                        <p class="mt-3 flex items-start gap-2 text-xs leading-relaxed text-muted">
                            <x-icon name="info" class="mt-0.5 h-4 w-4 shrink-0" />
                            Satu pesanan bisa berisi beberapa UMKM. Pembayaran dilakukan per UMKM: transfer dan unggah bukti untuk tiap bagian.
                        </p>
                    </div>
                </aside>
            </div>
        @endif
    </div>
@endsection
