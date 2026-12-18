<?php

namespace App\Http\Controllers;

use App\Models\UserAddress;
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

    public function index(Request $request): View|RedirectResponse
    {
        $selectedItems = $this->cart->items(true);

        if ($selectedItems->isEmpty()) {
            return redirect()->route('cart.index')->with('error', 'Pilih minimal satu produk di keranjang untuk checkout.');
        }

        $grouped = $this->cart->groupedByBusiness(true);
        $addresses = $request->user()->addresses()->get();
        $defaultAddress = $addresses->firstWhere('is_default', true) ?? $addresses->first();

        $businesses = $grouped->map(fn ($group) => $group->first()['product']->business);

        $addressShippingMap = [];

        foreach ($addresses as $address) {
            $perMethod = ['transfer' => 0.0, 'sandbox' => 0.0, 'cod' => 0.0, 'distance_km' => null];

            foreach (['transfer', 'sandbox', 'cod'] as $method) {
                $sum = 0.0;

                foreach ($businesses as $business) {
                    $sum += $this->orders->shippingFeeFor($method, 'delivery', $business, $address);
                }

                $perMethod[$method] = $sum;
            }

            if ($address->latitude !== null && $address->longitude !== null) {
                $distances = $businesses
                    ->filter(fn ($b) => $b->latitude !== null && $b->longitude !== null)
                    ->map(fn ($b) => round(haversine_km((float) $b->latitude, (float) $b->longitude, (float) $address->latitude, (float) $address->longitude), 1));
                if ($distances->isNotEmpty()) {
                    $perMethod['distance_km'] = round($distances->sum(), 1);
                }
            }

            $addressShippingMap[$address->id] = $perMethod;
        }

        return view('checkout.index', [
            'grouped' => $grouped,
            'total' => $this->cart->total(true),
            'voucher' => $this->cart->currentVoucher(true),
            'discount' => $this->cart->voucherDiscount(true),
            'shippingFees' => config('payment.shipping_fee'),
            'addresses' => $addresses,
            'defaultAddress' => $defaultAddress,
            'addressShippingMap' => $addressShippingMap,
            'fallbackAddressText' => $defaultAddress?->formattedFullAddress() ?: ($request->user()->default_address ?? ''),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'payment_method' => ['required', 'in:transfer,cod,sandbox'],
            'delivery_method' => ['required', 'in:pickup,delivery'],
            'address_id' => ['nullable', 'integer'],
            'shipping_address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'payment_method.required' => 'Pilih metode pembayaran.',
            'delivery_method.required' => 'Pilih metode pengiriman.',
        ], [
            'payment_method' => 'metode pembayaran',
            'delivery_method' => 'metode pengiriman',
            'shipping_address' => 'alamat pengiriman',
            'notes' => 'catatan',
        ]);

        $addressModel = null;

        if (! empty($validated['address_id'])) {
            $addressModel = UserAddress::query()
                ->where('user_id', $request->user()->id)
                ->findOrFail($validated['address_id']);
        }

        $resolvedAddress = trim((string) ($validated['shipping_address'] ?? ''));

        if ($resolvedAddress === '' && $addressModel) {
            $resolvedAddress = $addressModel->formattedFullAddress();
        }

        if ($validated['delivery_method'] === 'delivery' && $resolvedAddress === '') {
            return back()
                ->withInput()
                ->withErrors(['shipping_address' => 'Alamat pengiriman wajib diisi jika memilih diantar UMKM.']);
        }

        $validated['shipping_address'] = $resolvedAddress ?: null;
        $validated['address_model'] = $addressModel;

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
