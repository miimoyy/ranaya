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
use App\Models\PayoutRequest;
use App\Models\Product;
use App\Models\Report;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $revenue = (float) OrderItem::query()
            ->join('order_businesses', function ($join): void {
                $join->on('order_businesses.order_id', '=', 'order_items.order_id')
                    ->on('order_businesses.business_id', '=', 'order_items.business_id');
            })
            ->where('order_businesses.status', Order::STATUS_COMPLETED)
            ->where('order_businesses.payment_status', OrderBusiness::PAYMENT_PAID)
            ->sum('order_items.subtotal');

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
                'newReports' => Report::query()->where('status', Report::STATUS_NEW)->count(),
                'openDisputes' => OrderDispute::query()->whereIn('status', [OrderDispute::STATUS_OPEN, OrderDispute::STATUS_SELLER_RESPONDED])->count(),
                'pendingPayouts' => PayoutRequest::query()->where('status', PayoutRequest::STATUS_PENDING)->count(),
            ],
            'supplyGaps' => $supplyGaps,
            'pendingBusinesses' => BusinessProfile::query()
                ->with(['user', 'category'])
                ->where('status', BusinessProfile::STATUS_PENDING)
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
