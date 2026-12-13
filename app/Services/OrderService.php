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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(private CartService $cart) {}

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

            $order = Order::create([
                'user_id' => $customer->id,
                'code' => $this->generateCode(),
                'source' => Order::SOURCE_CATALOG,
                'status' => Order::STATUS_PENDING,
                'payment_method' => $data['payment_method'],
                'payment_status' => 'unpaid',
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

            foreach (array_keys($businessIds) as $businessId) {
                OrderBusiness::create([
                    'order_id' => $order->id,
                    'business_id' => $businessId,
                    'status' => Order::STATUS_PENDING,
                ]);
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

            $order = Order::create([
                'user_id' => $customer->id,
                'demand_request_id' => $lockedRequest->id,
                'demand_offer_id' => $lockedOffer->id,
                'code' => $this->generateCode(),
                'source' => Order::SOURCE_DEMAND,
                'status' => Order::STATUS_PENDING,
                'payment_method' => $data['payment_method'],
                'payment_status' => 'unpaid',
                'delivery_method' => $data['delivery_method'],
                'shipping_address' => $data['delivery_method'] === 'delivery' ? ($data['shipping_address'] ?? null) : null,
                'total' => $lockedOffer->price,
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

            $part->update(['status' => $status]);

            if ($status === Order::STATUS_CANCELLED) {
                $this->restockCancelledPart($order, $part);
            }

            $this->syncOrderStatus($order->fresh('orderBusinesses'));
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

    public function markPaid(Order $order): void
    {
        $order->update(['payment_status' => 'paid']);

        if ($order->source === Order::SOURCE_DEMAND) {
            $order->demandRequest?->update(['status' => DemandRequest::STATUS_SELECTED]);
        }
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
            $attributes['payment_status'] = 'paid';
        }

        $order->update($attributes);

        if ($orderStatus === Order::STATUS_COMPLETED && $order->source === Order::SOURCE_DEMAND) {
            $order->demandRequest?->update(['status' => DemandRequest::STATUS_COMPLETED]);
        }
    }

    private function generateCode(): string
    {
        do {
            $code = 'RNY-'.now()->format('ymd').'-'.Str::upper(Str::random(4));
        } while (Order::query()->where('code', $code)->exists());

        return $code;
    }
}
