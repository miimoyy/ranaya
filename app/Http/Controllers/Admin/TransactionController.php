<?php

namespace App\Http\Controllers\Admin;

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
        $filters = $this->filters($request);

        $orders = $this->query($filters, true)
            // FR-41b: items dimuat agar displayTotal() pesanan batal tidak N+1.
            ->with(['customer', 'items', 'orderBusinesses.business'])
            ->withCount('items')
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.transactions.index', [
            'orders' => $orders,
            'filters' => $filters,
            'businesses' => $this->businesses(),
            'summary' => $this->summary($this->query($filters, false)),
        ]);
    }

    public function pdf(Request $request)
    {
        $filters = $this->filters($request);

        $orders = $this->query($filters, true)
            // FR-41b: items dimuat agar displayTotal() pesanan batal tidak N+1.
            ->with(['customer', 'items', 'orderBusinesses.business'])
            ->latest()
            ->get();

        return Pdf::loadView('pdf.admin-transactions', [
            'orders' => $orders,
            'filters' => $filters,
            'summary' => $this->summary($this->query($filters, false)),
        ])->setPaper('a4', 'landscape')->download('rekap-transaksi-platform.pdf');
    }

    private function businesses()
    {
        return BusinessProfile::query()->orderBy('name')->get(['id', 'name']);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function query(array $filters, bool $includeStatus): Builder
    {
        return Order::query()
            ->when($includeStatus && ($filters['status'] ?? null), fn ($query, $status) => $query->where('status', $status))
            ->when($filters['payment_status'] ?? null, fn ($query, $paymentStatus) => $query->where('payment_status', $paymentStatus))
            ->when($filters['payment_method'] ?? null, fn ($query, $method) => $query->where('payment_method', $method))
            ->when($filters['refund_status'] ?? null, fn ($query, $refundStatus) => $query->where('refund_status', $refundStatus))
            ->when($filters['business_id'] ?? null, fn ($query, $businessId) => $query->whereHas('orderBusinesses', fn ($part) => $part->where('business_id', $businessId)))
            ->when($filters['dari'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '>=', $date))
            ->when($filters['sampai'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '<=', $date));
    }

    /**
     * @return array{total: int, completed_revenue: float, counts: array<string, int>}
     */
    private function summary(Builder $base): array
    {
        $statuses = [
            Order::STATUS_PENDING,
            Order::STATUS_PROCESSING,
            Order::STATUS_SHIPPED,
            Order::STATUS_COMPLETED,
            Order::STATUS_CANCELLED,
        ];

        $counts = [];

        foreach ($statuses as $status) {
            $counts[$status] = (clone $base)->where('status', $status)->count();
        }

        $orderIds = (clone $base)->pluck('id');

        $completedRevenue = $orderIds->isEmpty()
            ? 0.0
            : (float) OrderItem::query()
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->join('order_businesses', function ($join): void {
                    $join->on('order_businesses.order_id', '=', 'order_items.order_id')
                        ->on('order_businesses.business_id', '=', 'order_items.business_id');
                })
                ->where('orders.is_sandbox', false)
                ->where('orders.payment_method', '!=', 'sandbox')
                ->whereIn('order_items.order_id', $orderIds)
                ->where('order_businesses.status', Order::STATUS_COMPLETED)
                ->where('order_businesses.payment_status', OrderBusiness::PAYMENT_PAID)
                ->sum('order_items.subtotal');

        return [
            'total' => (clone $base)->count(),
            'completed_revenue' => $completedRevenue,
            'counts' => $counts,
        ];
    }

    /**
     * @return array<string, mixed>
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
            'payment_status' => ['nullable', Rule::in(['paid', 'partial', 'waiting_verification', 'unpaid'])],
            'payment_method' => ['nullable', Rule::in(['sandbox', 'transfer', 'cod'])],
            'refund_status' => ['nullable', Rule::in([Order::REFUND_PENDING, Order::REFUND_REFUNDED])],
            'business_id' => ['nullable', 'exists:business_profiles,id'],
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
        ]);
    }
}
