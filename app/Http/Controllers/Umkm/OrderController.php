<?php

namespace App\Http\Controllers\Umkm;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $business = $request->user()->businessProfile()->firstOrFail();

        $orders = Order::query()
            ->with(['customer', 'items', 'orderBusinesses'])
            ->whereHas('orderBusinesses', fn ($query) => $query->where('business_id', $business->id))
            ->when($request->filled('status'), function ($query) use ($business, $request): void {
                $query->whereHas('orderBusinesses', fn ($part) => $part
                    ->where('business_id', $business->id)
                    ->where('status', $request->string('status')));
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('umkm.orders.index', [
            'business' => $business,
            'orders' => $orders,
            'status' => $request->string('status')->toString(),
        ]);
    }

    public function show(Request $request, Order $order): View
    {
        Gate::authorize('update', $order);

        $business = $request->user()->businessProfile;
        $order->load(['customer', 'items.product', 'orderBusinesses.business']);

        return view('umkm.orders.show', [
            'business' => $business,
            'order' => $order,
            'part' => $order->orderBusinesses->firstWhere('business_id', $business->id),
            'businessItems' => $order->items->where('business_id', $business->id),
        ]);
    }

    public function updateStatus(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        Gate::authorize('update', $order);

        $business = $request->user()->businessProfile;

        $validated = $request->validate([
            'status' => ['required', 'in:processing,shipped,completed,cancelled'],
        ], [], ['status' => 'status pesanan']);

        $orders->updatePartStatus($order, $business, $validated['status']);

        return back()->with('success', 'Status pesanan diperbarui.');
    }
}
