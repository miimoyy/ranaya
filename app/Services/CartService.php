<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Voucher;
use Illuminate\Support\Collection;

class CartService
{
    private const SESSION_KEY = 'cart';

    private const SELECTED_KEY = 'cart_selected';

    private const CHECKOUT_QTY_KEY = 'cart_checkout_qty';

    private const VOUCHER_KEY = 'cart_voucher';

    public function keyFor(int $productId, ?int $variantId = null): string
    {
        return $variantId ? "{$productId}:{$variantId}" : (string) $productId;
    }

    /**
     * @return Collection<int, array{key: string, product: Product, variant: ?ProductVariant, unit_price: float, available_stock: int, quantity: int, subtotal: float, selected: bool}>
     */
    public function items(bool $onlySelected = false): Collection
    {
        $cart = session()->get(self::SESSION_KEY, []);

        if ($cart === []) {
            return collect();
        }

        $parsed = collect($cart)->map(function ($qty, $rawKey): array {
            $parts = explode(':', (string) $rawKey);

            return [
                'key' => (string) $rawKey,
                'product_id' => (int) $parts[0],
                'variant_id' => isset($parts[1]) ? (int) $parts[1] : null,
                'quantity' => (int) $qty,
            ];
        });

        $products = Product::query()
            ->with(['business', 'primaryImage', 'variants'])
            ->whereIn('id', $parsed->pluck('product_id')->unique())
            ->get()
            ->keyBy('id');

        $selectedSession = session()->get(self::SELECTED_KEY);
        $checkoutQtyOverride = session()->get(self::CHECKOUT_QTY_KEY);
        $singleSelectedKey = (is_array($selectedSession) && count($selectedSession) === 1)
            ? (string) $selectedSession[0]
            : null;

        $items = $parsed->map(function (array $entry) use ($products, $selectedSession, $onlySelected, $checkoutQtyOverride, $singleSelectedKey): ?array {
            /** @var Product|null $product */
            $product = $products->get($entry['product_id']);

            if (! $product || ! $product->isActive() || ! $product->business?->isApproved() || $product->business->is_on_holiday) {
                return null;
            }

            $variant = null;

            if ($entry['variant_id'] !== null) {
                $variant = $product->variants->firstWhere('id', $entry['variant_id']);

                if (! $variant || ! $variant->is_active) {
                    return null;
                }
            }

            $unitPrice = (float) ($variant ? $variant->price : $product->price);
            $availableStock = (int) ($variant ? $variant->stock : $product->stock);
            $cartQuantity = $entry['quantity'];

            if ($cartQuantity <= 0) {
                return null;
            }

            $isSelected = $selectedSession === null || in_array($entry['key'], (array) $selectedSession, true);

            $effectiveQuantity = $cartQuantity;
            if ($onlySelected && $isSelected && $checkoutQtyOverride !== null && ($singleSelectedKey === null || $singleSelectedKey === $entry['key'])) {
                $effectiveQuantity = max(1, min((int) $checkoutQtyOverride, $cartQuantity, max(1, $availableStock)));
            }

            return [
                'key' => $entry['key'],
                'product' => $product,
                'variant' => $variant,
                'unit_price' => $unitPrice,
                'available_stock' => $availableStock,
                'cart_quantity' => $cartQuantity,
                'quantity' => $effectiveQuantity,
                'subtotal' => $unitPrice * $effectiveQuantity,
                'selected' => $isSelected,
            ];
        })->filter()->values();

        if ($onlySelected) {
            return $items->where('selected', true)->values();
        }

        return $items;
    }

    /**
     * @return Collection<string, Collection<int, array{key: string, product: Product, variant: ?ProductVariant, unit_price: float, available_stock: int, quantity: int, subtotal: float, selected: bool}>>
     */
    public function groupedByBusiness(bool $onlySelected = false): Collection
    {
        return $this->items($onlySelected)->groupBy(fn (array $item): string => (string) $item['product']->business_id);
    }

    public function add(Product $product, int $quantity = 1, ?ProductVariant $variant = null): int
    {
        $cart = session()->get(self::SESSION_KEY, []);
        $key = $this->keyFor($product->id, $variant?->id);
        $stock = $variant ? $variant->stock : $product->stock;
        $current = (int) ($cart[$key] ?? 0);
        $cart[$key] = min($current + max(1, $quantity), max(1, $stock));
        session()->put(self::SESSION_KEY, $cart);

        $selected = session()->get(self::SELECTED_KEY);

        if (is_array($selected) && ! in_array($key, $selected, true)) {
            $selected[] = $key;
            session()->put(self::SELECTED_KEY, $selected);
        }

        return (int) $cart[$key];
    }

    public function updateQuantityByKey(string $key, int $quantity, int $maxStock): void
    {
        $cart = session()->get(self::SESSION_KEY, []);

        if ($quantity <= 0) {
            unset($cart[$key]);
        } else {
            $cart[$key] = min($quantity, max(1, $maxStock));
        }

        session()->put(self::SESSION_KEY, $cart);
    }

