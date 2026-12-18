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
        $bundle->load('items.product.business');

        $added = 0;

        foreach ($bundle->items as $item) {
            $product = $item->product;

            if (! $product || ! $product->isActive() || ! $product->business?->isApproved() || $product->stock < $item->quantity) {
                continue;
            }

            $cart->add($product, $item->quantity);
            $added++;
        }

        if ($added === 0) {
            return back()->with('error', 'Stok produk dalam paket sedang tidak mencukupi.');
        }

        return redirect()->route('cart.index')->with('success', "Produk dari paket {$bundle->name} ditambahkan ke keranjang.");
    }
}
