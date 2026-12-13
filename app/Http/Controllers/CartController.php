<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\CartService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CartController extends Controller
{
    public function __construct(private CartService $cart) {}

    public function index(): View
    {
        return view('cart.index', [
            'items' => $this->cart->items(),
            'grouped' => $this->cart->groupedByBusiness(),
            'total' => $this->cart->total(),
        ]);
    }

    public function store(Request $request, Product $product): RedirectResponse
    {
        abort_unless($product->isActive() && $product->business->isApproved(), 404);
        abort_if($product->stock < 1, 422, 'Stok produk sedang habis.');

        $validated = $request->validate([
            'quantity' => ['nullable', 'integer', 'min:1', 'max:'.$product->stock],
        ], [], ['quantity' => 'jumlah']);

        $this->cart->add($product, (int) ($validated['quantity'] ?? 1));

        return back()->with('success', "{$product->name} ditambahkan ke keranjang.");
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        abort_unless($product->isActive() && $product->business->isApproved(), 404);

        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:0', 'max:'.$product->stock],
        ], [], ['quantity' => 'jumlah']);

        $this->cart->updateQuantity($product, (int) $validated['quantity']);

        return redirect()->route('cart.index')->with('success', 'Keranjang diperbarui.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $this->cart->remove($product->id);

        return redirect()->route('cart.index')->with('success', 'Produk dihapus dari keranjang.');
    }
}
