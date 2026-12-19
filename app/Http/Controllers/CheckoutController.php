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

        $activeVoucher = $this->cart->currentVoucher(true, $request->user()->id);
        $businessIds = $businesses->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $eligibleBusinessIds = $activeVoucher !== null
            ? $this->cart->eligibleBusinessIds($activeVoucher, $businessIds)
            : [];

        $addressShippingMap = [];

        foreach ($addresses as $address) {
            // Kunci 'transfer' dipertahankan di peta ongkir untuk kompatibilitas
            // konsumen lama; UI checkout hanya menawarkan sandbox + COD.
            $perMethod = ['transfer' => 0.0, 'sandbox' => 0.0, 'cod' => 0.0, 'distance_km' => null, 'distances' => [], 'eligible' => ['transfer' => 0.0, 'sandbox' => 0.0, 'cod' => 0.0]];

            foreach (['transfer', 'sandbox', 'cod'] as $method) {
                $sum = 0.0;
                $eligibleSum = 0.0;

                foreach ($businesses as $business) {
                    $fee = $this->orders->shippingFeeFor($method, 'delivery', $business, $address);
                    $sum += $fee;

                    if (in_array((int) $business->id, $eligibleBusinessIds, true)) {
                        $eligibleSum += $fee;
                    }
                }

                $perMethod[$method] = $sum;
                $perMethod['eligible'][$method] = $eligibleSum;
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

        // Subtotal eligible per voucher tersedia: syarat minimal belanja
        // dinilai dari subtotal eligible, bukan subtotal penuh.
        $eligibleSubtotalByVoucher = [];
        foreach ($eligibleVouchers as $availVoucher) {
            $eligibleSubtotalByVoucher[$availVoucher->id] = $this->cart->voucherEligibleSubtotal($availVoucher, true);
        }

        $cartQty = (int) ($focusedItem['cart_quantity'] ?? $focusedItem['quantity']);
        $maxCheckoutQty = max(1, min($cartQty, (int) $focusedItem['available_stock']));

        // Basis eligible untuk pratinjau JS: subtotal eligible per qty dan
        // ongkir eligible per metode (alamat manual tanpa pin memakai tarif
        // flat per bisnis eligible, sama seperti perhitungan final).
        $voucherBasis = $activeVoucher !== null
            ? $this->cart->checkoutVoucherBasis($activeVoucher, $focusedItem, $maxCheckoutQty)
            : null;

        $eligibleShippingFallback = ['transfer' => 0.0, 'sandbox' => 0.0, 'cod' => 0.0];
        foreach (['transfer', 'sandbox', 'cod'] as $method) {
            foreach ($businesses as $business) {
                if (in_array((int) $business->id, $eligibleBusinessIds, true)) {
                    $eligibleShippingFallback[$method] += $this->orders->shippingFeeFor($method, 'delivery', $business, null);
                }
            }
        }

        // Diskon awal server mengikuti pilihan pengiriman/pembayaran/alamat
        // yang sedang tampil (old input bila ada) agar angka pertama yang
        // dirender sama dengan pratinjau JS. FR-39: metode awal adalah
        // simulasi gateway; old input 'transfer' dinormalisasi ke sana.
        $initialPayment = $this->normalizeCheckoutPaymentMethod((string) old('payment_method', ''));
        $initialDelivery = (string) old('delivery_method', 'pickup');
        $initialAddressId = (string) old('address_id', $defaultAddress?->id ?? '');
        $initialAddress = $initialAddressId !== ''
            ? $addresses->firstWhere('id', (int) $initialAddressId)
            : null;

        $initialShippingByBusiness = [];
        foreach ($businesses as $business) {
            $initialShippingByBusiness[$business->id] = $this->orders->shippingFeeFor($initialPayment, $initialDelivery, $business, $initialAddress);
        }

        return view('checkout.index', [
            'focusedItem' => $focusedItem,
            'savedOtherCount' => max(0, $allItems->count() - 1),
            'grouped' => $grouped,
            'total' => $this->cart->total(true),
            'voucher' => $activeVoucher,
            'discount' => $this->cart->voucherDiscount(true, $initialShippingByBusiness, $request->user()->id),
            'eligibleVouchers' => $eligibleVouchers,
            'eligibleSubtotalByVoucher' => $eligibleSubtotalByVoucher,
            'voucherBasis' => $voucherBasis,
            'eligibleShippingFallback' => $eligibleShippingFallback,
            'maxCheckoutQty' => $maxCheckoutQty,
            'cartQty' => $cartQty,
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
        // FR-39: transfer manual tidak lagi diterima checkout. Kiriman lama
        // bernilai 'transfer' dinormalisasi menjadi simulasi gateway;
        // nilai lain di luar daftar ditolak validasi di bawah.
        if ($request->input('payment_method') === 'transfer' && $this->sandboxEnabled()) {
            $request->merge(['payment_method' => 'sandbox']);
        }

        $validated = $request->validate([
            'payment_method' => ['required', Rule::in($this->allowedPaymentMethods())],
            'delivery_method' => ['required', 'in:pickup,delivery'],
            'checkout_qty' => ['nullable', 'integer', 'min:1'],
            'address_id' => ['nullable', 'integer'],
            'shipping_address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'payment_method.required' => 'Pilih metode pembayaran terlebih dahulu.',
            'payment_method.in' => 'Metode pembayaran tidak tersedia. Gunakan RANAYA Pay (Simulasi Gateway — Demo) atau COD.',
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

        $order->load(['orderBusinesses.business.user', 'items', 'voucher']);

        foreach ($order->orderBusinesses as $part) {
            $part->business?->user?->notify(new SystemNotification(
                'Pesanan baru '.$order->code,
                $order->payment_method === 'sandbox'
                    ? 'Pesanan baru dari '.$request->user()->name.' untuk bagian usaha Anda senilai '.rupiah($order->payableSubtotalForPart($part)).'. Pesanan menunggu pembayaran simulasi gateway dari pembeli sebelum dapat diproses.'
                    : 'Pesanan baru dari '.$request->user()->name.' untuk bagian usaha Anda senilai '.rupiah($order->payableSubtotalForPart($part)).'. Segera periksa detail dan proses pesanan.',
                route('umkm.orders.show', $order),
                'receipt',
            ));
        }

        if ($order->payment_method === 'sandbox') {
            return redirect()
                ->route('orders.gateway-simulation', $order)
                ->with('success', "Pesanan {$order->code} berhasil dibuat. Selesaikan pembayaran simulasi gateway sebelum batas waktu.");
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
     * FR-39: prabayar hanya simulasi gateway ('sandbox'); COD tetap ada.
     * Bila simulasi dimatikan lewat konfigurasi, hanya COD yang tersisa.
     *
     * @return array<int, string>
     */
    private function allowedPaymentMethods(): array
    {
        return $this->sandboxEnabled()
            ? ['sandbox', 'cod']
            : ['cod'];
    }

    private function normalizeCheckoutPaymentMethod(string $paymentMethod): string
    {
        if (in_array($paymentMethod, $this->allowedPaymentMethods(), true)) {
            return $paymentMethod;
        }

        return $this->sandboxEnabled() ? 'sandbox' : 'cod';
    }
}
