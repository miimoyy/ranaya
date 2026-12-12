<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BusinessProfile;
use App\Models\DemandRequest;
use App\Models\Order;
use App\Models\Product;
use App\Models\Report;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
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
                'revenue' => (float) Order::query()->where('status', Order::STATUS_COMPLETED)->sum('total'),
                'newReports' => Report::query()->where('status', Report::STATUS_NEW)->count(),
            ],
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