    public function updateQuantity(Product $product, int $quantity): void
    {
        $this->updateQuantityByKey($this->keyFor($product->id), $quantity, $product->stock);
    }

    public function removeByKey(string $key): void
    {
        $cart = session()->get(self::SESSION_KEY, []);
        unset($cart[$key]);
        session()->put(self::SESSION_KEY, $cart);

        $selected = session()->get(self::SELECTED_KEY);

        if (is_array($selected)) {
            session()->put(self::SELECTED_KEY, array_values(array_diff($selected, [$key])));
        }
    }

    public function remove(int $productId): void
    {
        $this->removeByKey($this->keyFor($productId));
    }

    /**
     * @param  array<int, string>  $keys
     */
    public function setSelectedKeys(array $keys): void
    {
        $validKeys = $this->items()->pluck('key')->all();
        $filtered = array_values(array_intersect($validKeys, $keys));
        session()->put(self::SELECTED_KEY, $filtered);
    }

    public function setCheckoutQty(?int $qty): void
    {
        if ($qty === null) {
            session()->forget(self::CHECKOUT_QTY_KEY);

            return;
        }

        session()->put(self::CHECKOUT_QTY_KEY, max(1, $qty));
    }

    public function getCheckoutQty(): ?int
    {
        $val = session()->get(self::CHECKOUT_QTY_KEY);

        return $val !== null ? (int) $val : null;
    }

    /**
     * @param  iterable<int, array{key: string, quantity: int}>  $orderedItems
     */
    public function consumeOrderedItems(iterable $orderedItems): void
    {
        $cart = session()->get(self::SESSION_KEY, []);

        foreach ($orderedItems as $item) {
            $key = $item['key'];
            $orderedQty = max(1, (int) $item['quantity']);
            $currentQty = (int) ($cart[$key] ?? 0);
            $remaining = $currentQty - $orderedQty;

            if ($remaining > 0) {
                $cart[$key] = $remaining;
            } else {
                unset($cart[$key]);
            }
        }

        session()->put(self::SESSION_KEY, $cart);
        session()->forget([self::SELECTED_KEY, self::CHECKOUT_QTY_KEY, self::VOUCHER_KEY]);
    }

    public function clearSelectedOrAll(): void
    {
        $selected = session()->get(self::SELECTED_KEY);

        if ($selected === null) {
            $this->clear();

            return;
        }

        $cart = session()->get(self::SESSION_KEY, []);

        foreach ((array) $selected as $key) {
            unset($cart[$key]);
        }

        session()->put(self::SESSION_KEY, $cart);
        session()->forget([self::SELECTED_KEY, self::CHECKOUT_QTY_KEY, self::VOUCHER_KEY]);
    }

    public function clear(): void
    {
        session()->forget([self::SESSION_KEY, self::SELECTED_KEY, self::CHECKOUT_QTY_KEY, self::VOUCHER_KEY]);
    }

    public function applyVoucherCode(?string $code): void
    {
        if (blank($code)) {
            session()->forget(self::VOUCHER_KEY);

            return;
        }

        session()->put(self::VOUCHER_KEY, strtoupper(trim($code)));
    }

    public function currentVoucher(bool $onlySelected = true): ?Voucher
    {
        $code = session()->get(self::VOUCHER_KEY);

        if (! $code) {
            return null;
        }

        $voucher = Voucher::query()->where('code', $code)->first();

        if (! $voucher) {
            return null;
        }

        $eligibleSubtotal = $this->voucherEligibleSubtotal($voucher, $onlySelected);

        return $voucher->isValidForSubtotal($eligibleSubtotal) ? $voucher : null;
    }

    public function voucherEligibleSubtotal(Voucher $voucher, bool $onlySelected = true): float
    {
        $items = $this->items($onlySelected);

        if ($voucher->business_id !== null) {
            $items = $items->filter(fn (array $item): bool => $item['product']->business_id === $voucher->business_id);
        } elseif ($voucher->is_event) {
            $items = $items->filter(fn (array $item): bool => $voucher->isEligibleForBusiness($item['product']->business_id));
        }

        return (float) $items->sum('subtotal');
    }

    public function voucherDiscount(bool $onlySelected = true, float $shippingTotal = 0.0): float
    {
        $voucher = $this->currentVoucher($onlySelected);

        if (! $voucher) {
            return 0.0;
        }

        return $voucher->calculateDiscount($this->voucherEligibleSubtotal($voucher, $onlySelected), $shippingTotal);
    }

    public function count(): int
    {
        return (int) $this->items()->sum('quantity');
    }

    public function total(bool $onlySelected = false): float
    {
        return (float) $this->items($onlySelected)->sum('subtotal');
    }
}
