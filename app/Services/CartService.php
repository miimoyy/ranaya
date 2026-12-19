<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\ProductBundleItem;
use App\Models\ProductVariant;
use App\Models\Voucher;
use Illuminate\Support\Collection;

class CartService
{
    private const SESSION_KEY = 'cart';

    private const SELECTED_KEY = 'cart_selected';

    private const CHECKOUT_QTY_KEY = 'cart_checkout_qty';

    private const VOUCHER_KEY = 'cart_voucher';

    private const BUNDLE_KEY_PREFIX = 'bundle:';

    public function keyFor(int $productId, ?int $variantId = null): string
    {
        return $variantId ? "{$productId}:{$variantId}" : (string) $productId;
    }

    public function bundleKeyFor(int $bundleId): string
    {
        return self::BUNDLE_KEY_PREFIX.$bundleId;
    }

    public function isBundleKey(string $key): bool
    {
        return str_starts_with($key, self::BUNDLE_KEY_PREFIX);
    }

    public function bundleStock(ProductBundle $bundle): int
    {
        $bundle->loadMissing(['items.product.variants', 'business', 'partnerBusiness']);

        if (! $bundle->is_active
            || ! $bundle->business?->canSell() || $bundle->business->is_on_holiday
            || ($bundle->partnerBusiness !== null
                && (! $bundle->partnerBusiness->canSell() || $bundle->partnerBusiness->is_on_holiday))) {
            return 0;
        }

        // Komposisi rusak (produk terhapus permanen via FK cascade) tidak
        // boleh menyisakan stok semu untuk sisa item bundel.
        if (! $bundle->compositionIntact()) {
            return 0;
        }

        $min = null;

        foreach ($bundle->items as $bundleItem) {
            if ($bundleItem->approval_status !== ProductBundleItem::APPROVAL_APPROVED) {
                return 0;
            }

            $product = $bundleItem->product;

            if (! $product || ! $product->isActive() || ! $product->business?->canSell()) {
                return 0;
            }

            $activeVariants = $product->variants->where('is_active', true);
            $stock = $activeVariants->isNotEmpty()
                ? (int) $activeVariants->max('stock')
                : (int) $product->stock;

            $capacity = intdiv(max(0, $stock), max(1, (int) $bundleItem->quantity));
            $min = $min === null ? $capacity : min($min, $capacity);
        }

        return max(0, (int) ($min ?? 0));
    }

