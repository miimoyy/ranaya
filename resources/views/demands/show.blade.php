@extends('layouts.app')

@section('title', $demand->title.' — Permintaan — RANAYA')

@section('content')
    <div class="container-page py-10">
        <a href="{{ route('demands.index') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-muted hover:text-forest"><x-icon name="arrow-left" class="h-3.5 w-3.5" /> Semua permintaan</a>

        <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
            <div class="max-w-3xl">
                <div class="flex flex-wrap items-center gap-2">
                    <x-badge :tone="match ($demand->status) { 'completed', 'selected' => 'forest', 'cancelled' => 'red', default => 'amber' }">{{ $demand->statusLabel() }}</x-badge>
                    <span class="text-xs text-muted">{{ $demand->category->name }} · {{ $demand->city }}</span>
                </div>
                <h1 class="mt-2 font-serif text-3xl text-forest sm:text-4xl">{{ $demand->title }}</h1>
                <p class="mt-2 text-sm text-muted">Diajukan {{ $demand->created_at->translatedFormat('d M Y, H:i') }} oleh {{ $demand->customer->name }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($isOwner && $demand->status === 'open')
                    <x-confirm-action
                        :action="route('demands.cancel', $demand)"
                        method="POST"
                        title="Batalkan permintaan ini?"
                        description="Permintaan akan ditutup dan seluruh penawaran yang belum dipilih tidak akan dilanjutkan."
                        confirm-label="Ya, batalkan permintaan"
                        cancel-label="Kembali"
                        tone="danger"
                        class="btn-danger px-3.5 py-2 text-xs"
                    >
                        <x-icon name="x-circle" class="h-4 w-4" /> Batalkan permintaan
                    </x-confirm-action>
                @endif
                <a href="{{ route('demands.create') }}" class="btn-outline"><x-icon name="plus" class="h-4 w-4" /> Permintaan baru</a>
            </div>
        </div>

        <div class="mt-8 grid gap-6 lg:grid-cols-[1fr_20rem]">
            <div class="space-y-5">
                <section class="card p-6">
                    <h2 class="font-serif text-xl text-forest">Detail kebutuhan</h2>
                    <dl class="mt-4 grid grid-cols-2 gap-4 text-sm sm:grid-cols-4">
                        <div>
                            <dt class="text-xs text-muted">Jumlah</dt>
                            <dd class="mt-1 font-semibold text-charcoal">{{ compact_number($demand->quantity) }} unit</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted">Budget maksimal</dt>
                            <dd class="mt-1 font-semibold text-charcoal">{{ rupiah($demand->max_budget) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted">Deadline</dt>
                            <dd class="mt-1 font-semibold text-charcoal">{{ $demand->deadline->translatedFormat('d M Y') }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted">Kota</dt>
                            <dd class="mt-1 font-semibold text-charcoal">{{ $demand->city }}</dd>
                        </div>
                    </dl>

                    <div class="mt-5 border-t border-line pt-4">
                        <p class="text-xs font-semibold uppercase tracking-[0.14em] text-muted">Catatan customer</p>
                        <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-charcoal/75">{{ $demand->description ?: 'Tidak ada catatan tambahan.' }}</p>
                    </div>

                    @if (is_array($demand->items) && count($demand->items) > 0)
                        <div class="mt-5 border-t border-line pt-4">
                            <p class="text-xs font-semibold uppercase tracking-[0.14em] text-muted">Rincian daftar produk diminta ({{ count($demand->items) }} item)</p>
                            <ul class="mt-3 divide-y divide-line rounded-xl border border-line bg-ivory/60">
                                @foreach ($demand->items as $dItem)
                                    <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 text-xs">
                                        <div>
                                            <span class="font-semibold text-forest">{{ $dItem['name'] ?? 'Item' }}</span>
                                            @if (! empty($dItem['notes']))
                                                <span class="ml-1 text-muted">· {{ $dItem['notes'] }}</span>
                                            @endif
                                        </div>
                                        <span class="font-semibold text-charcoal">{{ $dItem['quantity'] ?? 1 }} {{ $dItem['unit'] ?? 'pcs' }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </section>

                @if ($demand->status === 'selected' || $demand->status === 'completed')
                    @php $accepted = $offers->firstWhere('status', 'accepted'); @endphp
                    @if ($accepted)
                        <section class="card border-forest/25 p-6">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <h2 class="font-serif text-xl text-forest">Penawaran terpilih</h2>
                                <x-badge tone="forest"><x-icon name="check-circle-2" class="h-3.5 w-3.5" /> {{ $accepted->business->name }}</x-badge>
                            </div>
                            <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-3">
                                <div>
                                    <dt class="text-xs text-muted">Harga penawaran</dt>
                                    <dd class="mt-1 font-semibold text-charcoal">{{ rupiah($accepted->price) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-muted">Estimasi selesai</dt>
                                    <dd class="mt-1 font-semibold text-charcoal">{{ $accepted->estimated_days }} hari</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-muted">Catatan UMKM</dt>
                                    <dd class="mt-1 text-charcoal/75">{{ $accepted->notes ?: '—' }}</dd>
                                </div>
                            </dl>
                            @if ($demand->order)
                                <a href="{{ route('orders.show', $demand->order) }}" class="btn-primary mt-4">Lihat pesanan {{ $demand->order->code }} <x-icon name="arrow-right" class="h-4 w-4" /></a>
                            @endif
                        </section>
                    @endif
                @endif

                <section>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 class="font-serif text-2xl text-forest">Penawaran masuk</h2>
                        <span class="text-xs text-muted">{{ $offers->count() }} penawaran</span>
                    </div>

                    @if ($offers->isEmpty())
                        <div class="mt-4">
                            <x-empty-state icon="message-square" title="Belum ada penawaran" description="UMKM dengan kategori dan kota yang cocok akan mengirim penawaran. Cek kembali nanti." />
                        </div>
                    @else
                        <div class="mt-4 space-y-4">
                            @foreach ($offers as $offer)
                                @php
                                    $daysToDeadline = now()->startOfDay()->diffInDays($demand->deadline, false);
                                    $isTooLate = $offer->estimated_days > $daysToDeadline;
                                    $isCheapest = $loop->first;
                                    $savedVsBudget = max(0, (float) $demand->max_budget - (float) $offer->price);
                                @endphp

                                <article class="card overflow-hidden transition hover:border-forest/35" x-data="{ open: false }">
                                    <div class="p-5">
                                        <div class="flex flex-wrap items-start justify-between gap-3">
                                            <div class="flex items-start gap-3">
                                                <span class="flex h-11 w-11 items-center justify-center rounded-full bg-sage font-serif text-lg text-forest">{{ mb_strtoupper(mb_substr($offer->business->name, 0, 1)) }}</span>
                                                <div>
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <a href="{{ route('businesses.show', $offer->business) }}" class="font-semibold text-forest hover:underline">{{ $offer->business->name }}</a>
                                                        <x-badge tone="forest"><x-icon name="badge-check" class="h-3.5 w-3.5" /> Terverifikasi</x-badge>
                                                        @if ($isCheapest)
                                                            <x-badge tone="amber">Harga terendah</x-badge>
                                                        @endif
                                                        @if ($savedVsBudget >= 1000)
                                                            <span class="inline-flex items-center gap-1 rounded-full bg-forest/10 px-2.5 py-0.5 text-[11px] font-bold text-forest">
                                                                <x-icon name="trending-down" class="h-3 w-3" /> Hemat {{ rupiah($savedVsBudget) }} dari budget
                                                            </span>
                                                        @endif
                                                        @if ((float) $offer->price > (float) $demand->max_budget)
                                                            <x-badge tone="red">Di atas anggaran</x-badge>
                                                        @endif
                                                        @if ($offer->status === 'accepted')
                                                            <x-badge tone="forest">Dipilih</x-badge>
                                                        @elseif ($offer->status === 'rejected')
                                                            <x-badge tone="neutral">Tidak dipilih</x-badge>
                                                        @endif
                                                    </div>
                                                    <p class="mt-1 text-xs text-muted">{{ $offer->business->category?->name }} · {{ $offer->business->city }}</p>
                                                </div>
                                            </div>

                                            <div class="text-right">
                                                <p class="font-serif text-2xl text-forest">{{ rupiah($offer->price) }}</p>
                                                <p class="text-xs text-muted">≈ {{ rupiah((float) $offer->price / max(1, $demand->quantity)) }} / unit</p>
                                            </div>
                                        </div>

                                        <div class="mt-4 grid gap-3 border-t border-line pt-4 text-sm sm:grid-cols-2">
                                            <p class="flex items-center gap-2 text-charcoal/75"><x-icon name="clock" class="h-4 w-4 text-forest" /> Estimasi selesai <span class="font-semibold text-charcoal">{{ $offer->estimated_days }} hari</span></p>
                                            @if ($isTooLate)
                                                <p class="flex items-center gap-2 text-amber-600"><x-icon name="alert-triangle" class="h-4 w-4" /> Estimasi melewati deadline</p>
                                            @else
                                                <p class="flex items-center gap-2 text-forest"><x-icon name="check" class="h-4 w-4" /> Masih dalam deadline</p>
                                            @endif
                                        </div>

                                        @if ($offer->notes)
                                            <p class="mt-3 rounded-xl bg-ivory px-3.5 py-2.5 text-sm leading-relaxed text-charcoal/75">{{ $offer->notes }}</p>
                                        @endif

                                        @if ($isOwner && $demand->isOpen() && $offer->status === 'offered')
                                            @if ($isTooLate)
                                                <div class="mt-4 flex flex-wrap items-center gap-3">
                                                    <button type="button" disabled aria-disabled="true" class="btn-outline cursor-not-allowed opacity-50">
                                                        <x-icon name="clock" class="h-4 w-4" /> Tidak dapat dipilih
                                                    </button>
                                                    <span class="text-xs text-amber-600">Estimasi selesai ({{ $offer->estimated_days }} hari) melewati batas deadline.</span>
                                                </div>
                                            @else
                                                <div class="mt-4 flex flex-wrap items-center gap-2">
                                                    <button type="button" @click="open = !open" class="btn-primary">
                                                        <x-icon name="check" class="h-4 w-4" /> <span x-text="open ? 'Tutup' : 'Pilih penawaran ini'">Pilih penawaran ini</span>
                                                    </button>
                                                    <form method="POST" action="{{ route('chat.start', $offer->business) }}">
                                                        @csrf
                                                        <button type="submit" class="btn-outline px-3.5 py-2 text-xs">
                                                            <x-icon name="message-square" class="h-3.5 w-3.5" /> Tanya UMKM
                                                        </button>
                                                    </form>
                                                </div>
                                            @endif
                                        @endif
                                    </div>

                                    @if ($isOwner && $demand->isOpen() && $offer->status === 'offered' && ! $isTooLate)
                                        <div x-cloak x-show="open" x-transition class="border-t border-line bg-ivory/60 p-5">
                                            <p class="text-sm font-semibold text-forest">Konfirmasi pesanan</p>
                                            <p class="mt-1 text-xs leading-relaxed text-muted">Memilih penawaran ini akan membuat pesanan dan menolak penawaran lain secara otomatis.</p>

                                            <form method="POST" action="{{ route('demands.select', [$demand, $offer]) }}" class="mt-4 space-y-4" x-data="{
                                                payment: 'transfer',
                                                delivery: 'pickup',
                                                addressId: @js((string) ($defaultAddress?->id ?? '')),
                                                shipMap: @js($offerShippingMap[$offer->id] ?? []),
                                                offerPrice: {{ (float) $offer->price }},
                                                shippingCost() {
                                                    if (this.delivery !== 'delivery') return 0;
                                                    const key = this.addressId || 'default';
                                                    const entry = this.shipMap[key] || this.shipMap.default || {};
                                                    return Number(entry[this.payment] ?? 15000);
                                                },
                                                money(v) { return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(v)); },
                                            }">
                                                @csrf

                                                <div class="grid gap-3 sm:grid-cols-3">
                                                    @if ($sandboxEnabled)
                                                    <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-line bg-white px-3.5 py-3 text-sm has-[:checked]:border-forest has-[:checked]:bg-sage/50">
                                                        <input type="radio" name="payment_method" value="sandbox" x-model="payment" class="mt-1 h-4 w-4 text-forest focus:ring-forest/30">
                                                        <span>
                                                            <span class="block font-medium">RANAYA Pay (Sandbox)</span>
                                                            <span class="mt-0.5 inline-block rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-800">Mode demo — tanpa pembayaran asli</span>
                                                        </span>
                                                    </label>
                                                    @endif
                                                    <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-line bg-white px-3.5 py-3 text-sm has-[:checked]:border-forest has-[:checked]:bg-sage/50">
                                                        <input type="radio" name="payment_method" value="transfer" x-model="payment" class="h-4 w-4 text-forest focus:ring-forest/30" checked>
                                                        Transfer manual
                                                    </label>
                                                    <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-line bg-white px-3.5 py-3 text-sm has-[:checked]:border-forest has-[:checked]:bg-sage/50">
                                                        <input type="radio" name="payment_method" value="cod" x-model="payment" class="h-4 w-4 text-forest focus:ring-forest/30">
                                                        COD
                                                    </label>
                                                </div>

                                                <div class="grid gap-3 sm:grid-cols-2">
                                                    <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-line bg-white px-3.5 py-3 text-sm has-[:checked]:border-forest has-[:checked]:bg-sage/50">
                                                        <input type="radio" name="delivery_method" value="pickup" x-model="delivery" class="h-4 w-4 text-forest focus:ring-forest/30" checked>
                                                        Ambil sendiri (Gratis ongkir)
                                                    </label>
                                                    <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-line bg-white px-3.5 py-3 text-sm has-[:checked]:border-forest has-[:checked]:bg-sage/50">
                                                        <input type="radio" name="delivery_method" value="delivery" x-model="delivery" class="h-4 w-4 text-forest focus:ring-forest/30">
                                                        Diantar UMKM
                                                    </label>
                                                </div>

                                                <div x-cloak x-show="delivery === 'delivery'" class="space-y-3">
                                                    @if ($addresses->isNotEmpty())
                                                        <div>
                                                            <label class="label" for="address-{{ $offer->id }}">Pilih dari buku alamat</label>
                                                            <select id="address-{{ $offer->id }}" name="address_id" x-model="addressId" class="input bg-white text-xs">
                                                                <option value="">Ketik alamat manual di bawah</option>
                                                                @foreach ($addresses as $address)
                                                                    <option value="{{ $address->id }}">{{ $address->label }} — {{ $address->recipient_name }} ({{ $address->address }})</option>
                                                                @endforeach
                                                            </select>
                                                        </div>
                                                    @endif
                                                    <div x-show="addressId === ''" x-cloak>
                                                        <label class="label" for="shipping-{{ $offer->id }}">Alamat pengiriman manual</label>
                                                        <textarea id="shipping-{{ $offer->id }}" name="shipping_address" :disabled="addressId !== ''" rows="2" class="input bg-white" placeholder="Alamat lengkap di area Bogor"></textarea>
                                                    </div>
                                                </div>

                                                <div>
                                                    <label class="label" for="notes-{{ $offer->id }}">Catatan <span class="font-normal text-muted">(opsional)</span></label>
                                                    <input id="notes-{{ $offer->id }}" name="notes" type="text" class="input bg-white" placeholder="Instruksi tambahan untuk UMKM">
                                                </div>

                                                <div class="flex items-center justify-between rounded-xl border border-line bg-white px-3.5 py-2.5 text-xs">
                                                    <span class="text-muted">Perkiraan total bayar <span x-show="delivery === 'delivery'">(termasuk ongkir estimasi <span x-text="money(shippingCost())"></span>)</span></span>
                                                    <span class="font-semibold text-forest" x-text="money(offerPrice + shippingCost())">{{ rupiah($offer->price) }}</span>
                                                </div>

                                                <button type="submit" class="btn-primary w-full">Konfirmasi dan buat pesanan</button>
                                            </form>
                                        </div>
                                    @endif
                                </article>
                            @endforeach
                        </div>
                    @endif
                </section>
            </div>

            <aside class="space-y-4 lg:sticky lg:top-24 lg:self-start">
                <div class="rounded-2xl border border-amber/30 bg-gradient-to-br from-amber/15 via-white to-sage/40 p-5 shadow-soft">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-forest">Transparansi Penawaran</p>
                    <p class="mt-2 font-serif text-lg text-forest">Bandingkan Selisih vs Budget</p>
                    <p class="mt-1.5 text-xs leading-relaxed text-charcoal/80">Setiap penawaran dibandingkan langsung terhadap budget maksimal Anda ({{ rupiah($demand->max_budget) }}) tanpa biaya perantara tersembunyi.</p>
                </div>

                <div class="rounded-2xl bg-forest p-5 text-ivory">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.2em] text-amber">Cara memilih</p>
                    <p class="mt-3 text-sm leading-relaxed text-ivory/75">Bandingkan harga, penghematan budget, estimasi selesai, dan catatan UMKM. Tidak ada skor otomatis — keputusan sepenuhnya milik Anda.</p>
                </div>

                <div class="card p-5">
                    <p class="text-sm font-semibold text-forest">Ringkasan permintaan</p>
                    <dl class="mt-3 space-y-2 text-xs">
                        <div class="flex justify-between gap-3"><dt class="text-muted">Kategori</dt><dd class="font-medium text-charcoal">{{ $demand->category->name }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-muted">Jumlah</dt><dd class="font-medium text-charcoal">{{ compact_number($demand->quantity) }} unit</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-muted">Budget</dt><dd class="font-medium text-charcoal">{{ rupiah($demand->max_budget) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-muted">Deadline</dt><dd class="font-medium text-charcoal">{{ $demand->deadline->translatedFormat('d M Y') }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-muted">Penawaran</dt><dd class="font-medium text-charcoal">{{ $offers->count() }}</dd></div>
                    </dl>
                </div>
            </aside>
        </div>
    </div>
@endsection
