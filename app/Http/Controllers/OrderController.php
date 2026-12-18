<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderBusiness;
use App\Notifications\SystemNotification;
use App\Services\OrderService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    public function index(Request $request, OrderService $orders): View
    {
        $orders->expireOverdueOrders();

        $filters = $request->validate([
            'status' => ['nullable', Rule::in([
                Order::STATUS_PENDING,
                Order::STATUS_PROCESSING,
                Order::STATUS_SHIPPED,
                Order::STATUS_COMPLETED,
                Order::STATUS_CANCELLED,
            ])],
            'metode' => ['nullable', Rule::in(['transfer', 'cod'])],
        ]);

        $orders = Order::query()
            ->with(['items', 'orderBusinesses.business'])
            ->where('user_id', $request->user()->id)
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['metode'] ?? null, fn ($query, $method) => $query->where('payment_method', $method))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('orders.index', [
            'orders' => $orders,
            'status' => $filters['status'] ?? '',
            'paymentMethod' => $filters['metode'] ?? '',
        ]);
    }

    public function show(Order $order, OrderService $orders): View
    {
        Gate::authorize('view', $order);

        $orders->expireOverdueOrders($order);
        $order->refresh();

        $order->load(['items.business', 'orderBusinesses.business', 'demandRequest', 'customer', 'reviews', 'disputes']);

        return view('orders.show', ['order' => $order]);
    }

    public function receipt(Request $request, Order $order): Response
    {
        Gate::authorize('view', $order);
        abort_unless($order->user_id === $request->user()->id, 403);

        $order->load(['items.business', 'orderBusinesses.business', 'demandRequest', 'customer']);

        abort_unless($order->isFullyPaid(), 403, 'Nota tersedia setelah pembayaran lunas.');

        return Pdf::loadView('pdf.order-receipt', ['order' => $order])
            ->setPaper('a4')
            ->download('nota-'.$order->code.'.pdf');
    }

    public function showProof(Order $order, OrderBusiness $part): StreamedResponse
    {
        Gate::authorize('view', $order);

        $user = request()->user();

        if (! $user->isAdmin() && $order->user_id !== $user->id) {
            $business = $user->businessProfile;
            abort_unless($business !== null && $part->business_id === $business->id, 403);
        }

        abort_unless($part->order_id === $order->id, 404);
        abort_unless(filled($part->payment_proof), 404);

        $path = $part->payment_proof;
        $disk = Storage::disk('local');

        if (! $disk->exists($path) && Storage::disk('public')->exists($path)) {
            $disk = Storage::disk('public');
        }

        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, [
            'Content-Disposition' => 'inline; filename="bukti-transfer-'.$order->code.'-'.$part->id.'.'.pathinfo($path, PATHINFO_EXTENSION).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function uploadProof(Request $request, Order $order, OrderBusiness $part, OrderService $orders): RedirectResponse
    {
        Gate::authorize('view', $order);
        abort_unless($order->user_id === $request->user()->id, 403);
        abort_unless($part->order_id === $order->id, 404);
        abort_unless($order->payment_method === 'transfer', 422, 'Bukti transfer hanya untuk metode transfer manual.');

        $orders->expireOverdueOrders($order);
        $order->refresh();

        abort_if(
            $order->payment_deadline_at !== null && $order->payment_deadline_at->isPast(),
            422,
            'Batas waktu pembayaran transfer sudah lewat. Pesanan tidak dapat dibayar.',
        );
        abort_if(in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_COMPLETED], true), 422, 'Pesanan ini sudah selesai atau dibatalkan.');
        abort_if($part->payment_status === OrderBusiness::PAYMENT_PAID, 422, 'Bagian pesanan ini sudah ditandai lunas.');

        $validated = $request->validate([
            'payment_proof' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
        ], [
            'payment_proof.required' => 'Pilih file bukti transfer.',
            'payment_proof.mimes' => 'File harus berupa gambar JPG/PNG/WebP atau PDF.',
        ], ['payment_proof' => 'bukti transfer']);

        if ($part->payment_proof) {
            Storage::disk('local')->delete($part->payment_proof);
            Storage::disk('public')->delete($part->payment_proof);
        }

        $path = $validated['payment_proof']->store('payment-proofs', 'local');

        $part->update([
            'payment_proof' => $path,
            'payment_status' => OrderBusiness::PAYMENT_WAITING,
        ]);

        $orders->syncPaymentStatus($order->fresh('orderBusinesses'));

        $part->business?->user?->notify(new SystemNotification(
            'Bukti transfer diunggah',
            'Customer mengunggah bukti transfer untuk bagian pesanan '.$order->code.'. Periksa dan konfirmasi pembayaran.',
            route('umkm.orders.show', $order),
            'upload',
        ));

        return back()->with('success', 'Bukti transfer diunggah. Menunggu verifikasi UMKM.');
    }

    public function cancel(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 403);

        $orders->cancelByBuyer($order, $request->user());

        return redirect()
            ->route('orders.show', $order)
            ->with('success', 'Pesanan berhasil dibatalkan. Stok produk telah dikembalikan.');
    }

    public function confirmReceipt(Request $request, Order $order, OrderBusiness $part, OrderService $orders): RedirectResponse
    {
        Gate::authorize('view', $order);
        abort_unless($order->user_id === $request->user()->id, 403);
        abort_unless($part->order_id === $order->id, 404);

        $orders->confirmBuyerReceipt($order, $part, $request->user());

        $part->business?->user?->notify(new SystemNotification(
            'Pesanan '.$order->code.' dikonfirmasi diterima',
            $request->user()->name.' mengonfirmasi pesanan telah diterima. Dana bagian Anda telah diproses.',
            route('umkm.orders.show', $order),
            'check-circle-2',
        ));

        return back()->with('success', 'Pesanan dikonfirmasi diterima. Terima kasih sudah berbelanja di RANAYA.');
    }

    public function paymentStatus(Request $request, Order $order, OrderService $orders): JsonResponse
    {
        Gate::authorize('view', $order);
        abort_unless($order->user_id === $request->user()->id, 403);

        $orders->expireOverdueOrders($order);
        $order->refresh();
        $order->load('orderBusinesses.business');

        return response()->json([
            'code' => $order->code,
            'status' => $order->status,
            'status_label' => $order->statusLabel(),
            'status_color' => $order->statusColor(),
            'payment_status' => $order->payment_status,
            'payment_status_label' => $order->paymentStatusLabel(),
            'payment_status_color' => $order->paymentStatusColor(),
            'payment_deadline_at' => $order->payment_deadline_at?->toIso8601String(),
            'payment_deadline_passed' => $order->isPaymentDeadlinePassed(),
            'can_cancel' => $order->canBeCancelledByBuyer(),
            'can_download_receipt' => $order->isFullyPaid(),
            'parts' => $order->orderBusinesses->map(fn (OrderBusiness $part): array => [
                'id' => $part->id,
                'business' => $part->business?->name,
                'status' => $part->status,
                'status_label' => $part->statusLabel(),
                'payment_status' => $part->payment_status,
                'payment_status_label' => $part->paymentStatusLabel(),
                'subtotal' => $part->subtotal(),
                'shipping_fee' => (float) $part->shipping_fee,
            ])->values(),
        ]);
    }
}