    /**
     * @return Collection<int, array{key: string, product: Product, variant: ?ProductVariant, bundle: ?ProductBundle, bundle_id: ?int, unit_price: float, available_stock: int, quantity: int, subtotal: float, selected: bool}>
     */
    public function items(bool $onlySelected = false): Collection
    {
        $cart = session()->get(self::SESSION_KEY, []);

        if ($cart === []) {
            return collect();
        }

        $parsed = collect($cart)->map(function ($qty, $rawKey): array {
            $key = (string) $rawKey;

            if ($this->isBundleKey($key)) {
                return [
                    'key' => $key,
                    'is_bundle' => true,
                    'bundle_id' => (int) substr($key, strlen(self::BUNDLE_KEY_PREFIX)),
                    'product_id' => null,
                    'variant_id' => null,
                    'quantity' => (int) $qty,
                ];
            }

            $parts = explode(':', $key);

            return [
                'key' => $key,
                'is_bundle' => false,
                'bundle_id' => null,
                'product_id' => (int) $parts[0],
                'variant_id' => isset($parts[1]) ? (int) $parts[1] : null,
                'quantity' => (int) $qty,
            ];
        });

        $bundleIds = $parsed->where('is_bundle', true)->pluck('bundle_id')->filter()->unique();

        $bundles = $bundleIds->isNotEmpty()
            ? ProductBundle::query()
                ->with(['items.product.business', 'items.product.primaryImage', 'items.product.variants', 'business', 'partnerBusiness'])
                ->whereIn('id', $bundleIds)
                ->get()
                ->keyBy('id')
            : collect();

        $productIds = $parsed->flatMap(function (array $entry) use ($bundles): array {
            if (! $entry['is_bundle']) {
                return [$entry['product_id']];
            }

            return $bundles->get($entry['bundle_id'])?->items->pluck('product_id')->all() ?? [];
        })->filter()->unique();

        $products = Product::query()
            ->with(['business', 'primaryImage', 'variants'])
            ->whereIn('id', $productIds)
            ->get()
            ->keyBy('id');

        $selectedSession = session()->get(self::SELECTED_KEY);
        $checkoutQtyOverride = session()->get(self::CHECKOUT_QTY_KEY);
        $singleSelectedKey = (is_array($selectedSession) && count($selectedSession) === 1)
            ? (string) $selectedSession[0]
            : null;

        $items = $parsed->map(function (array $entry) use ($products, $bundles, $selectedSession, $onlySelected, $checkoutQtyOverride, $singleSelectedKey): ?array {
            if ($entry['is_bundle']) {
                /** @var ProductBundle|null $bundle */
                $bundle = $bundles->get($entry['bundle_id']);

                if (! $bundle || ! $bundle->is_active
                    || ! $bundle->business?->isApproved() || $bundle->business->is_on_holiday
                    || ($bundle->partnerBusiness !== null
                        && (! $bundle->partnerBusiness->isApproved() || $bundle->partnerBusiness->is_on_holiday))) {
                    return null;
                }

                // Bundel aktif yang komposisinya rusak (produk di-force-delete
                // di luar jalur UI sehingga item cascade hilang) tidak boleh
                // lolos lewat keranjang lama pada harga lama.
                if (! $bundle->compositionIntact()) {
                    return null;
                }

                $firstProduct = null;
                $availableStock = null;

                foreach ($bundle->items as $bundleItem) {
                    if ($bundleItem->approval_status !== ProductBundleItem::APPROVAL_APPROVED) {
                        return null;
                    }

                    /** @var Product|null $constituent */
                    $constituent = $products->get($bundleItem->product_id);

                    if (! $constituent || ! $constituent->isActive()
                        || ! $constituent->business?->isApproved() || $constituent->business->is_on_holiday) {
                        return null;
                    }

                    $activeVariants = $constituent->variants->where('is_active', true);
                    $stock = $activeVariants->isNotEmpty()
                        ? (int) $activeVariants->max('stock')
                        : (int) $constituent->stock;
                    $capacity = intdiv(max(0, $stock), max(1, (int) $bundleItem->quantity));
                    $availableStock = $availableStock === null ? $capacity : min($availableStock, $capacity);

                    $firstProduct ??= $constituent;
                }

                if (! $firstProduct) {
                    return null;
                }

                $unitPrice = (float) $bundle->bundle_price;
                $cartQuantity = $entry['quantity'];

                if ($cartQuantity <= 0) {
                    return null;
                }

                $isSelected = $selectedSession === null || in_array($entry['key'], (array) $selectedSession, true);
                $effectiveQuantity = $cartQuantity;
                $availableStock = max(0, (int) ($availableStock ?? 0));

                if ($onlySelected && $isSelected && $checkoutQtyOverride !== null && ($singleSelectedKey === null || $singleSelectedKey === $entry['key'])) {
                    $effectiveQuantity = max(1, min((int) $checkoutQtyOverride, $cartQuantity, max(1, $availableStock)));
                }

                return [
                    'key' => $entry['key'],
                    'product' => $firstProduct,
                    'variant' => null,
                    'bundle' => $bundle,
                    'bundle_id' => $bundle->id,
                    'unit_price' => $unitPrice,
                    'available_stock' => $availableStock,
                    'cart_quantity' => $cartQuantity,
                    'quantity' => $effectiveQuantity,
                    'subtotal' => $unitPrice * $effectiveQuantity,
                    'selected' => $isSelected,
                ];
            }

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
                'bundle' => null,
                'bundle_id' => null,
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
     * @return Collection<string, Collection<int, array{key: string, product: Product, variant: ?ProductVariant, bundle: ?ProductBundle, bundle_id: ?int, unit_price: float, available_stock: int, quantity: int, subtotal: float, selected: bool}>>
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

    public function addBundle(ProductBundle $bundle, int $quantity = 1): int
    {
        $cart = session()->get(self::SESSION_KEY, []);
        $key = $this->bundleKeyFor($bundle->id);
        $stock = $this->bundleStock($bundle);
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

    public function currentVoucher(bool $onlySelected = true, ?int $userId = null): ?Voucher
    {
        $code = session()->get(self::VOUCHER_KEY);

        if (! $code) {
            return null;
        }

        $voucher = Voucher::query()->where('code', $code)->first();

        if (! $voucher) {
            return null;
        }

        if ($userId !== null && $voucher->hasReachedUserLimit($userId)) {
            return null;
        }

        $eligibleSubtotal = $this->voucherEligibleSubtotal($voucher, $onlySelected);

        return $voucher->isValidForSubtotal($eligibleSubtotal) ? $voucher : null;
    }

    /**
     * Subtotal per bisnis untuk satu item keranjang pada qty tertentu.
     *
     * Untuk bundel, harga bundel dialokasikan per baris item secara
     * proporsional terhadap harga normalnya; sisa pembulatan rupiah
     * bulat dibebankan ke baris terakhir agar jumlah alokasi persis
     * sama dengan total harga bundel. Alokasi ini identik dengan yang
     * dipakai OrderService saat membuat pesanan, sehingga basis pratinjau
     * checkout selalu sama dengan basis perhitungan final.
     *
     * @param  array{product: Product, bundle: ?ProductBundle, unit_price: float}  $item
     * @return array<int, float>
     */
    public function businessSubtotalsForItemQuantity(array $item, int $quantity): array
    {
        $quantity = max(1, $quantity);

        if (! empty($item['bundle'])) {
            /** @var ProductBundle $bundle */
            $bundle = $item['bundle'];
            $lines = [];
            $normalTotal = 0.0;

            foreach ($bundle->items as $bundleItem) {
                $constituent = $bundleItem->product;
                if (! $constituent) {
                    continue;
                }
                $lineNormal = (float) ($bundleItem->allocated_price ?? $constituent->price) * max(1, (int) $bundleItem->quantity);
                $normalTotal += $lineNormal;
                $lines[] = [
                    'business_id' => (int) $constituent->business_id,
                    'line_normal' => $lineNormal,
                ];
            }

            if ($lines === [] || $normalTotal <= 0) {
                return [];
            }

            $bundleTotal = round((float) $bundle->bundle_price * $quantity, 0);
            $allocated = 0.0;
            $lastIndex = count($lines) - 1;
            $subtotals = [];

            foreach ($lines as $index => $line) {
                $lineSubtotal = $index === $lastIndex
                    ? round($bundleTotal - $allocated, 0)
                    : round($bundleTotal * ($line['line_normal'] / $normalTotal), 0);
                $allocated += $lineSubtotal;
                $bId = $line['business_id'];
                $subtotals[$bId] = round(($subtotals[$bId] ?? 0.0) + $lineSubtotal, 0);
            }

            return $subtotals;
        }

        return [(int) $item['product']->business_id => round((float) $item['unit_price'] * $quantity, 0)];
    }

    /**
     * @return array<int, float>
     */
    public function businessSubtotals(bool $onlySelected = true): array
    {
        $subtotals = [];

        foreach ($this->items($onlySelected) as $item) {
            foreach ($this->businessSubtotalsForItemQuantity($item, max(1, (int) $item['quantity'])) as $bId => $lineSubtotal) {
                $subtotals[$bId] = round(($subtotals[$bId] ?? 0.0) + $lineSubtotal, 0);
            }
        }

        return $subtotals;
    }

    /**
     * Satu-satunya penentu bisnis mana yang eligible untuk sebuah voucher:
     * voucher toko hanya bisnisnya sendiri, voucher event hanya peserta
     * event, voucher platform semua bisnis. Dipakai bersama oleh pratinjau
     * checkout dan perhitungan final OrderService agar tidak ada duplikasi
     * logika eligibility.
     *
     * @param  iterable<int, int>  $businessIds
     * @return array<int, int>
     */
    public function eligibleBusinessIds(Voucher $voucher, iterable $businessIds): array
    {
        $ids = [];
        foreach ($businessIds as $businessId) {
            $id = (int) $businessId;
            if (! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        if ($voucher->business_id !== null) {
            return in_array((int) $voucher->business_id, $ids, true) ? [(int) $voucher->business_id] : [];
        }

        if (! $voucher->is_event) {
            return $ids;
        }

        $participantIds = $voucher->relationLoaded('participatingBusinesses')
            ? $voucher->participatingBusinesses->pluck('id')->map(fn ($id): int => (int) $id)->all()
            : $voucher->participatingBusinesses()->pluck('business_profiles.id')->map(fn ($id): int => (int) $id)->all();

        return array_values(array_filter($ids, fn (int $id): bool => in_array($id, $participantIds, true)));
    }

    /**
     * Basis eligible voucher dari subtotal & ongkir per bisnis: subtotal
     * eligible, ongkir eligible, dan daftar bisnis eligible.
     *
     * @param  array<int, float>  $businessSubtotals
     * @param  array<int, float>  $shippingByBusiness
     * @return array{eligible_subtotal: float, eligible_shipping: float, eligible_business_ids: array<int, int>}
     */
    public function eligibleSums(Voucher $voucher, array $businessSubtotals, array $shippingByBusiness = []): array
    {
        $allIds = array_values(array_unique(array_merge(array_keys($businessSubtotals), array_keys($shippingByBusiness))));
        $eligibleIds = $this->eligibleBusinessIds($voucher, $allIds);

        $eligibleSubtotal = 0.0;
        $eligibleShipping = 0.0;

        foreach ($eligibleIds as $bId) {
            $eligibleSubtotal += (float) ($businessSubtotals[$bId] ?? 0.0);
            $eligibleShipping += (float) ($shippingByBusiness[$bId] ?? 0.0);
        }

        return [
            'eligible_subtotal' => round($eligibleSubtotal, 0),
            'eligible_shipping' => round($eligibleShipping, 0),
            'eligible_business_ids' => $eligibleIds,
        ];
    }

    /**
     * Basis eligible untuk pratinjau checkout item fokus: subtotal eligible
     * untuk setiap qty 1..$maxQty, dihitung dengan alokasi yang sama
     * persis seperti perhitungan final. JS checkout tinggal membaca basis
     * ini (tanpa menghitung ulang eligibility dari subtotal penuh).
     *
     * @param  array{product: Product, bundle: ?ProductBundle, unit_price: float}  $focusedItem
     * @return array{eligible_business_ids: array<int, int>, eligible_business_count: int, eligible_subtotal_by_qty: array<int, float>, eligible_subtotal_per_unit: float}
     */
    public function checkoutVoucherBasis(Voucher $voucher, array $focusedItem, int $maxQty): array
    {
        $maxQty = max(1, $maxQty);
        $itemBusinessIds = array_keys($this->businessSubtotalsForItemQuantity($focusedItem, 1));
        $eligibleIds = $this->eligibleBusinessIds($voucher, $itemBusinessIds);

        $byQty = [];
        for ($qty = 1; $qty <= $maxQty; $qty++) {
            $subtotals = $this->businessSubtotalsForItemQuantity($focusedItem, $qty);
            $eligible = 0.0;
            foreach ($eligibleIds as $bId) {
                $eligible += (float) ($subtotals[$bId] ?? 0.0);
            }
            $byQty[$qty] = round($eligible, 0);
        }

        return [
            'eligible_business_ids' => $eligibleIds,
            'eligible_business_count' => count($eligibleIds),
            'eligible_subtotal_by_qty' => $byQty,
            'eligible_subtotal_per_unit' => $byQty[1] ?? 0.0,
        ];
    }

    public function voucherEligibleSubtotal(Voucher $voucher, bool $onlySelected = true): float
    {
        return $this->eligibleSums($voucher, $this->businessSubtotals($onlySelected))['eligible_subtotal'];
    }

    /**
     * @param  array<int, float>  $shippingByBusiness
     */
    public function voucherEligibleShipping(Voucher $voucher, array $shippingByBusiness): float
    {
        return $this->eligibleSums($voucher, [], $shippingByBusiness)['eligible_shipping'];
    }

    /**
     * @param  array<int, float>|float  $shipping
     */
    public function voucherDiscount(bool $onlySelected = true, array|float $shipping = 0.0, ?int $userId = null): float
    {
        $voucher = $this->currentVoucher($onlySelected, $userId);

        if (! $voucher) {
            return 0.0;
        }

        $eligibleShipping = is_array($shipping)
            ? $this->voucherEligibleShipping($voucher, $shipping)
            : $shipping;

        return $voucher->calculateDiscount($this->voucherEligibleSubtotal($voucher, $onlySelected), $eligibleShipping);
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
