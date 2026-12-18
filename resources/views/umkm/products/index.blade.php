@extends('layouts.dashboard')

@section('title', 'Produk')
@section('heading', 'Produk')
@section('subheading', 'Kelola katalog, harga, dan stok usaha Anda.')

@section('actions')
    @if ($business->canSell())
        <a href="{{ route('umkm.products.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Tambah produk</a>
    @endif
@endsection

@section('content')
    <form
        id="umkm-products-filter"
        method="GET"
        action="{{ route('umkm.products.index') }}"
        data-realtime-filter
        data-realtime-target="#umkm-products-list"
        data-realtime-sync="true"
        class="card mb-5 grid gap-3 p-4 sm:grid-cols-[1fr_12rem_auto]"
    >
        <div class="relative">
            <x-icon name="search" class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
            <input id="umkm-products-q" type="search" name="q" value="{{ $search }}" placeholder="Cari produk..." class="input pl-11" aria-label="Cari produk">
        </div>
        <select id="umkm-products-status" name="status" class="input" aria-label="Filter status">
            <option value="">Semua status</option>
            <option value="active" @selected($status === 'active')>Aktif</option>
            <option value="inactive" @selected($status === 'inactive')>Nonaktif</option>
        </select>
        <a href="{{ route('umkm.products.index') }}" data-realtime-link="#umkm-products-list" class="btn-outline text-xs">Reset</a>
    </form>

    <div id="umkm-products-list">
    @if ($products->isEmpty())
        <x-empty-state icon="package" title="Belum ada produk" description="Tambahkan produk pertama Anda agar customer bisa menemukannya di katalog.">
            <x-slot:action>
                @if ($business->canSell())
                    <a href="{{ route('umkm.products.create') }}" class="btn-primary">Tambah produk</a>
                @endif
            </x-slot:action>
        </x-empty-state>
    @else
        <div class="dash-panel overflow-hidden">
            <div class="dash-header-bar">
                <div>
                    <h2 class="font-serif text-xl text-forest">Katalog Usaha Anda</h2>
                    <p class="text-xs text-muted">Klik riwayat stok atau pensil untuk memperbarui varian, harga diskon, maupun foto.</p>
                </div>
                <span class="badge-forest">{{ $products->total() }} produk</span>
            </div>
            <div class="overflow-x-auto">
                <table class="table-base min-w-[760px]">
                    <thead>
                        <tr>
                            <th>Produk</th>
                            <th>Kategori</th>
                            <th>Harga</th>
                            <th>Stok</th>
                            <th>Status</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($products as $product)
                            @php
                                $effectiveStock = $product->totalStock();
                                $activeVariantsCount = $product->variants->where('is_active', true)->count();
                                $discountPercent = $product->discountPercent();
                            @endphp
                            <tr>
                                <td>
                                    <div class="flex items-center gap-3">
                                        <div class="h-12 w-14 shrink-0 overflow-hidden rounded-lg border border-line">
                                            <x-product-image :product="$product" class="h-full w-full object-cover" />
                                        </div>
                                        <div class="min-w-0">
                                            <p class="max-w-[16rem] truncate font-medium text-charcoal">{{ $product->name }}</p>
                                            <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[11px] text-muted">
                                                <span>{{ $product->created_at->translatedFormat('d M Y') }}</span>
                                                @if ($activeVariantsCount > 0)
                                                    <span class="rounded bg-sage px-1.5 py-0.5 font-medium text-forest">{{ $activeVariantsCount }} varian</span>
                                                @endif
                                                @if ($product->is_preorder)
                                                    <span class="rounded bg-amber/15 px-1.5 py-0.5 font-medium text-amber-600">PO {{ $product->preorder_days }}h</span>
                                                @endif
                                                @if ($discountPercent)
                                                    <span class="rounded bg-red-50 px-1.5 py-0.5 font-medium text-red-600">-{{ $discountPercent }}%</span>
                                                @endif
                                            </div>
                                            @if (! $product->isActive() && $product->moderation_reason)
                                                <p class="mt-1 max-w-[18rem] text-[11px] text-red-600">Alasan nonaktif: {{ $product->moderation_reason }}</p>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td class="text-charcoal/75">{{ $product->category->name }}</td>
                                <td class="font-medium text-charcoal">
                                    @if ($discountPercent)
                                        <span class="block text-[11px] font-normal text-muted line-through">{{ rupiah($product->compare_at_price) }}</span>
                                    @endif
                                    {{ rupiah($product->price) }}
                                </td>
                                <td>
                                    @if ($effectiveStock === 0)
                                        <x-badge tone="red">Habis</x-badge>
                                    @elseif ($product->isLowStock())
                                        <x-badge tone="amber">{{ $effectiveStock }} · rendah</x-badge>
                                    @else
                                        <span class="text-charcoal">{{ $effectiveStock }}</span>
                                    @endif
                                </td>
                                <td>
                                    <x-badge :tone="$product->isActive() ? 'forest' : 'neutral'">{{ $product->isActive() ? 'Aktif' : 'Nonaktif' }}</x-badge>
                                </td>
                                <td>
                                    <div class="flex items-center justify-end gap-1">
                                        <a href="{{ route('umkm.products.movements', $product) }}" class="flex h-9 w-9 items-center justify-center rounded-lg text-muted transition-colors hover:bg-forest/5 hover:text-forest" title="Riwayat stok" aria-label="Riwayat stok {{ $product->name }}">
                                            <x-icon name="history" class="h-4 w-4" />
                                        </a>
                                        <a href="{{ route('umkm.products.edit', $product) }}" class="flex h-9 w-9 items-center justify-center rounded-lg text-muted transition-colors hover:bg-forest/5 hover:text-forest" aria-label="Edit {{ $product->name }}">
                                            <x-icon name="pencil" class="h-4 w-4" />
                                        </a>
                                        <x-confirm-action
                                            :action="route('umkm.products.destroy', $product)"
                                            method="DELETE"
                                            title="Hapus produk ini?"
                                            description="Jika produk sudah pernah dipesan, produk hanya akan dinonaktifkan agar riwayat pesanan tetap aman."
                                            confirm-label="Ya, hapus produk"
                                            cancel-label="Batal"
                                            tone="danger"
                                            class="flex h-9 w-9 items-center justify-center rounded-lg text-muted transition-colors hover:bg-red-50 hover:text-red-600"
                                        >
                                            <x-icon name="trash-2" class="h-4 w-4" />
                                            <span class="sr-only">Hapus {{ $product->name }}</span>
                                        </x-confirm-action>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="mt-8">{{ $products->links() }}</div>
    @endif
    </div>
@endsection
