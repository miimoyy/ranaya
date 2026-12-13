<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Collection;

class CartService
{
    private const SESSION_KEY = 'cart';

    /**
     * @return Collection<int, array{product: Product, quantity: int, subtotal: float}>
     */
    public function items(): Collection
    {
        $cart = session()->get(self::SESSION_KEY, []);

        if ($cart === []) {
            return collect();
        }

        $products = Product::query()
            ->with(['business', 'primaryImage'])
            ->whereIn('id', array_keys($cart))
            ->get();

        return $products->map(function (Product $product) use ($cart): array {
            $quantity = (int) ($cart[$product->id] ?? 0);

            return [
                'product' => $product,
                'quantity' => $quantity,
                'subtotal' => (float) $product->price * $quantity,
            ];
        })->filter(fn (array $item): bool => $item['quantity'] > 0
            && $item['product']->isActive()
            && $item['product']->business?->isApproved());
    }

    /**
     * @return Collection<string, Collection<int, array{product: Product, quantity: int, subtotal: float}>>
     */
    public function groupedByBusiness(): Collection
    {
        return $this->items()->groupBy(fn (array $item): string => (string) $item['product']->business_id);
    }

    public function add(Product $product, int $quantity = 1): void
    {
        $cart = session()->get(self::SESSION_KEY, []);
        $current = (int) ($cart[$product->id] ?? 0);
        $cart[$product->id] = min($current + max(1, $quantity), max(1, $product->stock));
        session()->put(self::SESSION_KEY, $cart);
    }

    public function updateQuantity(Product $product, int $quantity): void
    {
        $cart = session()->get(self::SESSION_KEY, []);

        if ($quantity <= 0) {
            unset($cart[$product->id]);
        } else {
            $cart[$product->id] = min($quantity, max(1, $product->stock));
        }

        session()->put(self::SESSION_KEY, $cart);
    }

    public function remove(int $productId): void
    {
        $cart = session()->get(self::SESSION_KEY, []);
        unset($cart[$productId]);
        session()->put(self::SESSION_KEY, $cart);
    }

    public function clear(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    public function count(): int
    {
        return (int) $this->items()->sum('quantity');
    }

    public function total(): float
    {
        return (float) $this->items()->sum('subtotal');
    }
}
