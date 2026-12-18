@extends('layouts.dashboard')

@section('title', 'Moderasi Produk')
@section('heading', 'Moderasi produk')
@section('subheading', 'Pantau dan nonaktifkan produk yang melanggar atau tidak layak.')

@section('content')
    <form method="GET" action="{{ route('admin.products.index') }}" class="card mb-5 grid gap-3 p-4 sm:grid-cols-[1fr_12rem_auto]">
        <div class="relative">
            <x-icon name="search" class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
            <input type="search" name="q" value="{{ $search }}" placeholder="Cari nama produk..." class="input pl-11" aria-label="Cari produk">
        </div>
        <select name="status" class="input" aria-label="Filter status">
            <option value="">Semua status</option>
            <option value="active" @selected($status === 'active')>Aktif</option>
            <option value="inactive" @selected($status === 'inactive')>Nonaktif</option>
        </select>
        <button type="submit" class="btn-outline">Filter</button>
    </form>

    @if ($products->isEmpty())
        <x-empty-state icon="package" title="Tidak ada produk" description="Belum ada produk yang cocok dengan filter ini." />
    @else
        <div class="card overflow-hidden">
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
                                        <p class="max-w-[14rem] truncate font-medium text-charcoal">{{ $product->name }}</p>
                                    </div>
                                </td>
                                <td class="text-charcoal/75">{{ $product->business->name }}</td>
                                <td class="text-charcoal/75">{{ $product->category->name }}</td>
                                <td class="text-charcoal/75">{{ rupiah($product->price) }}</td>
                                <td class="text-charcoal/75">{{ $product->stock }}</td>
                                <td><x-badge :tone="$product->isActive() ? 'forest' : 'neutral'">{{ $product->isActive() ? 'Aktif' : 'Nonaktif' }}</x-badge></td>
                                <td>
                                    <form method="POST" action="{{ route('admin.products.toggle', $product) }}" class="flex items-center justify-end gap-2">
                                        @csrf
                                        @method('PATCH')
                                        @if ($product->isActive())
                                            <input type="text" name="moderation_reason" class="input w-44 py-1.5 text-xs" placeholder="Alasan nonaktifkan..." required>
                                        @endif
                                        <button type="submit" class="{{ $product->isActive() ? 'btn-outline' : 'btn-primary' }} shrink-0 px-3 py-1.5 text-xs">
                                            {{ $product->isActive() ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="mt-8">{{ $products->links() }}</div>
    @endif
@endsection
