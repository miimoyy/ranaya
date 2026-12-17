<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request, OrderService $orders): View
    {
        $orders->expireOverdueOrders();

        $orders = Order::query()
            ->with(['customer', 'orderBusinesses.business'])
            ->withCount('items')
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->filled('q'), function ($query) use ($request): void {
                $term = '%'.$request->string('q').'%';
                $query->where(fn ($inner) => $inner->where('code', 'like', $term)->orWhereHas('customer', fn ($user) => $user->where('name', 'like', $term)));
            })
            ->latest()
            ->paginate(12)
            ->withQueryString();

        return view('admin.orders.index', [
            'orders' => $orders,
            'status' => $request->string('status')->toString(),
            'search' => $request->string('q')->toString(),
        ]);
    }

    public function show(Order $order, OrderService $orders): View
    {
        $orders->expireOverdueOrders($order);
        $order->refresh();

        $order->load(['customer', 'items.business', 'orderBusinesses.business', 'demandRequest']);

        return view('admin.orders.show', ['order' => $order]);
    }
}
