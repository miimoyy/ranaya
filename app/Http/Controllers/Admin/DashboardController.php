<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\DemandRequest;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderDispute;
use App\Models\OrderItem;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\Report;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $revenue = (float) OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('order_businesses', function ($join): void {
                $join->on('order_businesses.order_id', '=', 'order_items.order_id')
                    ->on('order_businesses.business_id', '=', 'order_items.business_id');
            })
            ->where('orders.is_sandbox', false)
            ->where('orders.payment_method', '!=', 'sandbox')
            ->where('order_businesses.status', Order::STATUS_COMPLETED)
            ->where('order_businesses.payment_status', OrderBusiness::PAYMENT_PAID)
            ->sum('order_items.subtotal');

        $netUmkmRevenue = (float) OrderBusiness::query()
            ->whereHas('order', fn ($q) => $q->where('is_sandbox', false)->where('payment_method', '!=', 'sandbox'))
            ->where('status', Order::STATUS_COMPLETED)
            ->where('payment_status', OrderBusiness::PAYMENT_PAID)
            ->sum('seller_net_amount');

        $platformFeeTotal = (float) OrderBusiness::query()
            ->whereHas('order', fn ($q) => $q->where('is_sandbox', false)->where('payment_method', '!=', 'sandbox'))
            ->where('status', Order::STATUS_COMPLETED)
            ->where('payment_status', OrderBusiness::PAYMENT_PAID)
            ->sum('platform_fee');

        $supplyGaps = Category::query()
            ->withCount([
                'products as active_products_count' => fn ($q) => $q
                    ->where('status', Product::STATUS_ACTIVE)
                    ->whereHas('business', fn ($b) => $b->where('status', BusinessProfile::STATUS_APPROVED)),
            ])
            ->get()
            ->map(function (Category $category): array {
                $openDemands = DemandRequest::query()
                    ->where('category_id', $category->id)
                    ->where('status', DemandRequest::STATUS_OPEN)
                    ->count();

                return [
                    'category_id' => $category->id,
                    'category_slug' => $category->slug,
                    'category' => $category->name,
                    'open_demands' => $openDemands,
                    'active_products' => $category->active_products_count,
                    'gap_score' => $openDemands - ($category->active_products_count * 0.2),
                ];
            })
            ->filter(fn (array $row): bool => $row['open_demands'] > 0)
            ->sortByDesc('gap_score')
            ->take(4)
            ->values();

        $pendingRefunds = Order::query()->where('refund_status', Order::REFUND_PENDING)->count();

        $days = collect(range(13, 0))->map(fn (int $offset) => now()->subDays($offset)->startOfDay());
        $recentOrdersWindow = Order::query()
            ->where('created_at', '>=', now()->subDays(13)->startOfDay())
            ->get(['created_at', 'total', 'status', 'payment_status', 'payment_method', 'is_sandbox']);

        $gmvSeries = [
            'labels' => $days->map(fn ($day) => $day->translatedFormat('d M'))->values(),
            'revenue' => $days->map(fn ($day) => (float) $recentOrdersWindow
                ->filter(fn ($order) => ! $order->isSandbox()
                    && $order->status !== Order::STATUS_CANCELLED
                    && $order->payment_status === Order::PAYMENT_PAID
                    && $order->created_at->isSameDay($day))
                ->sum('total'))->values(),
            'orders' => $days->map(fn ($day) => $recentOrdersWindow
                ->filter(fn ($order) => $order->created_at->isSameDay($day))
                ->count())->values(),
        ];

        $paymentMix = [
            'sandbox' => Order::query()->where('payment_method', 'sandbox')->count(),
            'transfer' => Order::query()->where('payment_method', 'transfer')->count(),
            'cod' => Order::query()->where('payment_method', 'cod')->count(),
        ];

        return view('admin.dashboard', [
            'stats' => [
                'pendingBusinesses' => BusinessProfile::query()->where('status', BusinessProfile::STATUS_PENDING)->count(),
                'approvedBusinesses' => BusinessProfile::query()->where('status', BusinessProfile::STATUS_APPROVED)->count(),
                'activeProducts' => Product::query()
                    ->where('status', Product::STATUS_ACTIVE)
                    ->whereHas('business', fn ($query) => $query->where('status', BusinessProfile::STATUS_APPROVED))
                    ->count(),
                'openDemands' => DemandRequest::query()->where('status', DemandRequest::STATUS_OPEN)->count(),
                'orders' => Order::query()->count(),
                'revenue' => $revenue,
                'netUmkmRevenue' => $netUmkmRevenue,
                'newReports' => Report::query()->where('status', Report::STATUS_NEW)->count(),
                'openDisputes' => OrderDispute::query()->whereIn('status', [OrderDispute::STATUS_OPEN, OrderDispute::STATUS_SELLER_RESPONDED])->count(),
                'pendingRefunds' => $pendingRefunds,
                'platformFeeTotal' => $platformFeeTotal,
                'platformFeePercent' => PlatformSetting::platformFeePercent(),
            ],
            'gmvSeries' => $gmvSeries,
            'paymentMix' => $paymentMix,
            'supplyGaps' => $supplyGaps,
            'pendingBusinesses' => BusinessProfile::query()
                ->with(['user', 'category'])
                ->where('status', BusinessProfile::STATUS_PENDING)
                ->latest()
                ->take(5)
                ->get(),
            'pendingRefundOrders' => Order::query()
                ->with('customer')
                ->where('refund_status', Order::REFUND_PENDING)
                ->latest()
                ->take(5)
                ->get(),
            'openDisputeList' => OrderDispute::query()
                ->with(['order', 'customer', 'business'])
                ->whereIn('status', [OrderDispute::STATUS_OPEN, OrderDispute::STATUS_SELLER_RESPONDED])
                ->latest()
                ->take(5)
                ->get(),
            'recentOrders' => Order::query()
                ->with('customer')
                ->latest()
                ->take(5)
                ->get(),
            'latestDemands' => DemandRequest::query()
                ->with(['category', 'customer'])
                ->latest()
                ->take(5)
                ->get(),
        ]);
    }
}
