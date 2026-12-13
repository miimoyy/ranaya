<?php

namespace App\Http\Controllers;

use App\Models\Order;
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

    public function showProof(Order $order): StreamedResponse
    {
        Gate::authorize('view', $order);

        abort_unless(filled($order->payment_proof), 404);

        $path = $order->payment_proof;
        $disk = Storage::disk('local');

        if (! $disk->exists($path) && Storage::disk('public')->exists($path)) {
            $disk = Storage::disk('public');
        }

        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, [
            'Content-Disposition' => 'inline; filename="bukti-transfer-'.$order->code.'.'.pathinfo($path, PATHINFO_EXTENSION).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function uploadProof(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        Gate::authorize('view', $order);
        abort_unless($order->user_id === $request->user()->id, 403);
        abort_unless($order->payment_method === 'transfer', 422, 'Bukti transfer hanya untuk metode transfer manual.');
        abort_if(in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_COMPLETED], true), 422, 'Pesanan ini sudah selesai atau dibatalkan.');
        abort_if($order->payment_status === 'paid', 422, 'Pesanan ini sudah ditandai lunas.');

        $validated = $request->validate([
            'payment_proof' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
        ], [
            'payment_proof.required' => 'Pilih file bukti transfer.',
            'payment_proof.mimes' => 'File harus berupa gambar JPG/PNG/WebP atau PDF.',
        ], ['payment_proof' => 'bukti transfer']);

        if ($order->payment_proof) {
            Storage::disk('local')->delete($order->payment_proof);
            Storage::disk('public')->delete($order->payment_proof);
        }

        $path = $validated['payment_proof']->store('payment-proofs', 'local');

        $order->update(['payment_proof' => $path]);
        $orders->markPaid($order);

        $order->load('orderBusinesses.business.user');

        foreach ($order->orderBusinesses as $part) {
            $part->business?->user?->notify(new SystemNotification(
                'Bukti transfer diunggah',
                'Customer mengunggah bukti transfer untuk pesanan '.$order->code.'. Periksa dan proses pesanan.',
                route('umkm.orders.show', $order),
                'upload',
            ));
        }

        return back()->with('success', 'Bukti transfer diunggah. Pesanan menunggu diproses UMKM.');
    }
}
