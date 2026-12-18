<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Notifications\SystemNotification;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SandboxPaymentController extends Controller
{
    public function show(Request $request, Order $order, OrderService $orders): View|RedirectResponse
    {
        Gate::authorize('view', $order);
        abort_unless($order->user_id === $request->user()->id, 403);
        abort_unless($order->payment_method === 'sandbox', 404);

        $orders->expireOverdueOrders($order);
        $order->refresh();

        if ($order->isPaid()) {
            return redirect()->route('orders.show', $order)->with('success', 'Pesanan ini sudah dibayar.');
        }

        $order->load(['orderBusinesses.business', 'items']);

        return view('orders.sandbox', [
            'order' => $order,
            'channels' => [
                'qris' => ['label' => 'QRIS RANAYA (Instan)', 'code' => 'QRIS-'.strtoupper(substr(md5($order->code), 0, 8))],
                'va_bca' => ['label' => 'Virtual Account BCA', 'code' => '88012'.str_pad((string) $order->id, 8, '0', STR_PAD_LEFT)],
                'va_mandiri' => ['label' => 'Virtual Account Mandiri', 'code' => '89012'.str_pad((string) $order->id, 8, '0', STR_PAD_LEFT)],
                'ewallet_gopay' => ['label' => 'GoPay / OVO / DANA', 'code' => 'EWL-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT)],
            ],
        ]);
    }

    public function simulate(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        Gate::authorize('view', $order);
        abort_unless($order->user_id === $request->user()->id, 403);

        $validated = $request->validate([
            'channel' => ['required', Rule::in(['qris', 'va_bca', 'va_mandiri', 'ewallet_gopay'])],
            'outcome' => ['required', Rule::in(['success', 'failed'])],
        ], [], [
            'channel' => 'kanal pembayaran',
            'outcome' => 'hasil simulasi',
        ]);

        if ($validated['outcome'] === 'failed') {
            return back()->with('error', 'Simulasi pembayaran gagal (Sandbox). Anda bisa mencoba kanal lain atau ulangi transaksi.');
        }

        $orders->processSandboxPayment($order, $validated['channel']);

        $order->load('orderBusinesses.business.user');

        foreach ($order->orderBusinesses as $part) {
            if ($part->status === Order::STATUS_CANCELLED) {
                continue;
            }

            $part->business?->user?->notify(new SystemNotification(
                'Pembayaran masuk '.$order->code,
                'Pembayaran via RANAYA Pay (Sandbox) lunas dan dana ditahan di escrow. Silakan proses pesanan.',
                route('umkm.orders.show', $order),
                'check-circle-2',
            ));
        }

        return redirect()
            ->route('orders.show', $order)
            ->with('success', 'Pembayaran RANAYA Pay (Sandbox) berhasil. Dana ditahan di escrow hingga pesanan diterima.');
    }
}
