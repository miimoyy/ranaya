<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\ProductVariant;
use App\Models\Voucher;
use App\Services\CartService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CartController extends Controller
{
    public function __construct(private CartService $cart) {}

    public function index(): View
    {
        $items = $this->cart->items();

        return view('cart.index', [
            'items' => $items,
            'grouped' => $this->cart->groupedByBusiness(),
        ]);
    }

    public function store(Request $request, Product $product): RedirectResponse
    {
        abort_unless($product->isActive() && $product->business->isApproved(), 404);
        abort_if($product->business->is_on_holiday, 422, 'Toko ini sedang libur sementara.');

        $variant = null;

        if ($request->filled('variant_id')) {
            $variant = ProductVariant::query()
                ->where('product_id', $product->id)
                ->where('is_active', true)
                ->findOrFail($request->integer('variant_id'));
        } elseif ($product->activeVariants()->exists()) {
            $variant = $product->activeVariants()->where('stock', '>', 0)->first()
                ?? $product->activeVariants()->first();
        }

        $availableStock = $variant ? $variant->stock : $product->stock;

        abort_if($availableStock < 1, 422, 'Stok produk sedang habis.');

        $validated = $request->validate([
            'quantity' => ['nullable', 'integer', 'min:1', 'max:'.$availableStock],
        ], [], ['quantity' => 'jumlah']);

        $orderedQty = (int) ($validated['quantity'] ?? 1);
        $newQty = $this->cart->add($product, $orderedQty, $variant);

        if ($request->boolean('buy_now')) {
            $key = $this->cart->keyFor($product->id, $variant?->id);
            $this->cart->setSelectedKeys([$key]);
            $this->cart->setCheckoutQty($orderedQty);

            return redirect()->route('checkout.index');
        }

        $label = $variant ? "{$product->name} ({$variant->name})" : $product->name;

        return back()->with('success', "{$label} tersimpan di keranjang (jumlah: {$newQty}).");
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        abort_unless($product->isActive() && $product->business->isApproved(), 404);

        $key = $request->string('cart_key')->toString() ?: $this->cart->keyFor($product->id);

        if ($this->cart->isBundleKey($key)) {
            $bundle = ProductBundle::query()->findOrFail((int) substr($key, strlen('bundle:')));
            $maxStock = max(1, $this->cart->bundleStock($bundle));

            $validated = $request->validate([
                'quantity' => ['required', 'integer', 'min:0', 'max:'.$maxStock],
            ], [], ['quantity' => 'jumlah']);

            $this->cart->updateQuantityByKey($key, (int) $validated['quantity'], $maxStock);

            return redirect()->route('cart.index')->with('success', 'Keranjang diperbarui.');
        }

        $parts = explode(':', $key);
        $variantId = isset($parts[1]) ? (int) $parts[1] : null;
        $variant = $variantId ? ProductVariant::query()->where('product_id', $product->id)->find($variantId) : null;
        $maxStock = $variant ? $variant->stock : $product->stock;

        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:0', 'max:'.max(1, $maxStock)],
        ], [], ['quantity' => 'jumlah']);

        $this->cart->updateQuantityByKey($key, (int) $validated['quantity'], $maxStock);

        return redirect()->route('cart.index')->with('success', 'Keranjang diperbarui.');
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        $key = $request->string('cart_key')->toString() ?: $this->cart->keyFor($product->id);
        $this->cart->removeByKey($key);

        return redirect()->route('cart.index')->with('success', 'Produk dihapus dari keranjang.');
    }

    public function select(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'selected_keys' => ['nullable', 'array'],
            'selected_keys.*' => ['string'],
        ]);

        $this->cart->setSelectedKeys($validated['selected_keys'] ?? []);

        return redirect()->route('cart.index')->with('success', 'Pilihan item checkout diperbarui.');
    }

    public function checkoutItem(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'cart_key' => ['required', 'string'],
            'checkout_qty' => ['nullable', 'integer', 'min:1'],
        ]);

        $item = $this->cart->items()->firstWhere('key', $validated['cart_key']);

        if (! $item) {
            return redirect()->route('cart.index')->with('error', 'Produk tidak ditemukan atau toko sedang libur.');
        }

        $desiredQty = (int) ($validated['checkout_qty'] ?? 1);
        $desiredQty = max(1, min($desiredQty, $item['quantity']));

        if ($item['available_stock'] < $desiredQty) {
            return redirect()->route('cart.index')->with('error', "Stok {$item['product']->name} tinggal {$item['available_stock']}. Sesuaikan jumlah terlebih dahulu.");
        }

        $this->cart->setSelectedKeys([$item['key']]);
        $this->cart->setCheckoutQty($desiredQty);

        return redirect()->route('checkout.index');
    }

    public function applyVoucher(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'voucher_code' => ['required', 'string', 'max:40'],
        ], [
            'voucher_code.required' => 'Isi kode voucher terlebih dahulu.',
            'voucher_code.string' => 'Kode voucher harus berupa teks.',
            'voucher_code.max' => 'Kode voucher maksimal 40 karakter.',
        ], ['voucher_code' => 'kode voucher']);

        $code = strtoupper(trim($validated['voucher_code']));
        $voucher = Voucher::query()->where('code', $code)->first();

        if (! $voucher) {
            return back()->withErrors(['voucher_code' => 'Kode voucher tidak ditemukan.']);
        }

        if ($voucher->hasReachedUserLimit($request->user()->id)) {
            return back()->withErrors(['voucher_code' => 'Anda sudah mencapai batas penggunaan voucher ini.']);
        }

        $eligibleSubtotal = $this->cart->voucherEligibleSubtotal($voucher, true);

        if (! $voucher->isValidForSubtotal($eligibleSubtotal)) {
            return back()->withErrors(['voucher_code' => 'Voucher tidak berlaku, sudah kedaluwarsa, atau belum mencapai minimal belanja.']);
        }

        $this->cart->applyVoucherCode($code);

        return back()->with('success', "Voucher {$code} berhasil diterapkan.");
    }

    public function removeVoucher(): RedirectResponse
    {
        $this->cart->applyVoucherCode(null);

        return back()->with('success', 'Voucher dihapus.');
    }
}
