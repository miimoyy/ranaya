<?php

namespace App\Services;

use App\Models\BusinessProfile;
use App\Models\DemandOffer;
use App\Models\DemandRequest;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(private CartService $cart) {}

    public function shippingFeeFor(string $paymentMethod, string $deliveryMethod): float
    {
        if ($deliveryMethod !== 'delivery') {
            return 0.0;
        }

        return (float) config(
            'payment.shipping_fee.'.($paymentMethod === 'cod' ? 'cod' : 'transfer'),
            $paymentMethod === 'cod' ? 10000 : 15000,
        );
    }

    /**
     * @param  array{payment_method: string, delivery_method: string, shipping_address?: ?string, notes?: ?string}  $data
     */
    public function createFromCart(User $customer, array $data): Order
    {
        $items = $this->cart->items();

        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['cart' => 'Keranjang masih kosong.']);
        }

        return DB::transaction(function () use ($customer, $data, $items): Order {
            $lockedProducts = Product::query()
                ->with('business')
                ->whereIn('id', $items->pluck('product.id'))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $paymentDeadlineAt = $data['payment_method'] === 'transfer'
                ? now()->addHours((int) config('payment.transfer_deadline_hours', 24))
                : null;

            $order = Order::create([
                'user_id' => $customer->id,
                'code' => $this->generateCode(),
                'source' => Order::SOURCE_CATALOG,
                'status' => Order::STATUS_PENDING,
                'payment_method' => $data['payment_method'],
                'payment_status' => 'unpaid',
                'payment_deadline_at' => $paymentDeadlineAt,
                'delivery_method' => $data['delivery_method'],
                'shipping_address' => $data['delivery_method'] === 'delivery' ? ($data['shipping_address'] ?? null) : null,
                'total' => 0,
                'notes' => $data['notes'] ?? null,
            ]);

            $total = 0.0;
            $businessIds = [];

            foreach ($items as $item) {
                /** @var Product|null $product */
                $product = $lockedProducts->get($item['product']->id);

                if (! $product || ! $product->isActive() || ! $product->business->isApproved()) {
                    throw ValidationException::withMessages([
                        'cart' => "Produk {$item['product']->name} sudah tidak tersedia.",
                    ]);
                }

                if ($product->stock < $item['quantity']) {
                    throw ValidationException::withMessages([
                        'cart' => "Stok {$product->name} tinggal {$product->stock}.",
                    ]);
                }

                $subtotal = (float) $product->price * $item['quantity'];
                $total += $subtotal;
                $businessIds[$product->business_id] = true;

                OrderItem::create([
                    'order_id' => $order->id,
                    'business_id' => $product->business_id,
                    'product_id' => $product->id,
                    'name' => $product->name,
                    'quantity' => $item['quantity'],
                    'price' => $product->price,
                    'subtotal' => $subtotal,
                ]);

                $product->decrement('stock', $item['quantity']);

                InventoryMovement::create([
                    'product_id' => $product->id,
                    'business_id' => $product->business_id,
                    'order_id' => $order->id,
                    'type' => InventoryMovement::TYPE_OUT,
                    'quantity' => $item['quantity'],
                    'note' => "Pesanan {$order->code}",
                ]);
            }

            $shippingFee = $this->shippingFeeFor($data['payment_method'], $data['delivery_method']);

            foreach (array_keys($businessIds) as $businessId) {
                OrderBusiness::create([
                    'order_id' => $order->id,
                    'business_id' => $businessId,
                    'status' => Order::STATUS_PENDING,
                    'shipping_fee' => $shippingFee,
                ]);

                $total += $shippingFee;
            }

            $order->update(['total' => $total]);

            if ($data['payment_method'] === 'cod') {
                $order->update(['payment_status' => 'unpaid']);
            }

            $this->cart->clear();

            return $order;
        });
    }

    /**
     * @param  array{payment_method: string, delivery_method: string, shipping_address?: ?string, notes?: ?string}  $data
     */
    public function createFromOffer(User $customer, DemandRequest $demandRequest, DemandOffer $offer, array $data): Order
    {
        return DB::transaction(function () use ($customer, $demandRequest, $offer, $data): Order {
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

            $shippingFee = $this->shippingFeeFor($data['payment_method'], $data['delivery_method']);

            $order = Order::create([
                'user_id' => $customer->id,
                'demand_request_id' => $lockedRequest->id,
                'demand_offer_id' => $lockedOffer->id,
                'code' => $this->generateCode(),
                'source' => Order::SOURCE_DEMAND,
                'status' => Order::STATUS_PENDING,
                'payment_method' => $data['payment_method'],
                'payment_status' => 'unpaid',
                'payment_deadline_at' => $data['payment_method'] === 'transfer'
                    ? now()->addHours((int) config('payment.transfer_deadline_hours', 24))
                    : null,
                'delivery_method' => $data['delivery_method'],
                'shipping_address' => $data['delivery_method'] === 'delivery' ? ($data['shipping_address'] ?? null) : null,
                'total' => (float) $lockedOffer->price + $shippingFee,
                'deadline' => $deadline,
                'notes' => $data['notes'] ?? null,
            ]);

            OrderItem::create([
                'order_id' => $order->id,
                'business_id' => $lockedOffer->business_id,
                'product_id' => null,
                'name' => $lockedRequest->title,
                'quantity' => $lockedRequest->quantity,
                'price' => round((float) $lockedOffer->price / max(1, $lockedRequest->quantity), 2),
                'subtotal' => $lockedOffer->price,
            ]);

            OrderBusiness::create([
                'order_id' => $order->id,
                'business_id' => $lockedOffer->business_id,
                'status' => Order::STATUS_PENDING,
                'shipping_fee' => $shippingFee,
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

    public function updatePartStatus(Order $order, BusinessProfile $business, string $status): void
    {
        $allowedTransitions = [
            Order::STATUS_PENDING => [Order::STATUS_PROCESSING, Order::STATUS_CANCELLED],
            Order::STATUS_PROCESSING => [Order::STATUS_SHIPPED, Order::STATUS_CANCELLED],
            Order::STATUS_SHIPPED => [Order::STATUS_COMPLETED],
        ];

        DB::transaction(function () use ($order, $business, $status, $allowedTransitions): void {
            $part = $order->orderBusinesses()
                ->where('business_id', $business->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($status, $allowedTransitions[$part->status] ?? [], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Perubahan status tidak valid.',
                ]);
            }

            if ($status === Order::STATUS_PROCESSING
                && $order->payment_method === 'transfer'
                && $part->payment_status !== OrderBusiness::PAYMENT_PAID) {
                throw ValidationException::withMessages([
                    'status' => 'Pembayaran bagian ini belum terkonfirmasi. Konfirmasi pembayaran dulu sebelum memproses.',
                ]);
            }

            $attributes = ['status' => $status];

            if ($status === Order::STATUS_COMPLETED && $order->payment_method === 'cod') {
                $attributes['payment_status'] = OrderBusiness::PAYMENT_PAID;
            }

            $part->update($attributes);

            if ($status === Order::STATUS_CANCELLED) {
                $this->restockCancelledPart($order, $part);
            }

            $this->syncOrderStatus($order->fresh('orderBusinesses'));
            $this->syncPaymentStatus($order->fresh('orderBusinesses'));
        });
    }

    private function restockCancelledPart(Order $order, OrderBusiness $part): void
    {
        $items = $order->items()
            ->where('business_id', $part->business_id)
            ->whereNotNull('product_id')
            ->get();

        foreach ($items as $item) {
            $product = Product::query()->lockForUpdate()->find($item->product_id);

            if (! $product) {
                continue;
            }

            $product->increment('stock', $item->quantity);

            InventoryMovement::create([
                'product_id' => $product->id,
                'business_id' => $part->business_id,
                'order_id' => $order->id,
                'type' => InventoryMovement::TYPE_IN,
                'quantity' => $item->quantity,
                'note' => 'Pembatalan pesanan '.$order->code,
            ]);
        }
    }

    public function confirmPartPayment(Order $order, BusinessProfile $business): void
    {
        $this->updatePartPayment($order, $business, OrderBusiness::PAYMENT_PAID);
    }

    public function rejectPartPayment(Order $order, BusinessProfile $business): void
    {
        $this->updatePartPayment($order, $business, OrderBusiness::PAYMENT_REJECTED);
    }

    private function updatePartPayment(Order $order, BusinessProfile $business, string $status): void
    {
        DB::transaction(function () use ($order, $business, $status): void {
            $part = $order->orderBusinesses()
                ->where('business_id', $business->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($part->payment_status !== OrderBusiness::PAYMENT_WAITING) {
                throw ValidationException::withMessages([
                    'payment' => 'Status pembayaran bagian ini tidak bisa diubah.',
                ]);
            }

            if ($status === OrderBusiness::PAYMENT_REJECTED && $part->payment_proof) {
                Storage::disk('local')->delete($part->payment_proof);
                Storage::disk('public')->delete($part->payment_proof);
            }

            $attributes = ['payment_status' => $status];

            if ($status === OrderBusiness::PAYMENT_REJECTED) {
                $attributes['payment_proof'] = null;
            }

            $part->update($attributes);

            $this->syncPaymentStatus($order->fresh('orderBusinesses'));
        });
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

        $attributes = ['status' => $orderStatus];

        if ($orderStatus === Order::STATUS_COMPLETED) {
            $attributes['completed_at'] = $order->completed_at ?? now();
        }

        $order->update($attributes);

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

            $freshOrder = $lockedOrder->fresh(['orderBusinesses.business.user']);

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

    public function expireOverdueOrders(?Order $target = null): int
    {
        $query = Order::query()
            ->where('payment_method', 'transfer')
            ->whereNotIn('status', [Order::STATUS_CANCELLED, Order::STATUS_COMPLETED])
            ->whereNotNull('payment_deadline_at')
            ->where('payment_deadline_at', '<=', now());

        if ($target !== null) {
            $query->whereKey($target->id);
        }

        $expired = 0;

        foreach ($query->pluck('id') as $orderId) {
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
                || $order->payment_method !== 'transfer'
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

            $eligible = $activeParts->every(fn (OrderBusiness $part): bool => $part->status === Order::STATUS_PENDING
                && in_array($part->payment_status, [OrderBusiness::PAYMENT_UNPAID, OrderBusiness::PAYMENT_REJECTED], true));

            if (! $eligible) {
                return false;
            }

            foreach ($activeParts as $part) {
                $part->update(['status' => Order::STATUS_CANCELLED]);
                $this->restockCancelledPart($order, $part);
            }

            $freshOrder = $order->fresh(['orderBusinesses.business.user', 'customer']);

            $this->syncOrderStatus($freshOrder);
            $this->syncPaymentStatus($freshOrder->fresh('orderBusinesses'));

            $freshOrder->customer?->notify(new SystemNotification(
                'Pesanan '.$order->code.' kedaluwarsa',
                'Batas waktu pembayaran transfer sudah lewat. Pesanan otomatis dibatalkan dan stok produk dikembalikan.',
                route('orders.show', $order),
                'clock',
            ));

            foreach ($freshOrder->orderBusinesses as $part) {
                $part->business?->user?->notify(new SystemNotification(
                    'Pesanan '.$order->code.' kedaluwarsa',
                    'Customer tidak menyelesaikan pembayaran dalam batas waktu. Pesanan otomatis dibatalkan.',
                    route('umkm.orders.show', $order),
                    'clock',
                ));
            }

            return true;
        });
    }

    private function generateCode(): string
    {
        do {
            $code = 'RNY-'.now()->format('ymd').'-'.Str::upper(Str::random(4));
        } while (Order::query()->where('code', $code)->exists());

        return $code;
    }
}
