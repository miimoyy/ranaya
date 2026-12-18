<?php

namespace App\Http\Controllers;

use App\Models\PlatformSetting;
use App\Models\UserAddress;
use App\Models\Voucher;
use App\Notifications\SystemNotification;
use App\Services\CartService;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CheckoutController extends Controller
{
    public function __construct(
        private CartService $cart,
        private OrderService $orders,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        $allItems = $this->cart->items();

        if ($allItems->isEmpty()) {
            return redirect()->route('cart.index')->with('error', 'Keranjang masih kosong. Simpan produk atau klik Beli Sekarang dari halaman produk.');
        }

        if ($request->filled('item')) {
            $requestedKey = $request->string('item')->toString();
            if ($allItems->contains('key', $requestedKey)) {
                $this->cart->setSelectedKeys([$requestedKey]);
                $this->cart->setCheckoutQty($request->filled('checkout_qty') ? max(1, $request->integer('checkout_qty')) : 1);
            }
        } elseif ($request->filled('checkout_qty')) {
            $this->cart->setCheckoutQty(max(1, $request->integer('checkout_qty')));
        }

        $selectedItems = $this->cart->items(true);

        if ($selectedItems->isEmpty()) {
            $this->cart->setSelectedKeys([$allItems->first()['key']]);
            $selectedItems = $this->cart->items(true);
        }

        // Enforce single-product focus in customer checkout UI while keeping other saved items in cart.
        if ($selectedItems->count() > 1) {
            $this->cart->setSelectedKeys([$selectedItems->first()['key']]);
            $selectedItems = $this->cart->items(true);
        }

        $focusedItem = $selectedItems->first();
        $grouped = $this->cart->groupedByBusiness(true);
        $addresses = $request->user()->addresses()->get();
        $defaultAddress = $addresses->firstWhere('is_default', true) ?? $addresses->first();

        $businesses = $selectedItems->flatMap(function (array $item): array {
            if ($item['bundle'] ?? null) {
                return $item['bundle']->items
                    ->map(fn ($bundleItem) => $bundleItem->product?->business)
                    ->filter()
                    ->all();
            }

            return [$item['product']->business];
        })->filter()->unique('id')->values();

        $addressShippingMap = [];

        foreach ($addresses as $address) {
            $perMethod = ['transfer' => 0.0, 'sandbox' => 0.0, 'cod' => 0.0, 'distance_km' => null, 'distances' => []];

            foreach (['transfer', 'sandbox', 'cod'] as $method) {
                $sum = 0.0;

                foreach ($businesses as $business) {
                    $sum += $this->orders->shippingFeeFor($method, 'delivery', $business, $address);
                }

                $perMethod[$method] = $sum;
            }

            if ($address->latitude !== null && $address->longitude !== null) {
                $perBusinessDistances = $businesses
                    ->filter(fn ($b) => $b->latitude !== null && $b->longitude !== null)
                    ->map(fn ($b): array => [
                        'name' => $b->name,
                        'km' => round(haversine_km((float) $b->latitude, (float) $b->longitude, (float) $address->latitude, (float) $address->longitude), 1),
                    ])
                    ->values();
                if ($perBusinessDistances->isNotEmpty()) {
                    $perMethod['distances'] = $perBusinessDistances->all();
                    $perMethod['distance_km'] = $perBusinessDistances->count() === 1
                        ? $perBusinessDistances->first()['km']
                        : $perBusinessDistances->max('km');
                }
            }

            $addressShippingMap[$address->id] = $perMethod;
        }

        $businessIds = $businesses->pluck('id')->all();
        $businessId = $focusedItem['product']->business_id;

        $eligibleVouchers = Voucher::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('business_id')->orWhereIn('business_id', $businessIds))
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->where(fn ($q) => $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit'))
            ->latest()
            ->take(12)
            ->get()
            ->filter(fn (Voucher $v): bool => ! $v->hasReachedUserLimit($request->user()->id)
                && collect($businessIds)->contains(fn (int $bId): bool => $v->isEligibleForBusiness($bId)))
            ->take(8)
            ->values();

        $defaultShippingByBusiness = [];
        foreach ($businesses as $business) {
            $defaultShippingByBusiness[$business->id] = $this->orders->shippingFeeFor('transfer', 'delivery', $business, $defaultAddress);
        }

        $activeVoucher = $this->cart->currentVoucher(true, $request->user()->id);

        return view('checkout.index', [
            'focusedItem' => $focusedItem,
            'savedOtherCount' => max(0, $allItems->count() - 1),
            'grouped' => $grouped,
            'total' => $this->cart->total(true),
            'voucher' => $activeVoucher,
            'discount' => $this->cart->voucherDiscount(true, $defaultShippingByBusiness, $request->user()->id),
            'eligibleVouchers' => $eligibleVouchers,
            'shippingFees' => config('payment.shipping_fee'),
            'shippingBaseFee' => PlatformSetting::shippingBaseFee(),
            'shippingPerKmFee' => PlatformSetting::shippingPerKmFee(),
            'addresses' => $addresses,
            'defaultAddress' => $defaultAddress,
            'addressShippingMap' => $addressShippingMap,
            'fallbackAddressText' => $defaultAddress?->formattedFullAddress() ?: ($request->user()->default_address ?? ''),
            'sandboxEnabled' => $this->sandboxEnabled(),
            'shippingBusinessCount' => $businesses->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'payment_method' => ['required', Rule::in($this->allowedPaymentMethods())],
            'delivery_method' => ['required', 'in:pickup,delivery'],
            'checkout_qty' => ['nullable', 'integer', 'min:1'],
            'address_id' => ['nullable', 'integer'],
            'shipping_address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'payment_method.required' => 'Pilih metode pembayaran.',
            'delivery_method.required' => 'Pilih metode pengiriman.',
        ], [
            'payment_method' => 'metode pembayaran',
            'delivery_method' => 'metode pengiriman',
            'checkout_qty' => 'jumlah checkout',
            'shipping_address' => 'alamat pengiriman',
            'notes' => 'catatan',
        ]);

        if (! empty($validated['checkout_qty'])) {
            $this->cart->setCheckoutQty((int) $validated['checkout_qty']);
        }

        $addressModel = null;

        if (! empty($validated['address_id'])) {
            $addressModel = UserAddress::query()
                ->where('user_id', $request->user()->id)
                ->findOrFail($validated['address_id']);
        }

        $resolvedAddress = $addressModel
            ? $addressModel->formattedFullAddress()
            : trim((string) ($validated['shipping_address'] ?? ''));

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

    private function sandboxEnabled(): bool
    {
        return (bool) config('payment.sandbox_enabled', false);
    }

    /**
     * @return array<int, string>
     */
    private function allowedPaymentMethods(): array
    {
        return $this->sandboxEnabled()
            ? ['transfer', 'cod', 'sandbox']
            : ['transfer', 'cod'];
    }
}
