<?php

namespace App\Http\Controllers;

use App\Models\ProductBundle;
use App\Services\CartService;
use Illuminate\Http\RedirectResponse;

class BundleCartController extends Controller
{
    public function add(ProductBundle $bundle, CartService $cart): RedirectResponse
    {
        abort_unless($bundle->is_active, 404);
        $bundle->load(['business', 'partnerBusiness']);

        if (! $bundle->business?->isApproved() || $bundle->business->is_on_holiday) {
            return back()->with('error', 'Toko paket ini sedang tidak aktif atau libur sementara.');
        }

        if ($bundle->partnerBusiness !== null
            && (! $bundle->partnerBusiness->isApproved() || $bundle->partnerBusiness->is_on_holiday)) {
            return back()->with('error', 'Salah satu toko dalam paket ini sedang libur sementara.');
        }

        if (! $bundle->hasAllItemsApproved()) {
            return back()->with('error', 'Paket bundling belum disetujui penuh oleh semua mitra UMKM atau ada produk yang tidak tersedia.');
        }

        if ($cart->bundleStock($bundle) < 1) {
            return back()->with('error', 'Stok produk dalam paket sedang tidak mencukupi.');
        }

        $cart->addBundle($bundle, 1);

        return redirect()->route('cart.index')->with('success', "Paket {$bundle->name} ditambahkan ke keranjang.");
    }
}
