<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Notifications\SystemNotification;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request, OrderService $orders): View
    {
        $orders->expireOverdueOrders();

        if (cache()->add('orders.auto_complete_tick', true, 300)) {
            $orders->autoCompleteShippedOrders();
        }

        $orders = Order::query()
            // FR-41: items dimuat agar displayTotal() pesanan batal tidak N+1.
            ->with(['customer', 'orderBusinesses.business', 'items'])
            ->withCount('items')
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->filled('metode'), fn ($query) => $query->where('payment_method', $request->string('metode')))
            ->when($request->filled('refund'), fn ($query) => $query->where('refund_status', $request->string('refund')))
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
            'metode' => $request->string('metode')->toString(),
            'refund' => $request->string('refund')->toString(),
            'search' => $request->string('q')->toString(),
        ]);
    }

    public function show(Order $order, OrderService $orders): View
    {
        $orders->expireOverdueOrders($order);
        $order->refresh();

        $order->load(['customer', 'items.business', 'orderBusinesses.business', 'demandRequest', 'disputes']);

        return view('admin.orders.show', ['order' => $order]);
    }

    public function markRefunded(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        $validated = $request->validate([
            'order_business_id' => ['nullable', 'integer'],
            'refund_reference' => ['nullable', 'string', 'max:120'],
        ], [], ['refund_reference' => 'nomor referensi transfer']);

        $pendingParts = $order->orderBusinesses()
            ->where('refund_status', Order::REFUND_PENDING)
            ->where('refund_due', '>', 0)
            ->when(! empty($validated['order_business_id']), fn ($q) => $q->whereKey((int) $validated['order_business_id']))
            ->get();

        abort_if($pendingParts->isEmpty(), 422, 'Tidak ada pengembalian dana yang menunggu.');

        $reference = trim((string) ($validated['refund_reference'] ?? '')) ?: ('REF-ADM-'.$order->code);
        $totalRefundedNow = 0.0;

        foreach ($pendingParts as $part) {
            $totalRefundedNow += $orders->markPartRefunded($order, $part, $request->user(), $reference);
        }

        $order->customer?->notify(new SystemNotification(
            'Pengembalian dana '.$order->code.' selesai',
            'Dana sebesar '.rupiah($totalRefundedNow).' telah ditandai selesai dikembalikan (Ref: '.$reference.').',
            route('refunds.index'),
            'check-circle-2',
        ));

        return back()->with('success', 'Pengembalian dana ditandai sudah selesai.');
    }
}
