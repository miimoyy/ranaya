<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\ProductVariant;
use App\Notifications\SystemNotification;
use App\Services\CartService;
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
        $orders->expireOverdueOrders(null, $request->user()->id);

        if (cache()->add('orders.auto_complete_tick', true, 300)) {
            $orders->autoCompleteShippedOrders();
        }

        $filters = $request->validate([
            'status' => ['nullable', Rule::in([
                Order::STATUS_PENDING,
                Order::STATUS_PROCESSING,
                Order::STATUS_SHIPPED,
                Order::STATUS_COMPLETED,
                Order::STATUS_CANCELLED,
            ])],
            'metode' => ['nullable', Rule::in(['sandbox', 'transfer', 'cod'])],
            'q' => ['nullable', 'string', 'max:80'],
        ]);

        $search = trim((string) ($filters['q'] ?? ''));

        $orders = Order::query()
            ->with(['items.product.primaryImage', 'orderBusinesses.business'])
            ->where('user_id', $request->user()->id)
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['metode'] ?? null, fn ($query, $method) => $query->where('payment_method', $method))
            ->when($search !== '', function ($query) use ($search): void {
                $term = '%'.$search.'%';
                $query->where(fn ($inner) => $inner
                    ->where('code', 'like', $term)
                    ->orWhereHas('items', fn ($i) => $i->where('name', 'like', $term))
                    ->orWhereHas('orderBusinesses.business', fn ($b) => $b->where('name', 'like', $term)));
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('orders.index', [
            'orders' => $orders,
            'status' => $filters['status'] ?? '',
            'paymentMethod' => $filters['metode'] ?? '',
            'search' => $search,
        ]);
    }

    public function show(Order $order, OrderService $orders): View
    {
        Gate::authorize('view', $order);

        $orders->expireOverdueOrders($order);
        $order->refresh();

        $order->load(['items.business', 'orderBusinesses.business', 'demandRequest', 'customer', 'reviews', 'disputes', 'voucher']);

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
        abort_if($part->status === Order::STATUS_CANCELLED, 422, 'Bagian pesanan ini sudah dibatalkan.');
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

    public function reorder(Request $request, Order $order, CartService $cart): RedirectResponse
    {
        Gate::authorize('view', $order);
        abort_unless($order->user_id === $request->user()->id, 403);
        abort_unless($order->source === Order::SOURCE_CATALOG, 422, 'Hanya pesanan katalog yang dapat dibeli lagi.');

        $order->load('items.product.business');
        $added = 0;

        foreach ($order->items as $item) {
            $product = $item->product;
            if (! $product || ! $product->isActive() || ! $product->business?->canSell()) {
                continue;
            }

            $variant = $item->product_variant_id
                ? ProductVariant::query()->where('product_id', $product->id)->where('is_active', true)->find($item->product_variant_id)
                : null;

            $availableStock = $variant ? $variant->stock : $product->stock;
            if ($availableStock < 1) {
                continue;
            }

            $qty = min((int) $item->quantity, $availableStock);
            if ($qty > 0) {
                $cart->add($product, $qty, $variant);
                $added++;
            }
        }

        if ($added === 0) {
            return back()->with('error', 'Produk dari pesanan ini sedang tidak tersedia atau stok habis.');
        }

        return redirect()->route('cart.index')->with('success', "{$added} item dari {$order->code} ditambahkan ke keranjang.");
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
            'tracking_signature' => $order->orderBusinesses
                ->map(fn (OrderBusiness $part): string => $part->id.':'.$part->status.':'.($part->tracking_stage ?? '').':'.($part->tracking_location ?? '').':'.count($part->tracking_history ?? []))
                ->implode('|'),
            'parts' => $order->orderBusinesses->map(fn (OrderBusiness $part): array => [
                'id' => $part->id,
                'business' => $part->business?->name,
                'status' => $part->status,
                'status_label' => $part->statusLabel(),
                'payment_status' => $part->payment_status,
                'payment_status_label' => $part->paymentStatusLabel(),
                'subtotal' => $part->subtotal(),
                'shipping_fee' => (float) $part->shipping_fee,
                'courier_name' => $part->courier_name,
                'tracking_number' => $part->tracking_number,
                'delivery_notes' => $part->delivery_notes,
                'tracking_stage' => $part->tracking_stage,
                'tracking_stage_label' => $part->trackingStageLabel(),
                'tracking_progress_index' => $part->trackingProgressIndex(),
                'tracking_location' => $part->tracking_location,
                'tracking_updated_at' => $part->tracking_updated_at?->toIso8601String(),
                'tracking_updated_human' => $part->tracking_updated_at?->diffForHumans(),
                'tracking_history' => $part->tracking_history ?? [],
            ])->values(),
        ]);
    }
}
