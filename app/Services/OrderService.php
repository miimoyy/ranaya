<?php

namespace App\Services;

use App\Models\BusinessProfile;
use App\Models\DemandOffer;
use App\Models\DemandRequest;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderDispute;
use App\Models\OrderItem;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\ProductBundleItem;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\UserAddress;
use App\Models\Voucher;
use App\Notifications\SystemNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(private CartService $cart) {}

    public function shippingFeeFor(
        string $paymentMethod,
        string $deliveryMethod,
        ?BusinessProfile $business = null,
        ?UserAddress $address = null,
    ): float {
        if ($deliveryMethod !== 'delivery') {
            return 0.0;
        }

        if ($business?->latitude !== null
            && $business->longitude !== null
            && $address?->latitude !== null
            && $address->longitude !== null) {
            $distanceKm = haversine_km(
                (float) $business->latitude,
                (float) $business->longitude,
                (float) $address->latitude,
                (float) $address->longitude,
            );

            $base = PlatformSetting::shippingBaseFee();
            $perKm = PlatformSetting::shippingPerKmFee();

            return (float) min(50000, max($base, round(($base + ($distanceKm * $perKm)) / 500) * 500));
        }

        // FR-39: tarif prabayar memakai kunci simulasi gateway ('sandbox');
        // 'transfer' hanya untuk pemanggil/pesanan lama.
        $feeKey = match ($paymentMethod) {
            'cod' => 'cod',
            'sandbox' => 'sandbox',
            default => 'transfer',
        };

        return (float) config(
            'payment.shipping_fee.'.$feeKey,
            $paymentMethod === 'cod' ? 10000 : 15000,
        );
    }

    /**
     * FR-39: pembayaran prabayar hanya via simulasi gateway. Metode lama
     * 'transfer' dinormalisasi menjadi 'sandbox' (nilai internal simulasi
     * gateway) agar pesanan baru tidak pernah lahir sebagai transfer manual.
     */
    public function normalizePaymentMethod(string $paymentMethod): string
    {
        return $paymentMethod === 'transfer' ? 'sandbox' : $paymentMethod;
    }

    private function prepaidPaymentDeadline(): \Illuminate\Support\Carbon
    {
        $hours = (int) config(
            'payment.simulation_deadline_hours',
            config('payment.transfer_deadline_hours', 24),
        );

        return now()->addHours(max(1, $hours));
    }

    /**
     * @param  array{payment_method: string, delivery_method: string, shipping_address?: ?string, address_model?: ?UserAddress, notes?: ?string}  $data
     */
    public function createFromCart(User $customer, array $data): Order
    {
        $data['payment_method'] = $this->normalizePaymentMethod((string) $data['payment_method']);

        $items = $this->cart->items(true);

        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['cart' => 'Keranjang masih kosong atau belum ada item yang dipilih.']);
        }

        $voucher = $this->cart->currentVoucher(true, $customer->id);
        $addressModel = $data['address_model'] ?? null;

        return DB::transaction(function () use ($customer, $data, $items, $voucher, $addressModel): Order {
            $bundleIds = $items->pluck('bundle_id')->filter()->unique();
            $lockedBundles = $bundleIds->isNotEmpty()
                ? ProductBundle::query()
                    ->with(['items', 'business', 'partnerBusiness'])
                    ->whereIn('id', $bundleIds)
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id')
                : collect();

            $productIds = $items->flatMap(function (array $item) use ($lockedBundles): array {
                if (! empty($item['bundle_id'])) {
                    return $lockedBundles->get($item['bundle_id'])?->items->pluck('product_id')->all() ?? [];
                }

                return [$item['product']->id];
            })->filter()->unique();

            $lockedProducts = Product::query()
                ->with(['business', 'variants'])
                ->whereIn('id', $productIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $lockedVariants = ProductVariant::query()
                ->whereIn('product_id', $productIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $paymentDeadlineAt = $data['payment_method'] === 'sandbox'
                ? $this->prepaidPaymentDeadline()
                : null;

            $order = Order::create([
                'user_id' => $customer->id,
                'code' => $this->generateCode(),
                'source' => Order::SOURCE_CATALOG,
                'status' => Order::STATUS_PENDING,
                'payment_method' => $data['payment_method'],
                'is_sandbox' => $data['payment_method'] === 'sandbox',
                'payment_status' => Order::PAYMENT_UNPAID,
                'payment_deadline_at' => $paymentDeadlineAt,
                'delivery_method' => $data['delivery_method'],
                'shipping_address' => $data['delivery_method'] === 'delivery' ? ($data['shipping_address'] ?? null) : null,
                'total' => 0,
                'notes' => $data['notes'] ?? null,
            ]);

            $itemsSubtotal = 0.0;
            $businessSubtotals = [];
            $businessesById = [];

            foreach ($items as $item) {
                if (! empty($item['bundle_id'])) {
                    $bundle = $lockedBundles->get($item['bundle_id']);

                    if (! $bundle || ! $bundle->is_active
                        || ! $bundle->business?->isApproved() || $bundle->business->is_on_holiday
                        || ($bundle->partnerBusiness !== null
                            && (! $bundle->partnerBusiness->isApproved() || $bundle->partnerBusiness->is_on_holiday))) {
                        throw ValidationException::withMessages([
                            'cart' => 'Paket bundling sudah tidak tersedia atau salah satu toko sedang libur.',
                        ]);
                    }

                    // Pertahanan terakhir di pembuatan pesanan: bundel aktif
                    // yang komposisinya berubah (produk terhapus permanen)
                    // ditolak, bukan dijual sebagian pada harga lama.
                    if (! $bundle->compositionIntact()) {
                        throw ValidationException::withMessages([
                            'cart' => "Paket {$bundle->name} sudah tidak tersedia karena isi paket berubah. Hapus paket dari keranjang lalu coba lagi.",
                        ]);
                    }

                    $qtyBundles = max(1, (int) $item['quantity']);
                    $lines = [];
                    $normalTotal = 0.0;

                    foreach ($bundle->items as $bundleItem) {
                        if ($bundleItem->approval_status !== ProductBundleItem::APPROVAL_APPROVED) {
                            throw ValidationException::withMessages([
                                'cart' => "Paket {$bundle->name} menunggu persetujuan mitra UMKM.",
                            ]);
                        }

                        /** @var Product|null $constituent */
                        $constituent = $lockedProducts->get($bundleItem->product_id);

                        if (! $constituent || ! $constituent->isActive()
                            || ! $constituent->business?->isApproved() || $constituent->business->is_on_holiday) {
                            throw ValidationException::withMessages([
                                'cart' => "Produk dalam paket {$bundle->name} sudah tidak tersedia atau toko sedang libur.",
                            ]);
                        }

                        $need = max(1, (int) $bundleItem->quantity) * $qtyBundles;
                        $activeVariants = $lockedVariants
                            ->where('product_id', $constituent->id)
                            ->where('is_active', true)
                            ->sortByDesc('stock')
                            ->values();
                        $variant = $activeVariants->isNotEmpty()
                            ? $activeVariants->first(fn (ProductVariant $candidate): bool => (int) $candidate->stock >= $need)
                            : null;

                        if ($activeVariants->isNotEmpty() && ! $variant) {
                            throw ValidationException::withMessages([
                                'cart' => "Stok varian {$constituent->name} dalam paket {$bundle->name} tidak mencukupi.",
                            ]);
                        }

                        $availableStock = $variant ? (int) $variant->stock : (int) $constituent->stock;

                        if ($availableStock < $need) {
                            throw ValidationException::withMessages([
                                'cart' => "Stok {$constituent->name} dalam paket {$bundle->name} tinggal {$availableStock}.",
                            ]);
                        }

                        $lineNormal = (float) ($bundleItem->allocated_price ?? $constituent->price) * max(1, (int) $bundleItem->quantity);
                        $normalTotal += $lineNormal;
                        $lines[] = [
                            'product' => $constituent,
                            'variant' => $variant,
                            'need' => $need,
                            'line_normal' => $lineNormal,
                        ];
                    }

                    if ($lines === [] || $normalTotal <= 0) {
                        throw ValidationException::withMessages([
                            'cart' => "Paket {$bundle->name} tidak memiliki produk yang valid.",
                        ]);
                    }

                    // FR-40: alokasi harga bundel dalam rupiah bulat; baris
                    // terakhir menyerap sisa pembulatan agar subtotal per
                    // bagian, total bagian, dan total pesanan rekonsiliasi
                    // persis seperti yang ditampilkan (tanpa sen pecahan).
                    $bundleTotal = round((float) $bundle->bundle_price * $qtyBundles, 0);
                    $allocated = 0.0;
                    $lastIndex = count($lines) - 1;

                    foreach ($lines as $index => $line) {
                        $lineSubtotal = $index === $lastIndex
                            ? round($bundleTotal - $allocated, 0)
                            : round($bundleTotal * ($line['line_normal'] / $normalTotal), 0);
                        $allocated += $lineSubtotal;

                        /** @var Product $constituent */
                        $constituent = $line['product'];
                        /** @var ProductVariant|null $variant */
                        $variant = $line['variant'];

                        $unitPrice = round($lineSubtotal / $line['need'], 2);

                        $itemsSubtotal += $lineSubtotal;
                        $businessSubtotals[$constituent->business_id] = ($businessSubtotals[$constituent->business_id] ?? 0) + $lineSubtotal;
                        $businessesById[$constituent->business_id] = $constituent->business;

                        OrderItem::create([
                            'order_id' => $order->id,
                            'business_id' => $constituent->business_id,
                            'product_id' => $constituent->id,
                            'product_variant_id' => $variant?->id,
                            'name' => $constituent->name,
                            'variant_name' => $variant?->name,
                            'quantity' => $line['need'],
                            'price' => $unitPrice,
                            'subtotal' => $lineSubtotal,
                        ]);

                        if ($variant) {
                            $variant->decrement('stock', $line['need']);
                        } else {
                            $constituent->decrement('stock', $line['need']);
                        }

                        InventoryMovement::create([
                            'product_id' => $constituent->id,
                            'business_id' => $constituent->business_id,
                            'order_id' => $order->id,
                            'type' => InventoryMovement::TYPE_OUT,
                            'quantity' => $line['need'],
                            'note' => 'Pesanan '.$order->code.' (paket '.$bundle->name.')'.($variant ? " ({$variant->name})" : ''),
                        ]);
                    }

                    continue;
                }

                /** @var Product|null $product */
                $product = $lockedProducts->get($item['product']->id);
                /** @var ProductVariant|null $variant */
                $variant = $item['variant'] ? $lockedVariants->get($item['variant']->id) : null;

                if (! $product || ! $product->isActive() || ! $product->business->isApproved() || $product->business->is_on_holiday) {
                    throw ValidationException::withMessages([
                        'cart' => "Produk {$item['product']->name} sudah tidak tersedia atau toko sedang libur.",
                    ]);
                }

                if ($item['variant'] && (! $variant || ! $variant->is_active)) {
                    throw ValidationException::withMessages([
                        'cart' => "Varian {$item['variant']->name} untuk {$product->name} sudah tidak tersedia.",
                    ]);
                }

                $availableStock = $variant ? $variant->stock : $product->stock;

                if ($availableStock < $item['quantity']) {
                    throw ValidationException::withMessages([
                        'cart' => "Stok {$product->name} tinggal {$availableStock}.",
                    ]);
                }

                $unitPrice = (float) ($variant ? $variant->price : $product->price);
                $subtotal = round($unitPrice * $item['quantity'], 0);
                $itemsSubtotal += $subtotal;
                $businessSubtotals[$product->business_id] = ($businessSubtotals[$product->business_id] ?? 0) + $subtotal;
                $businessesById[$product->business_id] = $product->business;

                OrderItem::create([
                    'order_id' => $order->id,
                    'business_id' => $product->business_id,
                    'product_id' => $product->id,
                    'product_variant_id' => $variant?->id,
                    'name' => $product->name,
                    'variant_name' => $variant?->name,
                    'quantity' => $item['quantity'],
                    'price' => $unitPrice,
                    'subtotal' => $subtotal,
                ]);

                if ($variant) {
                    $variant->decrement('stock', $item['quantity']);
                } else {
                    $product->decrement('stock', $item['quantity']);
                }

                InventoryMovement::create([
                    'product_id' => $product->id,
                    'business_id' => $product->business_id,
                    'order_id' => $order->id,
                    'type' => InventoryMovement::TYPE_OUT,
                    'quantity' => $item['quantity'],
                    'note' => 'Pesanan '.$order->code.($variant ? " ({$variant->name})" : ''),
                ]);
            }

            $feePercent = PlatformSetting::platformFeePercent();
            $shippingByBusiness = [];
            $shippingTotal = 0.0;

            foreach ($businessesById as $businessId => $business) {
                $fee = $this->shippingFeeFor($data['payment_method'], $data['delivery_method'], $business, $addressModel);
                $shippingByBusiness[$businessId] = $fee;
                $shippingTotal += $fee;
            }

            $discountAmount = 0.0;
            $appliedVoucher = null;
            $eligibleBusinessIds = [];

            if ($voucher) {
                $lockedVoucher = Voucher::query()->lockForUpdate()->find($voucher->id);
                $eligibleSum = 0.0;
                $eligibleShipping = 0.0;

                if ($lockedVoucher !== null) {
                    // Satu sumber kebenaran basis eligible (sama dengan pratinjau checkout).
                    $eligible = $this->cart->eligibleSums($lockedVoucher, $businessSubtotals, $shippingByBusiness);
                    $eligibleSum = $eligible['eligible_subtotal'];
                    $eligibleShipping = $eligible['eligible_shipping'];
                    $eligibleBusinessIds = $eligible['eligible_business_ids'];
                }

                if ($lockedVoucher
                    && ! $lockedVoucher->hasReachedUserLimit($customer->id)
                    && $lockedVoucher->isValidForSubtotal($eligibleSum)) {
                    $calculatedDiscount = $lockedVoucher->calculateDiscount($eligibleSum, $eligibleShipping);

                    if ($calculatedDiscount > 0) {
                        $discountAmount = $calculatedDiscount;
                        $lockedVoucher->increment('used_count');
                        $appliedVoucher = $lockedVoucher;
                    }
                }
            }

            $platformFeeTotal = 0.0;
            $isFreeShippingVoucher = $appliedVoucher?->type === Voucher::TYPE_FREE_SHIPPING;

            $partBases = [];
            foreach ($businessesById as $businessId => $business) {
                $partBases[(int) $businessId] = $isFreeShippingVoucher
                    ? (float) ($shippingByBusiness[$businessId] ?? 0)
                    : ((float) ($businessSubtotals[$businessId] ?? 0) + (float) ($shippingByBusiness[$businessId] ?? 0));
            }

            $partDiscounts = $this->allocatePartDiscounts($discountAmount, $eligibleBusinessIds, $partBases);

            foreach ($businessesById as $businessId => $business) {
                $shippingFee = (float) ($shippingByBusiness[$businessId] ?? 0);
                $partProductTotal = (float) ($businessSubtotals[$businessId] ?? 0);
                $partGross = $partProductTotal + $shippingFee;

                $partDiscount = (float) ($partDiscounts[(int) $businessId] ?? 0.0);

                $partProductDiscount = $isFreeShippingVoucher ? 0.0 : min($partProductTotal, $partDiscount);
                $commissionBase = max(0.0, $partProductTotal - $partProductDiscount);
                $platformFee = round($commissionBase * ($feePercent / 100), 0);
                $sellerNet = round(max(0.0, ($partGross - $partDiscount) - $platformFee), 0);

                OrderBusiness::create([
                    'order_id' => $order->id,
                    'business_id' => $businessId,
                    'status' => Order::STATUS_PENDING,
                    // FR-39: instruksi bayar lama (rekening/QRIS tujuan) tidak
                    // lagi dipakai alur checkout — snapshot hanya untuk metode
                    // transfer lama, yang kini tidak pernah lahir dari sini.
                    'payment_provider' => $data['payment_method'] === 'transfer' ? $business->payment_provider : null,
                    'payment_account_number' => $data['payment_method'] === 'transfer' ? $business->payment_account_number : null,
                    'payment_account_holder' => $data['payment_method'] === 'transfer' ? $business->payment_account_holder : null,
                    'payment_qris_image' => $data['payment_method'] === 'transfer' ? $business->payment_qris_image : null,
                    'shipping_fee' => $shippingFee,
                    'platform_fee' => $platformFee,
                    'platform_fee_percent' => $feePercent,
                    'seller_net_amount' => $sellerNet,
                    'escrow_status' => OrderBusiness::ESCROW_NONE,
                ]);

                $platformFeeTotal += $platformFee;
            }

            $itemsSubtotal = round($itemsSubtotal, 0);
            $shippingTotal = round($shippingTotal, 0);
            $discountAmount = round($discountAmount, 0);
            $grandTotal = round(max(0, ($itemsSubtotal + $shippingTotal) - $discountAmount), 0);

            $order->update([
                'voucher_id' => $appliedVoucher?->id,
                'voucher_code' => $appliedVoucher?->code,
                'discount_amount' => $discountAmount,
                'platform_fee_total' => $platformFeeTotal,
                'total' => $grandTotal,
            ]);

            $this->cart->consumeOrderedItems($items);

            return $order;
        });
    }

    /**
     * @param  array{payment_method: string, delivery_method: string, shipping_address?: ?string, notes?: ?string}  $data
     */
    public function createFromOffer(User $customer, DemandRequest $demandRequest, DemandOffer $offer, array $data, ?UserAddress $addressModel = null): Order
    {
        $data['payment_method'] = $this->normalizePaymentMethod((string) $data['payment_method']);

        return DB::transaction(function () use ($customer, $demandRequest, $offer, $data, $addressModel): Order {
            $lockedRequest = DemandRequest::query()->lockForUpdate()->findOrFail($demandRequest->id);

            if (! $lockedRequest->isOpen()) {
                throw ValidationException::withMessages([
                    'offer' => 'Permintaan ini sudah tidak terbuka untuk penawaran.',
                ]);
            }

            if ($lockedRequest->user_id !== $customer->id) {
                throw ValidationException::withMessages([
                    'offer' => 'Permintaan ini bukan milik Anda.',
                ]);
            }

            $lockedOffer = DemandOffer::query()
                ->where('demand_request_id', $lockedRequest->id)
                ->lockForUpdate()
                ->findOrFail($offer->id);

            $offerBusiness = BusinessProfile::query()->find($lockedOffer->business_id);

            if (! $offerBusiness?->canSell()) {
                throw ValidationException::withMessages([
                    'offer' => 'Usaha pada penawaran ini sedang tidak aktif menerima pesanan.',
                ]);
            }

            $deadline = $lockedRequest->deadline->copy();
            $estimatedFinish = now()->copy()->addDays((int) $lockedOffer->estimated_days)->startOfDay();

            if ($estimatedFinish->gt($deadline->copy()->startOfDay())) {
                throw ValidationException::withMessages([
                    'offer' => 'Penawaran ini tidak bisa dipilih karena estimasi selesai melewati deadline permintaan ('.$deadline->translatedFormat('d M Y').').',
                ]);
            }

            $shippingFee = $this->shippingFeeFor($data['payment_method'], $data['delivery_method'], $offerBusiness, $addressModel);
            $offerPrice = (float) $lockedOffer->price;
            $feePercent = PlatformSetting::platformFeePercent();
            $platformFee = round($offerPrice * ($feePercent / 100), 0);
            $sellerNet = max(0, ($offerPrice + $shippingFee) - $platformFee);

            $order = Order::create([
                'user_id' => $customer->id,
                'demand_request_id' => $lockedRequest->id,
                'demand_offer_id' => $lockedOffer->id,
                'code' => $this->generateCode(),
                'source' => Order::SOURCE_DEMAND,
                'status' => Order::STATUS_PENDING,
                'payment_method' => $data['payment_method'],
                'is_sandbox' => $data['payment_method'] === 'sandbox',
                'payment_status' => Order::PAYMENT_UNPAID,
                'payment_deadline_at' => $data['payment_method'] === 'sandbox'
                    ? $this->prepaidPaymentDeadline()
                    : null,
                'delivery_method' => $data['delivery_method'],
                'shipping_address' => $data['delivery_method'] === 'delivery' ? ($data['shipping_address'] ?? null) : null,
                'total' => $offerPrice + $shippingFee,
                'platform_fee_total' => $platformFee,
                'deadline' => $deadline,
                'notes' => $data['notes'] ?? null,
            ]);

            OrderItem::create([
                'order_id' => $order->id,
                'business_id' => $lockedOffer->business_id,
                'product_id' => null,
                'name' => $lockedRequest->title,
                'quantity' => $lockedRequest->quantity,
                'price' => round($offerPrice / max(1, $lockedRequest->quantity), 2),
                'subtotal' => $offerPrice,
            ]);

            OrderBusiness::create([
                'order_id' => $order->id,
                'business_id' => $lockedOffer->business_id,
                'status' => Order::STATUS_PENDING,
                // FR-39: lihat catatan snapshot di createFromCart.
                'payment_provider' => $data['payment_method'] === 'transfer' ? $offerBusiness->payment_provider : null,
                'payment_account_number' => $data['payment_method'] === 'transfer' ? $offerBusiness->payment_account_number : null,
                'payment_account_holder' => $data['payment_method'] === 'transfer' ? $offerBusiness->payment_account_holder : null,
                'payment_qris_image' => $data['payment_method'] === 'transfer' ? $offerBusiness->payment_qris_image : null,
                'shipping_fee' => $shippingFee,
                'platform_fee' => $platformFee,
                'platform_fee_percent' => $feePercent,
                'seller_net_amount' => $sellerNet,
                'escrow_status' => OrderBusiness::ESCROW_NONE,
            ]);

            $lockedOffer->update(['status' => DemandOffer::STATUS_ACCEPTED]);
            DemandOffer::query()
                ->where('demand_request_id', $lockedRequest->id)
                ->whereKeyNot($lockedOffer->id)
                ->update(['status' => DemandOffer::STATUS_REJECTED]);

            $lockedRequest->update(['status' => DemandRequest::STATUS_SELECTED]);

            return $order;
        });
    }

    /**
     * FR-39: selesaikan pembayaran prabayar lewat simulasi gateway.
     *
     * Berlaku untuk pesanan simulasi gateway ('sandbox') dan pesanan lama
     * transfer manual yang belum lunas — termasuk bagian berstatus
     * waiting_verification/rejected karena bukti lama. Semua bagian aktif
     * yang belum lunas langsung menjadi paid per OrderBusiness; pesanan
     * lama yang dibayar di sini metode pembayarannya diperbarui menjadi
     * simulasi gateway ('sandbox', is_sandbox = true). Pesanan yang sudah
     * lunas penuh tidak diubah sama sekali. Kolom bukti lama tidak dihapus.
     *
     * @return array{order: Order, newly_paid_part_ids: array<int, int>}
     */
    public function processGatewaySimulationPayment(Order $order, string $channel = 'qris'): array
    {
        abort_unless((bool) config('payment.sandbox_enabled', false), 404, 'Simulasi gateway tidak tersedia.');

        return DB::transaction(function () use ($order, $channel): array {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);

            abort_unless(
                in_array($lockedOrder->payment_method, ['sandbox', 'transfer'], true),
                422,
                'Metode pembayaran pesanan ini bukan prabayar simulasi gateway.',
            );
            abort_if(in_array($lockedOrder->status, [Order::STATUS_CANCELLED, Order::STATUS_COMPLETED], true), 422, 'Pesanan sudah selesai atau dibatalkan.');

            if ($lockedOrder->payment_deadline_at !== null && $lockedOrder->payment_deadline_at->isPast()) {
                abort(422, 'Batas waktu pembayaran sudah lewat.');
            }

            $parts = $lockedOrder->orderBusinesses()
                ->with('business')
                ->where('status', '!=', Order::STATUS_CANCELLED)
                ->lockForUpdate()
                ->get();

            abort_if($parts->isEmpty(), 422, 'Pesanan ini tidak memiliki bagian aktif yang dapat dibayar.');

            $newlyPaidPartIds = [];

            foreach ($parts as $part) {
                if ($part->payment_status === OrderBusiness::PAYMENT_PAID) {
                    continue;
                }

                $part->update([
                    'payment_status' => OrderBusiness::PAYMENT_PAID,
                    'paid_via_simulation' => true,
                    'escrow_status' => OrderBusiness::ESCROW_NONE,
                ]);
                $newlyPaidPartIds[] = (int) $part->id;
            }

            if ($newlyPaidPartIds === []) {
                // Sudah lunas penuh (mis. pesanan transfer lama yang sudah
                // terkonfirmasi): jangan ubah metode/referensi apa pun.
                return ['order' => $lockedOrder->fresh('orderBusinesses'), 'newly_paid_part_ids' => []];
            }

            $lockedOrder->update([
                'payment_method' => 'sandbox',
                'is_sandbox' => true,
                'sandbox_channel' => $channel,
                'sandbox_reference' => 'SIM-'.now()->format('ymdHis').'-'.Str::upper(Str::random(4)),
                'paid_at' => $lockedOrder->paid_at ?? now(),
            ]);

            $this->syncPaymentStatus($lockedOrder->fresh('orderBusinesses'));

            return [
                'order' => $lockedOrder->fresh('orderBusinesses.business'),
                'newly_paid_part_ids' => $newlyPaidPartIds,
            ];
        });
    }

    /**
     * Alias kompatibilitas untuk pemanggil lama.
     */
    public function processSandboxPayment(Order $order, string $channel): void
    {
        $this->processGatewaySimulationPayment($order, $channel);
    }

    /**
     * @param  array{courier_name?: ?string, tracking_number?: ?string, delivery_notes?: ?string}  $shippingMeta
     */
    public function updatePartStatus(Order $order, BusinessProfile $business, string $status, array $shippingMeta = []): void
    {
        $allowedTransitions = [
            Order::STATUS_PENDING => [Order::STATUS_PROCESSING, Order::STATUS_CANCELLED],
            Order::STATUS_PROCESSING => [Order::STATUS_SHIPPED, Order::STATUS_CANCELLED],
            Order::STATUS_SHIPPED => [Order::STATUS_COMPLETED],
        ];

        DB::transaction(function () use ($order, $business, $status, $allowedTransitions, $shippingMeta): void {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);
            $part = $lockedOrder->orderBusinesses()
                ->where('business_id', $business->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($status, $allowedTransitions[$part->status] ?? [], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Perubahan status tidak valid.',
                ]);
            }

            if ($status === Order::STATUS_PROCESSING
                && in_array($lockedOrder->payment_method, ['transfer', 'sandbox'], true)
                && $part->payment_status !== OrderBusiness::PAYMENT_PAID) {
                throw ValidationException::withMessages([
                    'status' => 'Pembayaran bagian ini belum lunas. Pembeli harus menyelesaikan pembayaran via simulasi gateway dulu sebelum pesanan diproses.',
                ]);
            }

            $wasPaid = $part->payment_status === OrderBusiness::PAYMENT_PAID;
            $paidRefundAmount = ($status === Order::STATUS_CANCELLED && $wasPaid)
                ? $lockedOrder->payableSubtotalForPart($part)
                : 0.0;
            $attributes = ['status' => $status];

            if ($status === Order::STATUS_PROCESSING) {
                $history = $this->buildTrackingHistory(
                    $part->tracking_history ?? [],
                    OrderBusiness::TRACKING_PACKED,
                    $business->city ?: 'Workshop UMKM',
                    'Pesanan mulai dikemas oleh '.$business->name.'.'
                );
                $attributes['tracking_stage'] = OrderBusiness::TRACKING_PACKED;
                $attributes['tracking_location'] = $business->city ?: 'Workshop UMKM';
                $attributes['tracking_history'] = $history;
                $attributes['tracking_updated_at'] = now();
            }

            if ($status === Order::STATUS_SHIPPED) {
                $stage = $lockedOrder->delivery_method === 'pickup'
                    ? OrderBusiness::TRACKING_ARRIVED
                    : OrderBusiness::TRACKING_PICKED_UP;
                $location = $shippingMeta['tracking_location'] ?? ($business->city ?: 'Lokasi UMKM');
                $note = $shippingMeta['delivery_notes']
                    ?? ($lockedOrder->delivery_method === 'pickup' ? 'Siap diambil di toko' : 'Paket diserahkan ke kurir');

                $attributes['courier_name'] = $shippingMeta['courier_name'] ?? $part->courier_name ?? ($lockedOrder->delivery_method === 'pickup' ? 'Ambil di Toko' : 'Kurir UMKM');
                $attributes['tracking_number'] = $shippingMeta['tracking_number'] ?? $part->tracking_number;
                $attributes['delivery_notes'] = $shippingMeta['delivery_notes'] ?? $part->delivery_notes;
                $attributes['shipped_at'] = now();
                $attributes['auto_complete_at'] = now()->addDays(3);
                $attributes['tracking_stage'] = $stage;
                $attributes['tracking_location'] = $location;
                $attributes['tracking_history'] = $this->buildTrackingHistory($part->tracking_history ?? [], $stage, $location, $note);
                $attributes['tracking_updated_at'] = now();
            }

            if ($status === Order::STATUS_COMPLETED) {
                $attributes['tracking_stage'] = OrderBusiness::TRACKING_ARRIVED;
                $attributes['tracking_location'] = $part->tracking_location ?: 'Alamat Tujuan';
                $attributes['tracking_history'] = $this->buildTrackingHistory(
                    $part->tracking_history ?? [],
                    OrderBusiness::TRACKING_ARRIVED,
                    $attributes['tracking_location'],
                    'Pesanan telah selesai diterima.'
                );
                $attributes['tracking_updated_at'] = now();
            }

            $part->update($attributes);

            if ($status === Order::STATUS_CANCELLED) {
                $this->restockCancelledPart($lockedOrder, $part);

                if ($wasPaid && $paidRefundAmount > 0 && ! $part->isSimulationPaid()) {
                    $part->update([
                        'refund_due' => (float) $part->refund_due + $paidRefundAmount,
                        'refund_status' => Order::REFUND_PENDING,
                    ]);
                } elseif ($wasPaid && $part->isSimulationPaid()) {
                    $part->update([
                        'escrow_status' => OrderBusiness::ESCROW_REFUNDED,
                    ]);
                }

                $this->recalculateOrderTotal($lockedOrder, $part);
                $this->syncOrderRefundSummary($lockedOrder);
            }

            if ($status === Order::STATUS_COMPLETED) {
                $this->recordPartCompletion($lockedOrder, $part);
            }

            $freshOrder = $lockedOrder->fresh('orderBusinesses');
            $this->syncOrderStatus($freshOrder);
            $this->syncPaymentStatus($freshOrder);
        });
    }

    /**
     * @param  array{tracking_stage: string, tracking_location: string, delivery_notes?: ?string, courier_name?: ?string, tracking_number?: ?string}  $data
     */
    public function updatePartTracking(Order $order, BusinessProfile $business, array $data): OrderBusiness
    {
        return DB::transaction(function () use ($order, $business, $data): OrderBusiness {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);
            $part = $lockedOrder->orderBusinesses()
                ->where('business_id', $business->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                in_array($part->status, [Order::STATUS_PROCESSING, Order::STATUS_SHIPPED], true),
                422,
                'Tracking pengantaran hanya tersedia untuk pesanan yang sedang diproses atau dikirim.'
            );

            $stage = $data['tracking_stage'];
            $location = trim($data['tracking_location']);
            $note = filled($data['delivery_notes'] ?? null) ? trim((string) $data['delivery_notes']) : null;

            $attributes = [
                'tracking_stage' => $stage,
                'tracking_location' => $location,
                'tracking_history' => $this->buildTrackingHistory($part->tracking_history ?? [], $stage, $location, $note),
                'tracking_updated_at' => now(),
            ];

            if (! empty($data['courier_name'])) {
                $attributes['courier_name'] = trim((string) $data['courier_name']);
            }
            if (! empty($data['tracking_number'])) {
                $attributes['tracking_number'] = trim((string) $data['tracking_number']);
            }
            if ($note !== null) {
                $attributes['delivery_notes'] = $note;
            }

            if ($part->status === Order::STATUS_PROCESSING && $stage !== OrderBusiness::TRACKING_PACKED) {
                $attributes['status'] = Order::STATUS_SHIPPED;
                $attributes['shipped_at'] = $part->shipped_at ?? now();
                $attributes['auto_complete_at'] = $part->auto_complete_at ?? now()->addDays(3);
                $attributes['courier_name'] = $attributes['courier_name'] ?? $part->courier_name ?? 'Kurir UMKM';
            }

            $part->update($attributes);

            $freshOrder = $lockedOrder->fresh('orderBusinesses');
            $this->syncOrderStatus($freshOrder);

            return $part->fresh('business');
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $existing
     * @return array<int, array<string, mixed>>
     */
    private function buildTrackingHistory(array $existing, string $stage, string $location, ?string $note = null): array
    {
        $now = now();
        $existing[] = [
            'stage' => $stage,
            'label' => OrderBusiness::TRACKING_STAGES[$stage] ?? ucfirst(str_replace('_', ' ', $stage)),
            'location' => $location,
            'note' => $note,
            'timestamp' => $now->toIso8601String(),
            'time_label' => $now->translatedFormat('d M Y, H:i'),
        ];

        return array_slice($existing, -20);
    }

    public function confirmCodCashReceived(Order $order, BusinessProfile $business): void
    {
        DB::transaction(function () use ($order, $business): void {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);

            abort_unless($lockedOrder->payment_method === 'cod', 422, 'Hanya pesanan COD yang memakai konfirmasi tunai.');

            $part = $lockedOrder->orderBusinesses()
                ->where('business_id', $business->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($part->status === Order::STATUS_COMPLETED, 422, 'Selesaikan pengantaran/pengambilan pesanan sebelum menandai uang tunai diterima.');
            abort_if($part->payment_status === OrderBusiness::PAYMENT_PAID, 422, 'Pembayaran COD bagian ini sudah ditandai diterima.');

            $part->update([
                'payment_status' => OrderBusiness::PAYMENT_PAID,
            ]);

            $this->syncPaymentStatus($lockedOrder->fresh('orderBusinesses'));
            $lockedOrder->fresh()->update(['paid_at' => $lockedOrder->paid_at ?? now()]);
        });
    }

    public function confirmBuyerReceipt(Order $order, OrderBusiness $part, User $buyer): void
    {
        DB::transaction(function () use ($order, $part, $buyer): void {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);
            abort_unless($lockedOrder->user_id === $buyer->id, 403);

            $lockedPart = $lockedOrder->orderBusinesses()
                ->whereKey($part->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($lockedPart->status === Order::STATUS_SHIPPED, 422, 'Bagian pesanan belum berstatus dikirim / siap diambil.');

            $lockedPart->update([
                'status' => Order::STATUS_COMPLETED,
                'buyer_confirmed_at' => now(),
            ]);

            $this->recordPartCompletion($lockedOrder, $lockedPart);

            $freshOrder = $lockedOrder->fresh('orderBusinesses');
            $this->syncOrderStatus($freshOrder);
            $this->syncPaymentStatus($freshOrder);
        });
    }

    private function recordPartCompletion(Order $order, OrderBusiness $part): void
    {
        $items = $order->items()
            ->where('business_id', $part->business_id)
            ->whereNotNull('product_id')
            ->get();

        foreach ($items as $item) {
            Product::query()->whereKey($item->product_id)->increment('sold_count', $item->quantity);
        }

        $part->business?->syncCachedMetrics();
    }

    /**
     * @return bool True if real monetary refund was created; false if ordinary cancellation or sandbox demo.
     */
    public function refundDisputedPart(Order $order, OrderBusiness $part, ?string $reason = null): bool
    {
        return DB::transaction(function () use ($order, $part): bool {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);
            $lockedPart = $lockedOrder->orderBusinesses()->whereKey($part->id)->lockForUpdate()->firstOrFail();

            $isPaid = $lockedPart->payment_status === OrderBusiness::PAYMENT_PAID;
            // FR-39: keputusan refund uang nyata vs simulasi per bagian,
            // bukan per pesanan (pesanan lama bisa campuran lunas nyata + simulasi).
            $isSandbox = $lockedPart->isSimulationPaid();
            $createdRealRefund = false;

            if ($isPaid && ! $isSandbox) {
                if ($lockedPart->escrow_status !== OrderBusiness::ESCROW_REFUNDED
                    && $lockedPart->refund_status !== Order::REFUND_PENDING) {
                    $refundableAmount = $lockedOrder->payableSubtotalForPart($lockedPart);
                    $lockedPart->update([
                        'refund_due' => (float) $lockedPart->refund_due + $refundableAmount,
                        'refund_status' => Order::REFUND_PENDING,
                    ]);
                    $createdRealRefund = true;
                }
            }

            if ($lockedPart->status !== Order::STATUS_CANCELLED) {
                $partUpdates = ['status' => Order::STATUS_CANCELLED];

                if ($isPaid) {
                    $partUpdates['escrow_status'] = OrderBusiness::ESCROW_REFUNDED;
                }

                $lockedPart->update($partUpdates);

                // T7: If not yet paid (e.g. unpaid COD / waiting transfer), cancel & restock normally without refund.
                // T6: If paid, do NOT restock immediately; UMKM marks return_received when goods return.
                if (! $isPaid) {
                    $this->restockCancelledPart($lockedOrder, $lockedPart);
                }

                $this->recalculateOrderTotal($lockedOrder, $lockedPart);
            } elseif ($isPaid) {
                $lockedPart->update(['escrow_status' => OrderBusiness::ESCROW_REFUNDED]);
            }

            $this->syncOrderRefundSummary($lockedOrder);
            $freshOrder = $lockedOrder->fresh('orderBusinesses');
            $this->syncOrderStatus($freshOrder);
            $this->syncPaymentStatus($freshOrder);

            return $createdRealRefund;
        });
    }

    public function confirmDisputeReturnReceived(Order $order, OrderBusiness $part, OrderDispute $dispute): void
    {
        DB::transaction(function () use ($order, $part, $dispute): void {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);
            $lockedPart = $lockedOrder->orderBusinesses()->whereKey($part->id)->lockForUpdate()->firstOrFail();
            $lockedDispute = OrderDispute::query()->lockForUpdate()->findOrFail($dispute->id);

            abort_unless($lockedDispute->order_id === $lockedOrder->id && $lockedDispute->order_business_id === $lockedPart->id, 404);
            abort_unless($lockedDispute->status === OrderDispute::STATUS_RESOLVED_REFUND, 422, 'Komplain ini belum diselesaikan sebagai refund.');
            abort_if($lockedDispute->reason === 'barang_rusak', 422, 'Barang rusak tidak dapat dikembalikan ke stok jual.');
            abort_if($lockedDispute->return_received_at !== null, 422, 'Pengembalian barang sudah dikonfirmasi sebelumnya.');

            $lockedDispute->update([
                'return_received_at' => now(),
                'return_received_by' => auth()->id(),
            ]);

            $this->restockCancelledPart($lockedOrder, $lockedPart);
        });
    }

    public function markPartRefunded(Order $order, OrderBusiness $part, User $actor, ?string $reference = null): float
    {
        return DB::transaction(function () use ($order, $part, $actor, $reference): float {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);
            $lockedPart = $lockedOrder->orderBusinesses()->whereKey($part->id)->lockForUpdate()->firstOrFail();

            abort_unless(
                (float) $lockedPart->refund_due > 0 && $lockedPart->refund_status === Order::REFUND_PENDING,
                422,
                'Tidak ada pengembalian dana yang menunggu untuk bagian pesanan ini.',
            );

            $amount = (float) $lockedPart->refund_due;
            $ref = trim((string) ($reference ?? '')) ?: ('REF-'.$lockedPart->id.'-'.$lockedOrder->code);

            $lockedPart->update([
                'refund_due' => 0,
                'refund_status' => Order::REFUND_REFUNDED,
                'refunded_amount' => (float) $lockedPart->refunded_amount + $amount,
                'refunded_at' => now(),
                'refunded_by' => $actor->id,
                'refund_reference' => $ref,
            ]);

            $this->syncOrderRefundSummary($lockedOrder, $actor->id, $ref);

            return $amount;
        });
    }

    public function syncOrderRefundSummary(Order $order, ?int $actorId = null, ?string $reference = null): void
    {
        $parts = $order->orderBusinesses()->get();
        $pendingDue = (float) $parts
            ->where('refund_status', Order::REFUND_PENDING)
            ->sum('refund_due');

        $hasPending = $parts->contains(fn (OrderBusiness $p): bool => $p->refund_status === Order::REFUND_PENDING && (float) $p->refund_due > 0);
        $hasRefunded = $parts->contains(fn (OrderBusiness $p): bool => $p->refund_status === Order::REFUND_REFUNDED || (float) $p->refunded_amount > 0);

        $status = match (true) {
            $hasPending => Order::REFUND_PENDING,
            $hasRefunded => Order::REFUND_REFUNDED,
            default => Order::REFUND_NONE,
        };

        $updates = [
            'refund_due' => $pendingDue,
            'refund_status' => $status,
        ];

        if ($status === Order::REFUND_REFUNDED) {
            $updates['refunded_at'] = now();
            if ($actorId !== null) {
                $updates['refunded_by'] = $actorId;
            }
            if ($reference !== null) {
                $updates['refund_reference'] = $reference;
            }
        }

        $order->update($updates);
    }

    private function restockCancelledPart(Order $order, OrderBusiness $part): void
    {
        $items = $order->items()
            ->where('business_id', $part->business_id)
            ->whereNotNull('product_id')
            ->get();

        foreach ($items as $item) {
            if ($item->product_variant_id) {
                $variant = ProductVariant::query()->lockForUpdate()->find($item->product_variant_id);

                if ($variant) {
                    $variant->increment('stock', $item->quantity);
                }
            } else {
                $product = Product::query()->lockForUpdate()->find($item->product_id);

                if ($product) {
                    $product->increment('stock', $item->quantity);
                }
            }

            InventoryMovement::create([
                'product_id' => $item->product_id,
                'business_id' => $part->business_id,
                'order_id' => $order->id,
                'type' => InventoryMovement::TYPE_IN,
                'quantity' => $item->quantity,
                'note' => 'Pembatalan pesanan '.$order->code,
            ]);
        }
    }

    public function syncPaymentStatus(Order $order): void
    {
        $parts = $order->orderBusinesses()
            ->where('status', '!=', Order::STATUS_CANCELLED)
            ->get(['payment_status']);

        $paymentStatus = match (true) {
            $parts->isEmpty() => Order::PAYMENT_UNPAID,
            $parts->every(fn (OrderBusiness $part): bool => $part->payment_status === OrderBusiness::PAYMENT_PAID) => Order::PAYMENT_PAID,
            $parts->contains(fn (OrderBusiness $part): bool => $part->payment_status === OrderBusiness::PAYMENT_PAID)
                && $parts->contains(fn (OrderBusiness $part): bool => $part->payment_status !== OrderBusiness::PAYMENT_PAID) => Order::PAYMENT_PARTIAL,
            $parts->contains(fn (OrderBusiness $part): bool => $part->payment_status === OrderBusiness::PAYMENT_WAITING)
                && ! $parts->contains(fn (OrderBusiness $part): bool => in_array($part->payment_status, [OrderBusiness::PAYMENT_UNPAID, OrderBusiness::PAYMENT_REJECTED], true)) => Order::PAYMENT_WAITING,
            default => Order::PAYMENT_UNPAID,
        };

        $order->update(['payment_status' => $paymentStatus]);
    }

    public function syncOrderStatus(Order $order): void
    {
        $statuses = $order->orderBusinesses()->pluck('status');
        $active = $statuses->reject(fn (string $status): bool => $status === Order::STATUS_CANCELLED)->values();

        $orderStatus = match (true) {
            $active->isEmpty() => Order::STATUS_CANCELLED,
            $active->every(fn (string $status): bool => $status === Order::STATUS_COMPLETED) => Order::STATUS_COMPLETED,
            $active->every(fn (string $status): bool => in_array($status, [Order::STATUS_SHIPPED, Order::STATUS_COMPLETED], true)) => Order::STATUS_SHIPPED,
            $active->contains(fn (string $status): bool => in_array($status, [Order::STATUS_PROCESSING, Order::STATUS_SHIPPED, Order::STATUS_COMPLETED], true)) => Order::STATUS_PROCESSING,
            default => Order::STATUS_PENDING,
        };

        $previousStatus = $order->status;
        $attributes = ['status' => $orderStatus];

        if ($orderStatus === Order::STATUS_COMPLETED) {
            $attributes['completed_at'] = $order->completed_at ?? now();
        }

        $order->update($attributes);

        if ($orderStatus === Order::STATUS_CANCELLED && $previousStatus !== Order::STATUS_CANCELLED) {
            $this->restoreVoucherUsage($order);
        }

        if ($orderStatus === Order::STATUS_COMPLETED && $order->source === Order::SOURCE_DEMAND) {
            $order->demandRequest?->update(['status' => DemandRequest::STATUS_COMPLETED]);
        }
    }

    public function cancelByBuyer(Order $order, User $buyer): void
    {
        DB::transaction(function () use ($order, $buyer): void {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($lockedOrder->user_id !== $buyer->id) {
                abort(403);
            }

            $parts = $lockedOrder->orderBusinesses()->lockForUpdate()->get();
            $lockedOrder->setRelation('orderBusinesses', $parts);

            if (! $lockedOrder->canBeCancelledByBuyer()) {
                abort(422, 'Pesanan tidak dapat dibatalkan karena sudah diproses atau pembayaran sedang/sudah dikonfirmasi.');
            }

            foreach ($parts as $part) {
                $part->update(['status' => Order::STATUS_CANCELLED]);
                $this->restockCancelledPart($lockedOrder, $part);
            }

            $this->restoreVoucherUsage($lockedOrder);
            $freshOrder = $lockedOrder->fresh(['orderBusinesses.business.user']);

            $this->recalculateOrderTotal($freshOrder);
            $this->syncOrderStatus($freshOrder);
            $this->syncPaymentStatus($freshOrder->fresh('orderBusinesses'));

            foreach ($freshOrder->orderBusinesses as $part) {
                $part->business?->user?->notify(new SystemNotification(
                    'Pesanan '.$lockedOrder->code.' dibatalkan',
                    'Customer membatalkan pesanan '.$lockedOrder->code.'. Stok produk sudah dikembalikan.',
                    route('umkm.orders.show', $lockedOrder),
                    'x-circle',
                ));
            }
        });
    }

    public function autoCompleteShippedOrders(int $limit = 50): int
    {
        $parts = OrderBusiness::query()
            ->with(['order', 'business'])
            ->where('status', Order::STATUS_SHIPPED)
            ->whereNotNull('auto_complete_at')
            ->where('auto_complete_at', '<=', now())
            ->whereHas('order', fn ($q) => $q->whereDoesntHave('disputes', fn ($d) => $d->whereIn('status', ['open', 'seller_responded'])))
            ->limit($limit)
            ->get();

        $count = 0;

        foreach ($parts as $part) {
            if (! $part->order || ! $part->business) {
                continue;
            }

            $this->updatePartStatus($part->order, $part->business, Order::STATUS_COMPLETED);
            $count++;
        }

        return $count;
    }

    public function expireOverdueOrders(
        ?Order $target = null,
        ?int $customerId = null,
        ?int $businessId = null,
        int $limit = 100,
    ): int {
        $query = Order::query()
            ->whereIn('payment_method', ['transfer', 'sandbox'])
            ->whereNotIn('status', [Order::STATUS_CANCELLED, Order::STATUS_COMPLETED])
            ->whereNotNull('payment_deadline_at')
            ->where('payment_deadline_at', '<=', now());

        if ($target !== null) {
            $query->whereKey($target->id);
        }

        if ($customerId !== null) {
            $query->where('user_id', $customerId);
        }

        if ($businessId !== null) {
            $query->whereHas('orderBusinesses', fn ($part) => $part->where('business_id', $businessId));
        }

        $expired = 0;

        foreach ($query->limit($limit)->pluck('id') as $orderId) {
            if ($this->expireOrder((int) $orderId)) {
                $expired++;
            }
        }

        return $expired;
    }

    private function expireOrder(int $orderId): bool
    {
        return DB::transaction(function () use ($orderId): bool {
            $order = Order::query()->lockForUpdate()->find($orderId);

            if (! $order
                || ! in_array($order->payment_method, ['transfer', 'sandbox'], true)
                || $order->payment_deadline_at === null
                || ! $order->payment_deadline_at->isPast()
                || in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_COMPLETED], true)) {
                return false;
            }

            $parts = $order->orderBusinesses()->lockForUpdate()->get();
            $activeParts = $parts->reject(fn (OrderBusiness $part): bool => $part->status === Order::STATUS_CANCELLED);

            if ($activeParts->isEmpty()) {
                return false;
            }

            $expirableParts = $activeParts->filter(fn (OrderBusiness $part): bool => $part->status === Order::STATUS_PENDING
                && in_array($part->payment_status, [
                    OrderBusiness::PAYMENT_UNPAID,
                    OrderBusiness::PAYMENT_REJECTED,
                    OrderBusiness::PAYMENT_WAITING,
                ], true));

            if ($expirableParts->isEmpty()) {
                return false;
            }

            foreach ($expirableParts as $part) {
                if ($part->payment_proof) {
                    Storage::disk('local')->delete($part->payment_proof);
                    Storage::disk('public')->delete($part->payment_proof);
                }

                $part->update([
                    'status' => Order::STATUS_CANCELLED,
                    'expired_at' => now(),
                ]);
                $this->restockCancelledPart($order, $part);
                $this->recalculateOrderTotal($order, $part);
            }

            $freshOrder = $order->fresh(['orderBusinesses.business.user', 'customer']);
            $this->syncOrderStatus($freshOrder);
            $this->syncPaymentStatus($freshOrder->fresh('orderBusinesses'));

            $freshOrder->customer?->notify(new SystemNotification(
                'Pesanan '.$order->code.' kedaluwarsa',
                'Batas waktu pembayaran/verifikasi sudah lewat. Bagian yang belum terkonfirmasi dibatalkan dan stok produk dikembalikan.',
                route('orders.show', $order),
                'clock',
            ));

            foreach ($expirableParts as $expiredPart) {
                $partWithBiz = $freshOrder->orderBusinesses->firstWhere('id', $expiredPart->id);
                $partWithBiz?->business?->user?->notify(new SystemNotification(
                    'Pesanan '.$order->code.' kedaluwarsa',
                    'Pembayaran tidak terverifikasi dalam batas waktu. Bagian pesanan otomatis dibatalkan.',
                    route('umkm.orders.show', $order),
                    'clock',
                ));
            }

            return true;
        });
    }

    private function restoreVoucherUsage(Order $order): void
    {
        if ($order->voucher_id === null) {
            return;
        }

        Voucher::query()
            ->whereKey($order->voucher_id)
            ->where('used_count', '>', 0)
            ->decrement('used_count');

        $order->update(['voucher_id' => null]);
    }

    public function recalculateOrderTotal(Order $order, ?OrderBusiness $justCancelledPart = null): void
    {
        $activeParts = $order->orderBusinesses()
            ->where('status', '!=', Order::STATUS_CANCELLED)
            ->get();

        $activeBusinessIds = $activeParts->pluck('business_id');

        if ($activeBusinessIds->isEmpty()) {
            $order->update([
                'discount_amount' => 0,
                'platform_fee_total' => 0,
                'total' => 0,
            ]);

            return;
        }

        $itemsTotal = (float) $order->items()
            ->whereIn('business_id', $activeBusinessIds)
            ->sum('subtotal');

        $shippingTotal = (float) $activeParts->sum('shipping_fee');
        $discount = (float) $order->discount_amount;

        if ($justCancelledPart !== null && $discount > 0) {
            $voucher = $order->voucher_id !== null ? $order->voucher : null;

            if ($voucher?->business_id !== null) {
                if ((int) $justCancelledPart->business_id === (int) $voucher->business_id) {
                    $discount = 0.0;
                }
            } else {
                $isFreeShipping = $voucher?->type === Voucher::TYPE_FREE_SHIPPING;
                $cancelledGross = $isFreeShipping
                    ? (float) $justCancelledPart->shipping_fee
                    : ((float) $order->items()->where('business_id', $justCancelledPart->business_id)->sum('subtotal') + (float) $justCancelledPart->shipping_fee);

                $activeEligibleGross = 0.0;
                foreach ($activeParts as $activePart) {
                    if ($voucher?->is_event && ! $voucher->isEligibleForBusiness((int) $activePart->business_id)) {
                        continue;
                    }
                    $partItems = (float) $order->items()->where('business_id', $activePart->business_id)->sum('subtotal');
                    $activeEligibleGross += $isFreeShipping
                        ? (float) $activePart->shipping_fee
                        : ($partItems + (float) $activePart->shipping_fee);
                }

                $cancelledEligible = ! ($voucher?->is_event) || $voucher->isEligibleForBusiness((int) $justCancelledPart->business_id);
                $prevGross = $activeEligibleGross + ($cancelledEligible ? $cancelledGross : 0.0);

                if ($prevGross > 0 && $cancelledEligible) {
                    $discount = round($discount * ($activeEligibleGross / $prevGross), 0);
                }
            }
        }

        $discount = round(min($discount, $itemsTotal + $shippingTotal), 0);

        $order->update([
            'discount_amount' => $discount,
            'total' => round(max(0, ($itemsTotal + $shippingTotal) - $discount), 0),
        ]);

        // S2: Sync per-part platform_fee, seller_net_amount, and order.platform_fee_total
        $freshOrder = $order->fresh(['orderBusinesses', 'items', 'voucher']);
        $isFreeShipping = $freshOrder->voucher?->type === Voucher::TYPE_FREE_SHIPPING;
        $platformFeeTotal = 0.0;

        $activeParts = $freshOrder->orderBusinesses
            ->where('status', '!=', Order::STATUS_CANCELLED)
            ->sortBy('id')
            ->values();

        $partBases = [];
        foreach ($activeParts as $part) {
            $partProductTotal = (float) $freshOrder->items->where('business_id', $part->business_id)->sum('subtotal');
            $partBases[(int) $part->business_id] = $isFreeShipping
                ? (float) $part->shipping_fee
                : ($partProductTotal + (float) $part->shipping_fee);
        }

        $eligibleIds = $freshOrder->voucher !== null
            ? $this->cart->eligibleBusinessIds($freshOrder->voucher, $activeParts->pluck('business_id')->all())
            : $activeParts->pluck('business_id')->map(fn ($id): int => (int) $id)->all();

        $partDiscounts = $this->allocatePartDiscounts($discount, $eligibleIds, $partBases);

        foreach ($activeParts as $part) {
            $partProductTotal = (float) $freshOrder->items->where('business_id', $part->business_id)->sum('subtotal');
            $partGross = $partProductTotal + (float) $part->shipping_fee;
            $partDiscount = (float) ($partDiscounts[(int) $part->business_id] ?? 0.0);
            $partProductDiscount = $isFreeShipping ? 0.0 : min($partProductTotal, $partDiscount);
            $commissionBase = max(0.0, $partProductTotal - $partProductDiscount);
            $feePercent = (float) $part->platform_fee_percent;
            $platformFee = round($commissionBase * ($feePercent / 100), 0);
            $sellerNet = round(max(0.0, ($partGross - $partDiscount) - $platformFee), 0);

            $part->update([
                'platform_fee' => $platformFee,
                'seller_net_amount' => $sellerNet,
            ]);

            $platformFeeTotal += $platformFee;
        }

        $freshOrder->update(['platform_fee_total' => $platformFeeTotal]);
    }

    /**
     * Alokasi diskon pesanan ke bagian-bagian eligible secara proporsional
     * terhadap basis masing-masing bagian (ongkir saja untuk voucher
     * gratis ongkir, subtotal produk + ongkir untuk voucher lain).
     *
     * Setiap bagian dibulatkan ke rupiah bulat; sisa pembulatan dibebankan
     * ke bagian eligible terakhir sehingga jumlah diskon per bagian
     * persis sama dengan total diskon pesanan (tidak ada selisih Rp1/sen
     * antara jumlah total per bagian dan total pesanan). Urutan bagian
     * mengikuti urutan $partBases (urutan pembuatan bagian / id bagian).
     *
     * @param  array<int, int>  $eligibleBusinessIds
     * @param  array<int, float>  $partBases  business_id => basis alokasi
     * @return array<int, float> business_id => diskon bagian
     */
    private function allocatePartDiscounts(float $discountAmount, array $eligibleBusinessIds, array $partBases): array
    {
        $allocations = [];
        foreach ($partBases as $businessId => $base) {
            $allocations[(int) $businessId] = 0.0;
        }

        $discountAmount = round($discountAmount, 0);

        if ($discountAmount <= 0 || $partBases === []) {
            return $allocations;
        }

        $eligibleOrdered = array_values(array_filter(
            array_map('intval', array_keys($partBases)),
            fn (int $id): bool => in_array($id, array_map('intval', $eligibleBusinessIds), true),
        ));

        if ($eligibleOrdered === []) {
            return $allocations;
        }

        $eligibleBaseSum = 0.0;
        foreach ($eligibleOrdered as $bId) {
            $eligibleBaseSum += (float) $partBases[$bId];
        }

        if ($eligibleBaseSum <= 0) {
            return $allocations;
        }

        $allocated = 0.0;
        $lastEligibleId = end($eligibleOrdered);

        foreach ($eligibleOrdered as $bId) {
            if ($bId === $lastEligibleId) {
                $allocations[$bId] = round($discountAmount - $allocated, 0);
            } else {
                $allocations[$bId] = round($discountAmount * ((float) $partBases[$bId] / $eligibleBaseSum), 0);
                $allocated += $allocations[$bId];
            }
        }

        if ($allocations[$lastEligibleId] < 0) {
            $excess = round(-$allocations[$lastEligibleId], 0);
            $allocations[$lastEligibleId] = 0.0;

            $largestId = null;
            foreach ($eligibleOrdered as $bId) {
                if ($bId !== $lastEligibleId && ($largestId === null || $allocations[$bId] > $allocations[$largestId])) {
                    $largestId = $bId;
                }
            }

            if ($largestId !== null) {
                $allocations[$largestId] = round(max(0.0, $allocations[$largestId] - $excess), 0);
            }
        }

        return $allocations;
    }

    private function generateCode(): string
    {
        do {
            $code = 'RNY-'.now()->format('ymd').'-'.Str::upper(Str::random(4));
        } while (Order::query()->where('code', $code)->exists());

        return $code;
    }
}
