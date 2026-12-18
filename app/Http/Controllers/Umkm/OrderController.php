<?php

namespace App\Http\Controllers\Umkm;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderDispute;
use App\Notifications\SystemNotification;
use App\Services\OrderService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request, OrderService $orders): View
    {
        $business = $request->user()->businessProfile()->firstOrFail();
        $orders->expireOverdueOrders(null, null, $business->id);

        if (cache()->add('orders.auto_complete_tick', true, 300)) {
            $orders->autoCompleteShippedOrders();
        }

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

    public function deliveries(Request $request): View
    {
        $business = $request->user()->businessProfile()->firstOrFail();

        $orders = Order::query()
            ->with(['customer', 'items', 'orderBusinesses'])
            ->where('delivery_method', 'delivery')
            ->whereHas('orderBusinesses', fn ($query) => $query
                ->where('business_id', $business->id)
                ->whereIn('status', [Order::STATUS_PROCESSING, Order::STATUS_SHIPPED]))
            ->latest()
            ->paginate(15);

        return view('umkm.orders.deliveries', [
            'business' => $business,
            'orders' => $orders,
        ]);
    }

    public function packingSlip(Request $request, Order $order): Response
    {
        Gate::authorize('update', $order);

        $business = $request->user()->businessProfile;
        $order->load(['customer', 'items', 'orderBusinesses']);

        $part = $order->orderBusinesses->firstWhere('business_id', $business->id);
        $businessItems = $order->items->where('business_id', $business->id);

        return Pdf::loadView('pdf.packing-slip', [
            'business' => $business,
            'order' => $order,
            'part' => $part,
            'businessItems' => $businessItems,
        ])->setPaper('a5', 'portrait')->download('label-kirim-'.$order->code.'.pdf');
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

    public function show(Request $request, Order $order, OrderService $orders): View
    {
        Gate::authorize('update', $order);

        $orders->expireOverdueOrders($order);
        $order->refresh();

        $business = $request->user()->businessProfile;
        $order->load(['customer', 'items.product', 'orderBusinesses.business', 'disputes']);

        return view('umkm.orders.show', [
            'business' => $business,
            'order' => $order,
            'part' => $order->orderBusinesses->firstWhere('business_id', $business->id),
            'businessItems' => $order->items->where('business_id', $business->id),
            'disputes' => $order->disputes->where('business_id', $business->id),
        ]);
    }

    public function updateStatus(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        Gate::authorize('update', $order);

        $business = $request->user()->businessProfile;

        $validated = $request->validate([
            'status' => ['required', 'in:processing,shipped,completed,cancelled'],
            'courier_name' => ['nullable', 'string', 'max:80'],
            'tracking_number' => ['nullable', 'string', 'max:100'],
            'delivery_notes' => ['nullable', 'string', 'max:300'],
        ], [], [
            'status' => 'status pesanan',
            'courier_name' => 'kurir / pengantar',
            'tracking_number' => 'nomor resi',
            'delivery_notes' => 'catatan pengiriman',
        ]);

        $orders->expireOverdueOrders($order);
        $orders->updatePartStatus($order->fresh(), $business, $validated['status'], [
            'courier_name' => $validated['courier_name'] ?? null,
            'tracking_number' => $validated['tracking_number'] ?? null,
            'delivery_notes' => $validated['delivery_notes'] ?? null,
        ]);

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

    public function updateTracking(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        Gate::authorize('update', $order);

        $business = $request->user()->businessProfile;

        $validated = $request->validate([
            'tracking_stage' => ['required', Rule::in(array_keys(OrderBusiness::TRACKING_STAGES))],
            'tracking_location' => ['required', 'string', 'max:150'],
            'delivery_notes' => ['nullable', 'string', 'max:300'],
            'courier_name' => ['nullable', 'string', 'max:80'],
            'tracking_number' => ['nullable', 'string', 'max:100'],
        ], [], [
            'tracking_stage' => 'tahap pengantaran',
            'tracking_location' => 'lokasi terkini',
            'delivery_notes' => 'catatan lokasi',
            'courier_name' => 'kurir / pengantar',
            'tracking_number' => 'nomor resi',
        ]);

        $orders->expireOverdueOrders($order);
        $part = $orders->updatePartTracking($order->fresh(), $business, $validated);

        $order->customer->notify(new SystemNotification(
            'Update pengantaran '.$order->code,
            $business->name.': '.$part->trackingStageLabel().' — Lokasi: '.$part->tracking_location,
            route('orders.show', $order),
            'truck',
        ));

        return back()->with('success', 'Tracking pengantaran berhasil diperbarui ('.$part->tracking_location.').');
    }

    public function confirmPayment(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        Gate::authorize('update', $order);

        $business = $request->user()->businessProfile;
        $orders->confirmPartPayment($order, $business);

        $order->customer->notify(new SystemNotification(
            'Pembayaran '.$order->code.' dikonfirmasi',
            $business->name.' mengonfirmasi pembayaran bagian pesanan Anda.',
            route('orders.show', $order),
            'check-circle-2',
        ));

        return back()->with('success', 'Pembayaran bagian Anda dikonfirmasi.');
    }

    public function confirmCodPayment(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        Gate::authorize('update', $order);

        $business = $request->user()->businessProfile;
        $orders->confirmCodCashReceived($order, $business);

        $order->customer->notify(new SystemNotification(
            'Pembayaran COD '.$order->code.' dicatat lunas',
            $business->name.' menandai uang tunai COD telah diterima.',
            route('orders.show', $order),
            'banknote',
        ));

        return back()->with('success', 'Pembayaran COD ditandai lunas (uang tunai diterima).');
    }

    public function rejectPayment(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        Gate::authorize('update', $order);

        $business = $request->user()->businessProfile;
        $orders->rejectPartPayment($order, $business);

        $order->customer->notify(new SystemNotification(
            'Bukti transfer '.$order->code.' ditolak',
            $business->name.' menolak bukti transfer bagian pesanan Anda. Silakan unggah ulang bukti yang benar.',
            route('orders.show', $order),
            'x-circle',
        ));

        return back()->with('success', 'Bukti transfer ditolak. Customer dapat mengunggah ulang.');
    }

    public function respondDispute(Request $request, Order $order, OrderDispute $dispute): RedirectResponse
    {
        Gate::authorize('update', $order);
        $business = $request->user()->businessProfile;
        abort_unless($dispute->order_id === $order->id && $dispute->business_id === $business->id, 403);
        abort_unless($dispute->isOpen(), 422, 'Komplain ini sudah ditutup.');

        $validated = $request->validate([
            'seller_response' => ['required', 'string', 'min:5', 'max:1500'],
        ], [], ['seller_response' => 'tanggapan UMKM']);

        $dispute->update([
            'seller_response' => $validated['seller_response'],
            'status' => OrderDispute::STATUS_SELLER_RESPONDED,
        ]);

        $order->customer?->notify(new SystemNotification(
            'Tanggapan komplain '.$order->code,
            $business->name.' menanggapi komplain Anda. Admin akan membantu penyelesaian akhir jika diperlukan.',
            route('orders.show', $order),
            'message-square',
        ));

        return back()->with('success', 'Tanggapan komplain berhasil dikirim.');
    }

    public function markRefunded(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        Gate::authorize('update', $order);
        $business = $request->user()->businessProfile;

        $part = $order->orderBusinesses()
            ->where('business_id', $business->id)
            ->firstOrFail();

        abort_unless(
            (float) $part->refund_due > 0 && $part->refund_status === Order::REFUND_PENDING,
            403,
            'Tidak ada kewajiban pengembalian dana yang menunggu untuk bagian usaha Anda.'
        );

        $validated = $request->validate([
            'refund_reference' => ['nullable', 'string', 'max:120'],
        ], [], ['refund_reference' => 'nomor referensi transfer']);

        $reference = trim((string) ($validated['refund_reference'] ?? '')) ?: ('REF-UMKM-'.$part->id.'-'.$order->code);
        $refundedAmount = $orders->markPartRefunded($order, $part, $request->user(), $reference);

        $order->customer?->notify(new SystemNotification(
            'Refund bagian '.$business->name.' ('.$order->code.') dikirim',
            'Dana refund sebesar '.rupiah($refundedAmount).' dari '.$business->name.' telah ditransfer langsung (Ref: '.$reference.').',
            route('refunds.index'),
            'check-circle-2',
        ));

        return back()->with('success', 'Pengembalian dana bagian usaha Anda ditandai selesai.');
    }

    public function confirmDisputeReturn(Request $request, Order $order, OrderDispute $dispute, OrderService $orders): RedirectResponse
    {
        Gate::authorize('update', $order);
        $business = $request->user()->businessProfile;
        abort_unless($dispute->order_id === $order->id && $dispute->business_id === $business->id, 403);

        $part = $order->orderBusinesses()->where('business_id', $business->id)->firstOrFail();
        $orders->confirmDisputeReturnReceived($order, $part, $dispute);

        return back()->with('success', 'Barang retur dikonfirmasi diterima kembali dan stok telah dikembalikan.');
    }
}
