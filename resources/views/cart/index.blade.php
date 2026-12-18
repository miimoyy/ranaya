@extends('layouts.app')

@section('title', 'Keranjang — RANAYA')

@section('content')
    <div class="container-page py-10">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="eyebrow">Keranjang Simpanan</p>
                <h1 class="mt-2 font-serif text-3xl text-forest sm:text-4xl">Barang di keranjang</h1>
                <p class="mt-2 text-sm text-muted">{{ $items->count() }} produk tersimpan. Klik <strong>Checkout Produk Ini</strong> pada item yang ingin dibeli sekarang.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('demands.create') }}" class="btn-outline text-xs"><x-icon name="clipboard-list" class="h-4 w-4" /> Permintaan multi-produk</a>
                <a href="{{ route('catalog.index') }}" class="btn-primary text-xs"><x-icon name="shopping-bag" class="h-4 w-4" /> Jelajahi katalog</a>
            </div>
        </div>

        @if ($items->isEmpty())
            <div class="mt-8">
                <x-empty-state icon="shopping-bag" title="Keranjang masih kosong" description="Simpan produk dari katalog untuk dibeli nanti, atau klik Beli Sekarang langsung dari halaman produk.">
                    <x-slot:action>
                        <a href="{{ route('catalog.index') }}" class="btn-primary">Mulai belanja</a>
                    </x-slot:action>
                </x-empty-state>
            </div>
        @else
            <div class="mt-8 space-y-5">
                @foreach ($grouped as $businessId => $group)
                    @php $business = $group->first()['product']->business; @endphp
                    <section class="card reveal overflow-hidden">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line bg-ivory/50 px-5 py-4">
                            <a href="{{ route('businesses.show', $business) }}" class="flex items-center gap-2 text-sm font-semibold text-forest hover:underline">
                                <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-sage text-forest"><x-icon name="store" class="h-3.5 w-3.5" /></span>
                                {{ $business->name }}
                            </a>
                            <span class="text-xs text-muted">{{ $business->city }}</span>
                        </div>

                        <div class="divide-y divide-line/70">
                            @foreach ($group as $item)
                                @php $stockBad = $item['available_stock'] < $item['quantity']; @endphp
                                <div class="flex flex-col gap-4 px-5 py-5 transition-colors hover:bg-ivory/35 sm:flex-row sm:items-center">
                                    @php $itemBundle = $item['bundle'] ?? null; @endphp
                                    <a href="{{ $itemBundle ? route('businesses.show', $itemBundle->business) : route('products.show', $item['product']) }}" class="h-20 w-24 shrink-0 overflow-hidden rounded-xl border border-line bg-white">
                                        <x-product-image :product="$item['product']" class="h-full w-full object-cover" />
                                    </a>

                                    <div class="min-w-0 flex-1">
                                        @if ($itemBundle)
                                            <p class="inline-flex items-center gap-1.5 rounded-full bg-amber/20 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-forest">Paket bundling</p>
                                            <a href="{{ route('businesses.show', $itemBundle->business) }}" class="mt-1 block font-serif text-lg text-forest hover:underline">{{ $itemBundle->name }}</a>
                                            <p class="mt-0.5 text-xs text-muted">
                                                @foreach ($itemBundle->items as $bundleItem)
                                                    {{ $bundleItem->product?->name }} × {{ $bundleItem->quantity }}@if (! $loop->last), @endif
                                                @endforeach
                                            </p>
                                        @else
                                            <a href="{{ route('products.show', $item['product']) }}" class="font-serif text-lg text-forest hover:underline">{{ $item['product']->name }}</a>
                                            @if ($item['variant'])
                                                <p class="mt-0.5 text-xs font-medium text-forest">Varian: {{ $item['variant']->name }}</p>
                                            @endif
                                        @endif
                                        <p class="mt-1 text-xs text-muted">{{ rupiah($item['unit_price']) }} / {{ $itemBundle ? 'paket' : 'item' }} · stok tersedia {{ $item['available_stock'] }}</p>
                                        @if ($stockBad)
                                            <p class="error-text">Stok tinggal {{ $item['available_stock'] }}. Kurangi jumlah terlebih dahulu.</p>
                                        @endif
                                    </div>

                                    <div class="flex flex-wrap items-center justify-between gap-3 sm:justify-end">
                                        <form method="POST" action="{{ route('cart.update', $item['product']) }}" class="flex items-center rounded-xl border border-line bg-ivory" x-data="{ q: {{ (int) $item['quantity'] }}, max: {{ max(1, (int) $item['available_stock']) }} }">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="cart_key" value="{{ $item['key'] }}">
                                            <button type="button" @click="q = Math.max(0, q - 1); $nextTick(() => $el.closest('form').requestSubmit())" class="flex h-10 w-9 items-center justify-center text-forest hover:text-forest-600" aria-label="Kurangi {{ $item['product']->name }}">
                                                <x-icon name="minus" class="h-3.5 w-3.5" />
                                            </button>
                                            <label class="sr-only" for="qty-{{ md5($item['key']) }}">Jumlah {{ $item['product']->name }}</label>
                                            <input id="qty-{{ md5($item['key']) }}" name="quantity" type="number" min="0" max="{{ $item['available_stock'] }}" x-model.number="q" class="h-10 w-12 border-x border-line bg-white text-center text-xs font-semibold focus:outline-none" onchange="this.form.requestSubmit()">
                                            <button type="button" @click="q = Math.min(max, q + 1); $nextTick(() => $el.closest('form').requestSubmit())" class="flex h-10 w-9 items-center justify-center text-forest hover:text-forest-600" aria-label="Tambah {{ $item['product']->name }}">
                                                <x-icon name="plus" class="h-3.5 w-3.5" />
                                            </button>
                                        </form>

                                        <p class="w-28 text-right font-serif text-lg text-forest">{{ rupiah($item['subtotal']) }}</p>

                                        <form method="POST" action="{{ route('cart.checkout-item') }}" class="flex items-center gap-2">
                                            @csrf
                                            <input type="hidden" name="cart_key" value="{{ $item['key'] }}">
                                            @if ($item['quantity'] > 1)
                                                <label class="sr-only" for="checkout-qty-{{ md5($item['key']) }}">Jumlah yang akan di-checkout</label>
                                                <select id="checkout-qty-{{ md5($item['key']) }}" name="checkout_qty" class="input h-10 w-20 bg-white px-2 text-xs font-semibold text-forest" title="Pilih jumlah yang ingin dibeli sekarang (sisa tetap di keranjang)">
                                                    @for ($n = 1; $n <= min($item['quantity'], max(1, $item['available_stock'])); $n++)
                                                        <option value="{{ $n }}" @selected($n === 1)>Beli {{ $n }}</option>
                                                    @endfor
                                                </select>
                                            @else
                                                <input type="hidden" name="checkout_qty" value="1">
                                            @endif
                                            <button type="submit" class="btn-primary px-4 py-2.5 text-xs" @disabled($stockBad)>
                                                Checkout Produk Ini <x-icon name="arrow-right" class="h-3.5 w-3.5" />
                                            </button>
                                        </form>

                                        <form method="POST" action="{{ route('cart.destroy', $item['product']) }}">
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="cart_key" value="{{ $item['key'] }}">
                                            <button type="submit" class="flex h-10 w-10 items-center justify-center rounded-xl border border-line bg-white text-muted transition-colors hover:border-red-200 hover:bg-red-50 hover:text-red-600" aria-label="Hapus {{ $item['product']->name }}">
                                                <x-icon name="trash-2" class="h-4 w-4" />
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endforeach

                <p class="flex items-start gap-2 rounded-2xl border border-line bg-white px-5 py-4 text-xs leading-relaxed text-muted">
                    <x-icon name="info" class="mt-0.5 h-4 w-4 shrink-0 text-forest" />
                    <span>
                        Satu pesanan bisa berisi beberapa UMKM. Pembayaran dilakukan per UMKM: transfer dan unggah bukti untuk tiap bagian. Untuk membeli banyak produk berbeda sekaligus, gunakan fitur <a href="{{ route('demands.create') }}" class="link">Permintaan</a>.
                    </span>
                </p>
            </div>
        @endif
    </div>
@endsection
