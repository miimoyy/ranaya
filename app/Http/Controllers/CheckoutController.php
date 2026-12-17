<?php

namespace App\Http\Controllers;

use App\Notifications\SystemNotification;
use App\Services\CartService;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CheckoutController extends Controller
{
    public function __construct(
        private CartService $cart,
        private OrderService $orders,
    ) {}

    public function index(): View|RedirectResponse
    {
        if ($this->cart->items()->isEmpty()) {
            return redirect()->route('cart.index')->with('error', 'Keranjang masih kosong.');
        }

        return view('checkout.index', [
            'grouped' => $this->cart->groupedByBusiness(),
            'total' => $this->cart->total(),
            'shippingFees' => config('payment.shipping_fee'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'payment_method' => ['required', 'in:transfer,cod'],
            'delivery_method' => ['required', 'in:pickup,delivery'],
            'shipping_address' => ['required_if:delivery_method,delivery', 'nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'payment_method.required' => 'Pilih metode pembayaran.',
            'delivery_method.required' => 'Pilih metode pengiriman.',
            'shipping_address.required_if' => 'Alamat pengiriman wajib diisi jika memilih diantar UMKM.',
        ], [
            'payment_method' => 'metode pembayaran',
            'delivery_method' => 'metode pengiriman',
            'shipping_address' => 'alamat pengiriman',
            'notes' => 'catatan',
        ]);

        $order = $this->orders->createFromCart($request->user(), $validated);

        $order->load('orderBusinesses.business.user');

        foreach ($order->orderBusinesses as $part) {
            $part->business?->user?->notify(new SystemNotification(
                'Pesanan baru '.$order->code,
                'Pesanan baru dari '.$request->user()->name.' untuk bagian usaha Anda senilai '.rupiah($part->subtotal()).'. Segera periksa detail dan proses pesanan.',
                route('umkm.orders.show', $order),
                'receipt',
            ));
        }

        return redirect()
            ->route('orders.show', $order)
            ->with('success', "Pesanan {$order->code} berhasil dibuat.");
    }
}
