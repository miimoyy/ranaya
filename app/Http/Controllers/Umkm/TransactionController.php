<?php

namespace App\Http\Controllers\Umkm;

use App\Http\Controllers\Controller;
use App\Models\BusinessProfile;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderItem;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TransactionController extends Controller
{
    public function index(Request $request): View
    {
        $business = $request->user()->businessProfile()->firstOrFail();
        $filters = $this->filters($request);

        $filteredIds = (clone $this->query($business, $filters))->pluck('id');

        $orders = $this->query($business, $filters)
            ->with(['customer', 'items', 'orderBusinesses'])
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('umkm.transactions.index', [
            'business' => $business,
            'orders' => $orders,
            'status' => $filters['status'] ?? '',
            'from' => $filters['dari'] ?? '',
            'to' => $filters['sampai'] ?? '',
            'summary' => $this->summary($business, $filteredIds->all()),
        ]);
    }

    public function pdf(Request $request)
    {
        $business = $request->user()->businessProfile()->firstOrFail();
        $filters = $this->filters($request);

        $filteredIds = (clone $this->query($business, $filters))->pluck('id');

        $orders = $this->query($business, $filters)
            ->with(['customer', 'items', 'orderBusinesses'])
            ->latest()
            ->get();

        return Pdf::loadView('pdf.umkm-transactions', [
            'business' => $business,
            'orders' => $orders,
            'status' => $filters['status'] ?? '',
            'from' => $filters['dari'] ?? '',
            'to' => $filters['sampai'] ?? '',
            'summary' => $this->summary($business, $filteredIds->all()),
        ])->setPaper('a4', 'landscape')->download('rekap-transaksi-'.$business->slug.'.pdf');
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function query(BusinessProfile $business, array $filters): Builder
    {
        return Order::query()
            ->whereHas('orderBusinesses', fn ($part) => $part->where('business_id', $business->id))
            ->when($filters['status'] ?? null, function ($query, string $status) use ($business): void {
                $query->whereHas('orderBusinesses', fn ($part) => $part
                    ->where('business_id', $business->id)
                    ->where('status', $status));
            })
            ->when($filters['dari'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '>=', $date))
            ->when($filters['sampai'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '<=', $date));
    }

    /**
     * @param  array<int, int>  $orderIds
     * @return array{count: int, gross: float, paid: int}
     */
    private function summary(BusinessProfile $business, array $orderIds): array
    {
        $realOrderIds = $orderIds === []
            ? []
            : Order::query()
                ->whereIn('id', $orderIds)
                ->where('is_sandbox', false)
                ->where('payment_method', '!=', 'sandbox')
                ->pluck('id')
                ->all();

        $productGross = $realOrderIds === []
            ? 0.0
            : (float) OrderItem::query()
                ->join('order_businesses', function ($join): void {
                    $join->on('order_businesses.order_id', '=', 'order_items.order_id')
                        ->on('order_businesses.business_id', '=', 'order_items.business_id');
                })
                ->where('order_items.business_id', $business->id)
                ->whereIn('order_items.order_id', $realOrderIds)
                ->where('order_businesses.status', '!=', Order::STATUS_CANCELLED)
                ->sum('order_items.subtotal');

        $shippingGross = $realOrderIds === []
            ? 0.0
            : (float) OrderBusiness::query()
                ->where('business_id', $business->id)
                ->whereIn('order_id', $realOrderIds)
                ->where('status', '!=', Order::STATUS_CANCELLED)
                ->sum('shipping_fee');

        $platformFeeSum = $realOrderIds === []
            ? 0.0
            : (float) OrderBusiness::query()
                ->where('business_id', $business->id)
                ->whereIn('order_id', $realOrderIds)
                ->where('status', '!=', Order::STATUS_CANCELLED)
                ->sum('platform_fee');

        $activeRealParts = $realOrderIds === []
            ? collect()
            : OrderBusiness::query()
                ->with(['order.items', 'order.voucher', 'order.orderBusinesses'])
                ->where('business_id', $business->id)
                ->whereIn('order_id', $realOrderIds)
                ->where('status', '!=', Order::STATUS_CANCELLED)
                ->get();

        $netSum = (float) $activeRealParts->sum(function (OrderBusiness $part): float {
            if ((float) $part->seller_net_amount > 0) {
                return (float) $part->seller_net_amount;
            }

            if (! $part->order) {
                return 0.0;
            }

            return max(0.0, $part->order->payableSubtotalForPart($part) - (float) $part->platform_fee);
        });

        return [
            'count' => count($orderIds),
            'gross' => $productGross + $shippingGross,
            'platform_fee' => $platformFeeSum,
            'net' => $netSum,
            'paid' => $realOrderIds === []
                ? 0
                : OrderBusiness::query()
                    ->where('business_id', $business->id)
                    ->whereIn('order_id', $realOrderIds)
                    ->where('payment_status', OrderBusiness::PAYMENT_PAID)
                    ->count(),
        ];
    }

    /**
     * @return array{status?: ?string, dari?: ?string, sampai?: ?string}
     */
    private function filters(Request $request): array
    {
        return $request->validate([
            'status' => ['nullable', Rule::in([
                Order::STATUS_PENDING,
                Order::STATUS_PROCESSING,
                Order::STATUS_SHIPPED,
                Order::STATUS_COMPLETED,
                Order::STATUS_CANCELLED,
            ])],
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
        ]);
    }
}
