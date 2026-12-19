@extends('layouts.dashboard')

@section('title', 'Paket Bundling & Kolaborasi')
@section('heading', 'Paket bundling & kolaborasi')
@section('subheading', $business->name.' · gabungkan produk sendiri atau kolaborasi antar-UMKM')

@section('content')
    @if (isset($partnerPendingItems) && $partnerPendingItems->isNotEmpty())
        <div class="mb-6 rounded-2xl border border-amber-200 bg-amber-50 p-5">
            <h2 class="font-serif text-lg text-forest">Permintaan Persetujuan Bundel Kolaborasi</h2>
            <p class="mt-1 text-xs text-muted">UMKM lain mengajukan produk Anda untuk masuk paket kolaborasi. Paket tidak dapat dijual sebelum Anda menyetujuinya.</p>
            <div class="mt-3 space-y-2.5">
                @foreach ($partnerPendingItems as $pItem)
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-white px-4 py-3 text-xs">
                        <div>
                            <p class="font-semibold text-charcoal">{{ $pItem->bundle?->name }} — oleh {{ $pItem->bundle?->business?->name }}</p>
                            <p class="mt-0.5 text-muted">Produk Anda: <strong>{{ $pItem->product?->name }}</strong></p>
                            <p class="mt-1 text-muted">
                                Alokasi mentah: {{ rupiah($pItem->allocated_price ?? $pItem->product?->price) }}
                                · <strong class="text-forest">Penerimaan efektif Anda: {{ rupiah($pItem->bundle?->effectivePriceForItem($pItem)) }}</strong>
                                per paket terjual (porsi dari harga paket {{ rupiah($pItem->bundle?->bundle_price) }} setelah diskon bundel, sebelum ongkir/komisi)
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <form method="POST" action="{{ route('umkm.bundles.items.approve', $pItem) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn-primary px-3 py-1.5 text-xs">Setujui</button>
                            </form>
                            <form method="POST" action="{{ route('umkm.bundles.items.reject', $pItem) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn-outline px-3 py-1.5 text-xs text-red-600">Tolak</button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
    @if (isset($partnerBundles) && $partnerBundles->isNotEmpty())
        <div class="mb-6 rounded-2xl border border-line bg-white p-5">
            <h2 class="font-serif text-lg text-forest">Paket Kolaborasi dengan Produk Anda</h2>
            <p class="mt-1 text-xs text-muted">Paket milik UMKM lain yang memuat produk Anda dan sudah Anda setujui, beserta status tampilnya di katalog publik.</p>
            <div class="mt-3 space-y-2.5">
                @foreach ($partnerBundles as $pBundle)
                    <div class="rounded-xl border border-line bg-ivory px-4 py-3 text-xs">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="font-semibold text-charcoal">{{ $pBundle->name }} — oleh {{ $pBundle->business?->name }}</p>
                            <x-badge :tone="$pBundle->isPubliclyVisible() ? 'forest' : ($pBundle->is_active ? 'amber' : 'neutral')">{{ $pBundle->publicStatusLabel() }}</x-badge>
                        </div>
                        <p class="mt-1 {{ $pBundle->isPubliclyVisible() ? 'font-medium text-forest' : 'text-muted' }}">{{ $pBundle->publicStatusDetail(false) }}</p>
                        @foreach ($pBundle->items as $pBundleItem)
                            @if ($pBundleItem->product?->business_id === $business->id)
                                <p class="mt-1 text-muted">
                                    Produk Anda: <strong>{{ $pBundleItem->product?->name }}</strong>
                                    · <strong class="text-forest">Penerimaan efektif Anda: {{ rupiah($pBundle->effectivePriceForItem($pBundleItem)) }}</strong>
                                    per paket terjual (porsi dari harga paket {{ rupiah($pBundle->bundle_price) }} setelah diskon bundel, sebelum ongkir/komisi)
                                </p>
                            @endif
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>
    @endif
    @php
        $priceMap = $ownProducts->mapWithKeys(fn ($p) => [$p->id => (float) $p->price])
            ->union($partnerProducts->mapWithKeys(fn ($p) => [$p->id => (float) $p->price]));
    @endphp
    <div class="grid gap-6 xl:grid-cols-[24rem_1fr]">
        <form method="POST" action="{{ route('umkm.bundles.store') }}" class="dash-panel h-fit space-y-4 p-5" x-data="{
            prices: @js($priceMap),
            selected: @js(array_map('strval', (array) old('product_ids', []))),
            bundlePrice: {{ (float) old('bundle_price', 150000) }},
            normalTotal() {
                return this.selected.reduce((sum, id) => sum + Number(this.prices[id] ?? 0), 0);
            },
            savings() {
                return this.normalTotal() - Number(this.bundlePrice || 0);
            },
            money(v) { return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(v)); },
        }">
            @csrf
            <h2 class="font-serif text-xl text-forest">Buat paket baru</h2>

            <div>
                <label for="name" class="label">Nama paket</label>
                <input id="name" name="name" type="text" value="{{ old('name') }}" class="input" placeholder="Hampers Kopi + Kemasan Kraft" required>
                @error('name')<p class="error-text">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="partner_business_id" class="label">Mitra kolaborasi UMKM <span class="font-normal text-muted">(opsional)</span></label>
                <select id="partner_business_id" name="partner_business_id" class="input">
                    <option value="">Paket internal usaha sendiri</option>
                    @foreach ($partners as $partner)
                        <option value="{{ $partner->id }}">{{ $partner->name }} ({{ $partner->city }})</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="bundle_price" class="label">Harga paket (Rp)</label>
                <input id="bundle_price" name="bundle_price" type="number" min="1000" step="500" x-model.number="bundlePrice" value="{{ old('bundle_price', 150000) }}" class="input" required>
                @error('bundle_price')<p class="error-text">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="description" class="label">Deskripsi paket</label>
                <textarea id="description" name="description" rows="2" class="input" placeholder="Isi paket dan keunggulan kolaborasi...">{{ old('description') }}</textarea>
            </div>

            <div>
                <p class="label">Pilih minimal 2 produk</p>
                <div class="mt-2 max-h-56 space-y-2 overflow-y-auto rounded-xl border border-line bg-ivory p-3">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-muted">Produk Anda</p>
                    @foreach ($ownProducts as $product)
                        <label class="flex items-center gap-2 text-xs text-charcoal">
                            <input type="checkbox" name="product_ids[]" value="{{ $product->id }}" x-model="selected" class="h-4 w-4 rounded border-line text-forest">
                            <span class="flex-1 truncate">{{ $product->name }}</span>
                            <span class="text-muted">{{ rupiah($product->price) }}</span>
                        </label>
                    @endforeach

                    @if ($partnerProducts->isNotEmpty())
                        <p class="pt-2 text-[11px] font-semibold uppercase tracking-wider text-muted">Produk Mitra UMKM</p>
                        @foreach ($partnerProducts as $pProduct)
                            <label class="flex items-center gap-2 text-xs text-charcoal">
                                <input type="checkbox" name="product_ids[]" value="{{ $pProduct->id }}" x-model="selected" class="h-4 w-4 rounded border-line text-forest">
                                <span class="flex-1 truncate">{{ $pProduct->name }} ({{ $pProduct->business?->name }})</span>
                                <span class="text-muted">{{ rupiah($pProduct->price) }}</span>
                            </label>
                        @endforeach
                    @endif
                </div>
                @error('product_ids')<p class="error-text">{{ $message }}</p>@enderror
            </div>

            <div x-show="selected.length > 0" x-cloak class="rounded-xl border border-line bg-ivory px-3.5 py-2.5 text-xs">
                <div class="flex justify-between gap-2">
                    <span class="text-muted">Harga normal (<span x-text="selected.length"></span> item)</span>
                    <span class="font-semibold text-charcoal" x-text="money(normalTotal())"></span>
                </div>
                <div class="mt-1 flex justify-between gap-2" :class="savings() > 0 ? 'text-forest font-semibold' : 'text-amber-600 font-medium'">
                    <span x-text="savings() > 0 ? 'Penghematan pembeli' : 'Harga paket ≥ harga normal'"></span>
                    <span x-show="savings() > 0" x-text="money(savings())"></span>
                </div>
            </div>

            <button type="submit" class="btn-primary w-full" @disabled(! $business->canSell())>Simpan paket</button>
        </form>

        <div>
            @if ($bundles->isEmpty())
                <x-empty-state icon="boxes" title="Belum ada paket bundling" description="Gabungkan produk Anda atau berkolaborasi dengan UMKM lain di Bogor." />
            @else
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach ($bundles as $bundle)
                        <article class="dash-panel-hover flex flex-col justify-between p-5">
                            <div>
                                <div class="flex items-center justify-between gap-2">
                                    <x-badge :tone="$bundle->isPubliclyVisible() ? 'forest' : ($bundle->is_active ? 'amber' : 'neutral')">{{ $bundle->publicStatusLabel() }}</x-badge>
                                    @if ($bundle->partnerBusiness)
                                        <span class="text-[11px] font-medium text-forest">Mitra: {{ $bundle->partnerBusiness->name }}</span>
                                    @endif
                                </div>
                                <h3 class="mt-2 font-serif text-xl text-forest">{{ $bundle->name }}</h3>
                                <p class="mt-1 text-base font-semibold text-charcoal">{{ rupiah($bundle->bundle_price) }}</p>
                                <ul class="mt-3 space-y-1 border-t border-line pt-3 text-xs text-muted">
                                    @foreach ($bundle->items as $item)
                                        <li>· {{ $item->product?->name ?? 'Produk terhapus' }} × {{ $item->quantity }}@if ($item->approval_status === \App\Models\ProductBundleItem::APPROVAL_PENDING) <span class="font-medium text-amber-600">(menunggu persetujuan mitra)</span>@elseif ($item->approval_status === \App\Models\ProductBundleItem::APPROVAL_REJECTED) <span class="font-medium text-red-600">(ditolak mitra)</span>@endif</li>
                                    @endforeach
                                </ul>
                                <p class="mt-3 rounded-xl border px-3 py-2 text-[11px] {{ $bundle->isPubliclyVisible() ? 'border-forest/20 bg-forest/5 font-medium text-forest' : 'border-amber-200 bg-amber-50 text-amber-800' }}">{{ $bundle->publicStatusDetail(true) }}</p>
                                @if (in_array($bundle->id, $orderedBundleIds ?? [], true))
                                    <p class="mt-2 text-[11px] text-muted">Sudah pernah dipesan — paket tidak dapat dihapus, gunakan Nonaktifkan bila tidak ingin dijual lagi.</p>
                                @endif
                            </div>

                            <div class="mt-4 flex gap-2 border-t border-line pt-3">
                                <form method="POST" action="{{ route('umkm.bundles.toggle', $bundle) }}" class="flex-1">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn-outline w-full px-3 py-1.5 text-xs">{{ $bundle->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                </form>
                                <x-confirm-action
                                    :action="route('umkm.bundles.destroy', $bundle)"
                                    method="DELETE"
                                    title="Hapus paket ini?"
                                    :description="in_array($bundle->id, $orderedBundleIds ?? [], true) ? 'Paket ini sudah pernah dipesan, jadi permintaan hapus akan ditolak agar riwayat pesanan tetap utuh. Gunakan Nonaktifkan bila tidak ingin menjualnya lagi.' : 'Paket beserta seluruh isinya akan dihapus permanen. Tindakan ini tidak dapat dibatalkan.'"
                                    confirm-label="Ya, hapus paket"
                                    cancel-label="Batal"
                                    tone="danger"
                                    class="btn-outline px-3 py-1.5 text-xs text-red-600"
                                >
                                    Hapus
                                </x-confirm-action>
                            </div>
                        </article>
                    @endforeach
                </div>
                <div class="mt-6">{{ $bundles->links() }}</div>
            @endif
        </div>
    </div>
@endsection
