<?php

namespace App\Http\Controllers\Umkm;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Notifications\SystemNotification;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $business = $request->user()->businessProfile()->firstOrFail();
        $filters = $this->filters($request);

        $orders = Order::query()
            ->with(['customer', 'items', 'orderBusinesses'])
            ->whereHas('orderBusinesses', fn ($query) => $query->where('business_id', $business->id))
            ->when($filters['status'] ?? null, function ($query, string $status) use ($business): void {
                $query->whereHas('orderBusinesses', fn ($part) => $part
                    ->where('business_id', $business->id)
                    ->where('status', $status));
            })
            ->when($filters['dari'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '>=', $date))
            ->when($filters['sampai'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '<=', $date))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('umkm.orders.index', [
            'business' => $business,
            'orders' => $orders,
            'status' => $filters['status'] ?? '',
            'from' => $filters['dari'] ?? '',
            'to' => $filters['sampai'] ?? '',
        ]);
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

        $part = $order->orderBusinesses()
            ->where('business_id', $business->id)
            ->first();

        $order->customer->notify(new SystemNotification(
            $validated['status'] === Order::STATUS_COMPLETED
                ? 'Pesanan '.$order->code.' selesai'
                : 'Status pesanan '.$order->code.' diperbarui',
            $business->name.' memperbarui bagian pesanan Anda menjadi "'.($part?->statusLabel() ?? $validated['status']).'".',
            route('orders.show', $order),
            $validated['status'] === Order::STATUS_COMPLETED ? 'check-circle-2' : 'truck',
        ));

        return back()->with('success', 'Status pesanan diperbarui.');
    }
}
