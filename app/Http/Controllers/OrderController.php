<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $orders = Order::query()
            ->with(['items', 'orderBusinesses.business'])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(10);

        return view('orders.index', ['orders' => $orders]);
    }

    public function show(Order $order): View
    {
        Gate::authorize('view', $order);

        $order->load(['items.business', 'orderBusinesses.business', 'demandRequest', 'customer']);

        return view('orders.show', ['order' => $order]);
    }

    public function uploadProof(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        Gate::authorize('view', $order);
        abort_unless($order->user_id === $request->user()->id, 403);
        abort_unless($order->payment_method === 'transfer', 422, 'Bukti transfer hanya untuk metode transfer manual.');

        $validated = $request->validate([
            'payment_proof' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
        ], [
            'payment_proof.required' => 'Pilih file bukti transfer.',
            'payment_proof.mimes' => 'File harus berupa gambar JPG/PNG/WebP atau PDF.',
        ], ['payment_proof' => 'bukti transfer']);

        if ($order->payment_proof) {
            Storage::disk('public')->delete($order->payment_proof);
        }

        $path = $validated['payment_proof']->store('payment-proofs', 'public');

        $order->update(['payment_proof' => $path]);
        $orders->markPaid($order);

        return back()->with('success', 'Bukti transfer diunggah. Pesanan menunggu diproses UMKM.');
    }
}
