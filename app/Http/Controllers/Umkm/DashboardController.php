<?php

namespace App\Http\Controllers\Umkm;

use App\Http\Controllers\Controller;
use App\Models\DemandRequest;
use App\Models\Message;
use App\Models\Order;
use App\Models\OrderDispute;
use App\Services\InsightService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, InsightService $insights): View
    {
        $user = $request->user();
        $business = $user->businessProfile()->firstOrFail();

        $city = normalize_city($business->city);
        $openDemandsCount = DemandRequest::query()
            ->where('status', DemandRequest::STATUS_OPEN)
            ->where('category_id', $business->category_id)
            ->whereDoesntHave('offers', fn ($q) => $q->where('business_id', $business->id))
            ->get()
            ->filter(fn (DemandRequest $demand): bool => normalize_city($demand->city) === $city)
            ->count();

        $tasks = [
            'pendingOrders' => $business->orderParts()->where('status', Order::STATUS_PENDING)->count(),
            'readyToShip' => Order::query()
                ->where('delivery_method', 'delivery')
                ->whereHas('orderBusinesses', fn ($q) => $q->where('business_id', $business->id)->where('status', Order::STATUS_PROCESSING))
                ->count(),
            'openDemands' => $openDemandsCount,
            'unreadChats' => Message::query()
                ->whereNull('read_at')
                ->where('sender_id', '!=', $user->id)
                ->whereHas('conversation', fn ($q) => $q->where('business_id', $business->id))
                ->count(),
            'openDisputes' => OrderDispute::query()
                ->where('business_id', $business->id)
                ->where('status', OrderDispute::STATUS_OPEN)
                ->count(),
            'unrepliedReviews' => $business->reviews()->whereNull('seller_reply')->count(),
            'availableBalance' => (float) $business->available_balance,
        ];

        return view('umkm.dashboard', [
            'business' => $business->load('category'),
            'data' => $insights->dashboardData($business),
            'tasks' => $tasks,
        ]);
    }
}
