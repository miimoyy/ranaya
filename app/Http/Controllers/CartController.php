<?php

namespace App\Http\Controllers;

use App\Models\Product;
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
        $selectedItems = $this->cart->items(true);
        $voucher = $this->cart->currentVoucher(true);
        $discount = $this->cart->voucherDiscount(true);

        $availableVouchers = Voucher::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->where(fn ($q) => $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit'))
            ->latest()
            ->take(4)
            ->get();

        return view('cart.index', [
            'items' => $items,
            'grouped' => $this->cart->groupedByBusiness(),
            'total' => $this->cart->total(),
            'selectedTotal' => $this->cart->total(true),
            'selectedCount' => $selectedItems->sum('quantity'),
            'voucher' => $voucher,
            'discount' => $discount,
            'availableVouchers' => $availableVouchers,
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
            $variant = $product->activeVariants()->first();
        }

        $availableStock = $variant ? $variant->stock : $product->stock;

        abort_if($availableStock < 1, 422, 'Stok produk sedang habis.');

        $validated = $request->validate([
            'quantity' => ['nullable', 'integer', 'min:1', 'max:'.$availableStock],
        ], [], ['quantity' => 'jumlah']);

        $this->cart->add($product, (int) ($validated['quantity'] ?? 1), $variant);

        $label = $variant ? "{$product->name} ({$variant->name})" : $product->name;

        return back()->with('success', "{$label} ditambahkan ke keranjang.");
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        abort_unless($product->isActive() && $product->business->isApproved(), 404);

        $key = $request->string('cart_key')->toString() ?: $this->cart->keyFor($product->id);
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

    public function applyVoucher(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'voucher_code' => ['required', 'string', 'max:40'],
        ], [], ['voucher_code' => 'kode voucher']);

        $code = strtoupper(trim($validated['voucher_code']));
        $voucher = Voucher::query()->where('code', $code)->first();

        if (! $voucher) {
            return back()->withErrors(['voucher_code' => 'Kode voucher tidak ditemukan.']);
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
