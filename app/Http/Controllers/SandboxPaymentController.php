<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderBusiness;
use App\Notifications\SystemNotification;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * FR-39: halaman pembayaran RANAYA Pay (Simulasi Gateway — Demo).
 *
 * Melayani pesanan simulasi gateway ('sandbox') dan pesanan lama transfer
 * manual yang belum lunas. Route kanonisnya adalah
 * orders.gateway-simulation (GET) dan orders.gateway-simulation.pay (POST);
 * route lama orders.sandbox / orders.sandbox.simulate tetap diarahkan ke
 * sini untuk kompatibilitas.
 */
class SandboxPaymentController extends Controller
{
    public function show(Request $request, Order $order, OrderService $orders): View|RedirectResponse
    {
        abort_unless((bool) config('payment.sandbox_enabled', false), 404, 'Simulasi gateway tidak tersedia.');
        Gate::authorize('view', $order);
        abort_unless($order->user_id === $request->user()->id, 403);
        abort_unless(in_array($order->payment_method, ['sandbox', 'transfer'], true), 404);

        $orders->expireOverdueOrders($order);
        $order->refresh();

        if ($order->isFullyPaid()) {
            return redirect()->route('orders.show', $order)->with('success', 'Pesanan ini sudah lunas.');
        }

        if ($order->status === Order::STATUS_COMPLETED) {
            return redirect()->route('orders.show', $order)->with('success', 'Pesanan ini sudah selesai.');
        }

        $order->load(['orderBusinesses.business', 'items.product', 'voucher']);

        $paymentParts = $order->orderBusinesses
            ->where('status', '!=', Order::STATUS_CANCELLED)
            ->map(fn (OrderBusiness $part): array => [
                'business_id' => (int) $part->business_id,
                'business_name' => $part->business?->name ?? 'UMKM Mitra',
                'amount' => (float) $order->payableSubtotalForPart($part),
                'is_paid' => $part->payment_status === OrderBusiness::PAYMENT_PAID,
                'payment_status' => $part->payment_status,
            ])
            ->values();

        $totalDue = (float) $paymentParts
            ->reject(fn (array $part): bool => $part['is_paid'])
            ->sum('amount');
        $totalPayable = (float) $paymentParts->sum('amount');

        return view('orders.sandbox', [
            'order' => $order,
            'paymentParts' => $paymentParts,
            'totalDue' => round($totalDue, 2),
            'totalPayable' => round($totalPayable, 2),
            'isLegacyTransfer' => $order->payment_method === 'transfer',
            'channels' => [
                'qris' => ['label' => 'QRIS (Simulasi)', 'code' => 'SIM-QRIS-'.strtoupper(substr(md5($order->code), 0, 8))],
                'va_bca' => ['label' => 'Virtual Account BCA (Simulasi)', 'code' => 'SIM-VA-BCA-'.str_pad((string) $order->id, 8, '0', STR_PAD_LEFT)],
                'va_mandiri' => ['label' => 'Virtual Account Mandiri (Simulasi)', 'code' => 'SIM-VA-MANDIRI-'.str_pad((string) $order->id, 8, '0', STR_PAD_LEFT)],
                'ewallet_gopay' => ['label' => 'E-Wallet (Simulasi)', 'code' => 'SIM-EWL-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT)],
            ],
        ]);
    }

    public function simulate(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        abort_unless((bool) config('payment.sandbox_enabled', false), 404, 'Simulasi gateway tidak tersedia.');
        Gate::authorize('view', $order);
        abort_unless($order->user_id === $request->user()->id, 403);
        abort_unless(in_array($order->payment_method, ['sandbox', 'transfer'], true), 404);

        $validated = $request->validate([
            'channel' => ['required', Rule::in(['qris', 'va_bca', 'va_mandiri', 'ewallet_gopay'])],
            'outcome' => ['required', Rule::in(['success', 'failed', 'cancelled'])],
        ], [], [
            'channel' => 'kanal pembayaran',
            'outcome' => 'hasil simulasi',
        ]);

        $orders->expireOverdueOrders($order);
        $order->refresh();

        if ($order->status === Order::STATUS_CANCELLED) {
            return redirect()->route('orders.show', $order)
                ->with('error', 'Batas waktu pembayaran sudah lewat dan pesanan dibatalkan. Pembayaran simulasi tidak lagi tersedia.');
        }

        // Pesanan lunas sebagian yang bagian belum-bayarnya baru saja
        // kedaluwarsa: bagian aktif tersisa sudah lunas semua, jadi tidak
        // ada lagi yang perlu dibayar (konsisten dengan show()).
        if ($order->isFullyPaid()) {
            return redirect()->route('orders.show', $order)
                ->with('success', 'Pesanan ini sudah lunas.');
        }

        if ($validated['outcome'] === 'cancelled') {
            return back()->with('error', 'Pembayaran simulasi dibatalkan. Pesanan tetap belum dibayar — Anda bisa membuka simulasi ini lagi dan membayar sebelum batas waktu.');
        }

        if ($validated['outcome'] === 'failed') {
            return back()->with('error', 'Simulasi pembayaran gagal. Pesanan tetap belum dibayar — Anda bisa mencoba kanal lain atau ulangi pembayaran sebelum batas waktu.');
        }

        $result = $orders->processGatewaySimulationPayment($order, $validated['channel']);
        $paidOrder = $result['order'];
        $newlyPaidPartIds = $result['newly_paid_part_ids'];

        if ($newlyPaidPartIds === []) {
            return redirect()->route('orders.show', $paidOrder)
                ->with('success', 'Pesanan ini sudah lunas.');
        }

        $paidOrder->load('orderBusinesses.business.user');

        foreach ($paidOrder->orderBusinesses as $part) {
            if (! in_array((int) $part->id, $newlyPaidPartIds, true)) {
                continue;
            }

            $part->business?->user?->notify(new SystemNotification(
                'Pembayaran simulasi gateway diterima — '.$paidOrder->code,
                'Pembayaran simulasi gateway (bukan dana asli) senilai '.rupiah($paidOrder->payableSubtotalForPart($part)).' untuk bagian usaha Anda sudah diterima. Silakan proses pesanan.',
                route('umkm.orders.show', $paidOrder),
                'check-circle-2',
            ));
        }

        return redirect()
            ->route('orders.show', $paidOrder)
            ->with('success', 'Pembayaran simulasi gateway berhasil (bukan dana asli). Pesanan lunas dan nota PDF sudah tersedia.');
    }
}
