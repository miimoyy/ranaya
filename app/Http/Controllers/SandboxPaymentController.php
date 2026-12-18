<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Notifications\SystemNotification;
use App\Services\OrderService;
use App\Services\QrCodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SandboxPaymentController extends Controller
{
    public function show(Request $request, Order $order, OrderService $orders, QrCodeService $qrCodeService): View|RedirectResponse
    {
        abort_unless((bool) config('payment.sandbox_enabled', false), 404, 'Pembayaran sandbox tidak tersedia.');
        Gate::authorize('view', $order);
        abort_unless($order->user_id === $request->user()->id, 403);
        abort_unless($order->payment_method === 'sandbox', 404);

        $orders->expireOverdueOrders($order);
        $order->refresh();

        if ($order->isPaid()) {
            return redirect()->route('orders.show', $order)->with('success', 'Pesanan ini sudah dibayar.');
        }

        $order->load(['orderBusinesses.business', 'items.product', 'voucher']);

        $techcomfestIgUrl = 'https://www.instagram.com/techcomfest/';
        $techcomfestQrSrc = $qrCodeService->dataUri($techcomfestIgUrl, 'svg', 260);

        $qrisCards = $order->orderBusinesses
            ->where('status', '!=', Order::STATUS_CANCELLED)
            ->map(function ($part) use ($order, $techcomfestIgUrl, $techcomfestQrSrc): array {
                $uploadedPath = $part->payment_qris_image ?? $part->business?->payment_qris_image;
                $hasUploaded = filled($uploadedPath);

                return [
                    'business_id' => $part->business_id,
                    'business_name' => $part->business?->name ?? 'UMKM Mitra',
                    'subtotal' => (float) $order->payableSubtotalForPart($part),
                    'is_uploaded' => $hasUploaded,
                    'image_src' => $hasUploaded ? Storage::disk('public')->url($uploadedPath) : $techcomfestQrSrc,
                    'techcomfest_qr_src' => $techcomfestQrSrc,
                    'techcomfest_url' => $techcomfestIgUrl,
                ];
            })
            ->values();

        $firstProductId = $order->items->first()?->product_id;

        return view('orders.sandbox', [
            'order' => $order,
            'qrisCards' => $qrisCards,
            'techcomfestIgUrl' => $techcomfestIgUrl,
            'techcomfestQrSrc' => $techcomfestQrSrc,
            'firstProductId' => $firstProductId,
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
        abort_unless((bool) config('payment.sandbox_enabled', false), 404, 'Pembayaran sandbox tidak tersedia.');
        Gate::authorize('view', $order);
        abort_unless($order->user_id === $request->user()->id, 403);
        abort_unless($order->payment_method === 'sandbox', 404);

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
                'Pembayaran demo/sandbox '.$order->code.' (bukan dana asli)',
                'Pembayaran demo/sandbox — bukan dana asli. Simulasi senilai '.rupiah($order->payableSubtotalForPart($part)).' berhasil dicatat untuk pengujian.',
                route('umkm.orders.show', $order),
                'check-circle-2',
            ));
        }

        return redirect()
            ->route('orders.show', $order)
            ->with('success', 'Simulasi pembayaran demo/sandbox berhasil (bukan dana asli). Pesanan siap diproses untuk pengujian.');
    }
}
