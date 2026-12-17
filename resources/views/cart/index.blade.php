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
            <div class="mt-8 grid gap-6 lg:grid-cols-[1fr_21rem]">
                <div class="space-y-4">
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
                                        <a href="{{ route('products.show', $item['product']) }}" class="h-20 w-24 shrink-0 overflow-hidden rounded-xl border border-line">
                                            <x-product-image :product="$item['product']" class="h-full w-full object-cover" />
                                        </a>

                                        <div class="min-w-0 flex-1">
                                            <a href="{{ route('products.show', $item['product']) }}" class="text-sm font-semibold text-charcoal hover:text-forest">{{ $item['product']->name }}</a>
                                            <p class="mt-0.5 text-xs text-muted">{{ rupiah($item['product']->price) }} · stok {{ $item['product']->stock }}</p>
                                            @if ($item['product']->stock < $item['quantity'])
                                                <p class="error-text">Stok tinggal {{ $item['product']->stock }}. Kurangi jumlah.</p>
                                            @endif
                                        </div>

                                        <div class="flex items-center justify-between gap-3 sm:justify-end">
                                            <form method="POST" action="{{ route('cart.update', $item['product']) }}" class="flex items-center gap-2">
                                                @csrf
                                                @method('PATCH')
                                                <label class="sr-only" for="qty-{{ $item['product']->id }}">Jumlah {{ $item['product']->name }}</label>
                                                <input id="qty-{{ $item['product']->id }}" name="quantity" type="number" min="0" max="{{ $item['product']->stock }}" value="{{ $item['quantity'] }}" class="input w-20 py-2 text-center" onchange="this.form.requestSubmit()">
                                                <button type="submit" class="btn-ghost px-2.5 py-2 text-xs">Ubah</button>
                                            </form>

                                            <p class="w-24 text-right text-sm font-semibold text-charcoal">{{ rupiah($item['subtotal']) }}</p>

                                            <form method="POST" action="{{ route('cart.destroy', $item['product']) }}">
                                                @csrf
                                                @method('DELETE')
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

                <aside class="lg:sticky lg:top-24 lg:self-start">
                    <div class="card reveal p-5">
                        <h2 class="font-serif text-xl text-forest">Ringkasan</h2>
                        <dl class="mt-4 space-y-2 text-sm">
                            <div class="flex justify-between gap-4">
                                <dt class="text-muted">Subtotal</dt>
                                <dd class="font-medium text-charcoal">{{ rupiah($total) }}</dd>
                            </div>
                            <div class="flex justify-between gap-4">
                                <dt class="text-muted">Pengiriman</dt>
                                <dd class="text-right text-xs text-muted">Ongkos kirim flat per UMKM dihitung saat checkout</dd>
                            </div>
                            <div class="flex justify-between gap-4 border-t border-line pt-3 text-base">
                                <dt class="font-semibold text-charcoal">Subtotal produk</dt>
                                <dd class="font-semibold text-forest">{{ rupiah($total) }}</dd>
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
