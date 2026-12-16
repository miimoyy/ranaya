<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderBusiness;
use App\Notifications\SystemNotification;
use App\Services\OrderService;
use Barryvdh\DomPDF\Facade\Pdf;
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
    public function index(Request $request): View
    {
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

    public function show(Order $order): View
    {
        Gate::authorize('view', $order);

        $order->load(['items.business', 'orderBusinesses.business', 'demandRequest', 'customer', 'reviews']);

        return view('orders.show', ['order' => $order]);
    }

    public function receipt(Request $request, Order $order): Response
    {
        Gate::authorize('view', $order);
        abort_unless($order->user_id === $request->user()->id, 403);

        $order->load(['items.business', 'orderBusinesses.business', 'demandRequest', 'customer']);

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
}
