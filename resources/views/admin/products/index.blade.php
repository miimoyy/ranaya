@extends('layouts.dashboard')

@section('title', 'Moderasi Produk')
@section('heading', 'Moderasi produk')
@section('subheading', 'Pantau dan nonaktifkan produk yang melanggar atau tidak layak.')

@section('content')
    <form
        id="admin-products-filter"
        method="GET"
        action="{{ route('admin.products.index') }}"
        data-realtime-filter
        data-realtime-target="#admin-products-list"
        data-realtime-sync="true"
        class="card mb-5 grid gap-3 p-4 sm:grid-cols-[1fr_12rem_auto]"
    >
        <div class="relative">
            <x-icon name="search" class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
            <input id="admin-products-q" type="search" name="q" value="{{ $search }}" placeholder="Cari nama produk..." class="input pl-11" aria-label="Cari produk">
        </div>
        <select id="admin-products-status" name="status" class="input" aria-label="Filter status">
            <option value="">Semua status</option>
            <option value="active" @selected($status === 'active')>Aktif</option>
            <option value="inactive" @selected($status === 'inactive')>Nonaktif</option>
        </select>
        <a href="{{ route('admin.products.index') }}" data-realtime-link="#admin-products-list" class="btn-outline text-xs">Reset</a>
    </form>

    <div id="admin-products-list">
    @if ($products->isEmpty())
        <x-empty-state icon="package" title="Tidak ada produk" description="Belum ada produk yang cocok dengan filter ini." />
    @else
        <div class="dash-panel overflow-hidden">
            <div class="dash-header-bar">
                <div>
                    <h2 class="font-serif text-xl text-forest">Katalog Produk Ekosistem</h2>
                    <p class="text-xs text-muted">Nonaktifkan produk yang melanggar aturan dengan alasan moderasi yang jelas.</p>
                </div>
                <span class="badge-forest">{{ $products->total() }} produk</span>
            </div>
            <div class="overflow-x-auto">
                <table class="table-base min-w-[820px]">
                    <thead>
                        <tr><th>Produk</th><th>UMKM</th><th>Kategori</th><th>Harga</th><th>Stok</th><th>Status</th><th class="text-right">Aksi</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($products as $product)
                            <tr>
                                <td>
                                    <div class="flex items-center gap-3">
                                        <div class="h-11 w-12 shrink-0 overflow-hidden rounded-lg border border-line">
                                            <x-product-image :product="$product" class="h-full w-full object-cover" />
                                        </div>
                                        <div class="min-w-0">
                                            <p class="max-w-[14rem] truncate font-medium text-charcoal">{{ $product->name }}</p>
                                            @if (! $product->isActive() && $product->moderation_reason)
                                                <p class="max-w-[16rem] truncate text-[11px] text-red-600" title="{{ $product->moderation_reason }}">Alasan: {{ $product->moderation_reason }}</p>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td class="text-charcoal/75">{{ $product->business->name }}</td>
                                <td class="text-charcoal/75">{{ $product->category->name }}</td>
                                <td class="text-charcoal/75">{{ rupiah($product->price) }}</td>
                                <td class="text-charcoal/75">{{ $product->totalStock() }}</td>
                                <td><x-badge :tone="$product->isActive() ? 'forest' : 'neutral'">{{ $product->isActive() ? 'Aktif' : 'Nonaktif' }}</x-badge></td>
                                <td class="text-right" x-data="{ moderating: false }">
                                    @if ($product->isActive())
                                        <button type="button" @click="moderating = !moderating" class="btn-outline px-3 py-1.5 text-xs text-red-600">
                                            Nonaktifkan
                                        </button>
                                        <div x-cloak x-show="moderating" x-transition class="mt-2 rounded-xl border border-red-200 bg-red-50 p-3 text-left">
                                            <form method="POST" action="{{ route('admin.products.toggle', $product) }}" class="space-y-2">
                                                @csrf
                                                @method('PATCH')
                                                <label for="reason-prod-{{ $product->id }}" class="label text-xs text-red-700">Alasan moderasi</label>
                                                <input id="reason-prod-{{ $product->id }}" type="text" name="moderation_reason" class="input bg-white py-1.5 text-xs" placeholder="Jelaskan pelanggaran atau ketidaksesuaian..." required>
                                                <div class="flex justify-end gap-2">
                                                    <button type="button" @click="moderating = false" class="btn-ghost px-2.5 py-1 text-xs">Batal</button>
                                                    <button type="submit" class="btn-danger px-3 py-1.5 text-xs">Simpan &amp; Nonaktifkan</button>
                                                </div>
                                            </form>
                                        </div>
                                    @else
                                        <form method="POST" action="{{ route('admin.products.toggle', $product) }}" class="inline-flex">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn-primary px-3 py-1.5 text-xs">Aktifkan</button>
                                        </form>
                                    @endif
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
