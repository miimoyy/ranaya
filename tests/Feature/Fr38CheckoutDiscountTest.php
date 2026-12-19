<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\ProductBundleItem;
use App\Models\User;
use App\Models\UserAddress;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * FR-38 butir 1: pratinjau diskon checkout harus sama persis dengan
 * diskon final server untuk voucher toko, voucher event berpeserta, dan
 * voucher gratis ongkir toko pada bundel lintas-UMKM; plus jumlah total
 * per bagian harus persis sama dengan total pesanan (sisa pembulatan
 * dibebankan ke bagian terakhir).
 */
class Fr38CheckoutDiscountTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<int, array{business: BusinessProfile, price: int}>  $lines
     */
    private function makeBundle(array $lines, int $bundlePrice, string $slug): ProductBundle
    {
        $first = $lines[0]['business'];
        $partner = $lines[1]['business'] ?? null;

        $bundle = ProductBundle::create([
            'business_id' => $first->id,
            'partner_business_id' => $partner?->id,
            'name' => 'Paket '.$slug,
            'slug' => $slug,
            'bundle_price' => $bundlePrice,
            'is_active' => true,
        ]);

        foreach ($lines as $line) {
            $product = Product::factory()->create([
                'business_id' => $line['business']->id,
                'price' => $line['price'],
                'stock' => 10,
            ]);

            ProductBundleItem::create([
                'product_bundle_id' => $bundle->id,
                'product_id' => $product->id,
                'quantity' => 1,
                'approval_status' => ProductBundleItem::APPROVAL_APPROVED,
            ]);
        }

        return $bundle;
    }

    /**
     * Meniru persis rumus discountAmount() di JS checkout: basisnya adalah
     * subtotal & ongkir eligible dari server, min_order terhadap subtotal
     * eligible, persen menghormati max_discount, gratis ongkir dibatasi
     * ongkir eligible, hasil tidak melebihi basis eligible, dibulatkan
     * ke rupiah bulat (FR-40).
     */
    private function simulatePreviewDiscount(array $basis, Voucher $voucher, int $qty, float $eligibleShipping): float
    {
        $eligible = (float) ($basis['eligible_subtotal_by_qty'][$qty]
            ?? round(((float) $basis['eligible_subtotal_per_unit']) * $qty, 0));

        if ($eligible < (float) $voucher->min_order) {
            return 0.0;
        }

        if ($voucher->type === Voucher::TYPE_FREE_SHIPPING) {
            if ($eligibleShipping <= 0) {
                return 0.0;
            }

            $cap = (float) $voucher->value > 0 ? (float) $voucher->value : $eligibleShipping;

            return round(min($cap, $eligibleShipping), 0);
        }

        if ($voucher->type === Voucher::TYPE_PERCENT) {
            $discount = $eligible * ((float) $voucher->value / 100);

            if ($voucher->max_discount !== null) {
                $discount = min($discount, (float) $voucher->max_discount);
            }

            return round(min($discount, $eligible), 0);
        }

        return round(min((float) $voucher->value, $eligible), 0);
    }

    private function assertPartTotalsSumToOrderTotal(Order $order): void
    {
        $order->load(['orderBusinesses', 'items', 'voucher']);

        $payableSum = 0.0;
        $discountSum = 0.0;
        $sellerNetPlusFeeSum = 0.0;

        foreach ($order->orderBusinesses as $part) {
            $payableSum += $order->payableSubtotalForPart($part);
            $discountSum += $order->discountForPart($part);
            $sellerNetPlusFeeSum += (float) $part->seller_net_amount + (float) $part->platform_fee;
        }

        $this->assertSame(round((float) $order->total, 2), round($payableSum, 2), 'Jumlah total per bagian harus persis sama dengan total pesanan.');
        $this->assertSame(round((float) $order->discount_amount, 2), round($discountSum, 2), 'Jumlah diskon per bagian harus persis sama dengan total diskon.');
        $this->assertSame(round((float) $order->total, 2), round($sellerNetPlusFeeSum, 2), 'Jumlah hak bersih + fee per bagian harus persis sama dengan total pesanan.');
    }

    public function test_store_voucher_on_two_umkm_bundle_preview_equals_final(): void
    {
        $customer = User::factory()->create();
        $businessA = BusinessProfile::factory()->create(['name' => 'Toko A']);
        $businessB = BusinessProfile::factory()->create(['name' => 'Toko B']);

        // Bundel 80.000 dari dua produk 50.000: porsi eligible Toko A = 40.000 per paket.
        $bundle = $this->makeBundle([
            ['business' => $businessA, 'price' => 50000],
            ['business' => $businessB, 'price' => 50000],
        ], 80000, 'paket-fr38-toko');

        $voucher = Voucher::create([
            'business_id' => $businessA->id,
            'code' => 'FR38TOKO',
            'name' => 'Diskon 50% Toko A',
            'type' => Voucher::TYPE_PERCENT,
            'value' => 50,
            'min_order' => 30000,
            'max_discount' => 25000,
            'is_active' => true,
        ]);

        $this->actingAs($customer)->post(route('bundles.cart', $bundle));
        $this->actingAs($customer)->post(route('bundles.cart', $bundle));
        $this->actingAs($customer)->post(route('cart.voucher.apply'), ['voucher_code' => 'FR38TOKO']);

        $response = $this->actingAs($customer)
            ->get(route('checkout.index', ['item' => 'bundle:'.$bundle->id, 'checkout_qty' => 2]))
            ->assertOk();

        $basis = $response->viewData('voucherBasis');
        $this->assertNotNull($basis);
        $this->assertSame([$businessA->id], $basis['eligible_business_ids']);
        $this->assertSame(40000.0, (float) $basis['eligible_subtotal_by_qty'][1]);
        $this->assertSame(80000.0, (float) $basis['eligible_subtotal_by_qty'][2]);

        // Pratinjau JS pada qty 2: 50% x 80.000 dibatasi max_discount 25.000.
        $preview = $this->simulatePreviewDiscount($basis, $voucher, 2, 0.0);
        $this->assertSame(25000.0, $preview);
        $this->assertSame($preview, (float) $response->viewData('discount'));

        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'transfer',
            'delivery_method' => 'pickup',
            'checkout_qty' => 2,
        ])->assertRedirect();

        $order = Order::query()->firstOrFail();
        $this->assertSame($preview, (float) $order->discount_amount);
        $this->assertSame(135000.0, (float) $order->total);
        $this->assertPartTotalsSumToOrderTotal($order);
    }

    public function test_store_voucher_min_order_uses_eligible_subtotal_not_full_subtotal(): void
    {
        $customer = User::factory()->create();
        $businessA = BusinessProfile::factory()->create(['name' => 'Toko A']);
        $businessB = BusinessProfile::factory()->create(['name' => 'Toko B']);

        $bundle = $this->makeBundle([
            ['business' => $businessA, 'price' => 50000],
            ['business' => $businessB, 'price' => 50000],
        ], 80000, 'paket-fr38-minorder');

        // Subtotal penuh 80.000 melewati min_order 45.000, tetapi subtotal
        // eligible Toko A hanya 40.000 sehingga voucher tidak berlaku.
        $voucher = Voucher::create([
            'business_id' => $businessA->id,
            'code' => 'FR38MIN',
            'name' => 'Diskon 50% Toko A',
            'type' => Voucher::TYPE_PERCENT,
            'value' => 50,
            'min_order' => 45000,
            'is_active' => true,
        ]);

        $this->actingAs($customer)->post(route('bundles.cart', $bundle));
        $this->actingAs($customer)
            ->post(route('cart.voucher.apply'), ['voucher_code' => 'FR38MIN'])
            ->assertSessionHasErrors('voucher_code');

        $response = $this->actingAs($customer)
            ->get(route('checkout.index', ['item' => 'bundle:'.$bundle->id, 'checkout_qty' => 1]))
            ->assertOk();

        $this->assertNull($response->viewData('voucher'));
        $this->assertSame(0.0, (float) $response->viewData('discount'));
        $this->assertSame(40000.0, (float) $response->viewData('eligibleSubtotalByVoucher')[$voucher->id]);

        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'transfer',
            'delivery_method' => 'pickup',
            'checkout_qty' => 1,
        ])->assertRedirect();

        $order = Order::query()->firstOrFail();
        $this->assertSame(0.0, (float) $order->discount_amount);
        $this->assertSame(80000.0, (float) $order->total);
    }

    public function test_event_voucher_one_of_two_participants_preview_equals_final(): void
    {
        $customer = User::factory()->create();
        $businessA = BusinessProfile::factory()->create(['name' => 'Toko A']);
        $businessB = BusinessProfile::factory()->create(['name' => 'Toko B']);

        // Bundel 90.000 dari produk 60.000 + 40.000: porsi A = 54.000, porsi B = 36.000.
        $bundle = $this->makeBundle([
            ['business' => $businessA, 'price' => 60000],
            ['business' => $businessB, 'price' => 40000],
        ], 90000, 'paket-fr38-event');

        $voucher = Voucher::create([
            'business_id' => null,
            'is_event' => true,
            'code' => 'FR38EVENT',
            'name' => 'Event Diskon 20%',
            'type' => Voucher::TYPE_PERCENT,
            'value' => 20,
            'min_order' => 0,
            'is_active' => true,
        ]);
        $voucher->participatingBusinesses()->attach($businessA->id);

        $this->actingAs($customer)->post(route('bundles.cart', $bundle));
        $this->actingAs($customer)->post(route('cart.voucher.apply'), ['voucher_code' => 'FR38EVENT']);

        $response = $this->actingAs($customer)
            ->get(route('checkout.index', ['item' => 'bundle:'.$bundle->id, 'checkout_qty' => 1]))
            ->assertOk();

        $basis = $response->viewData('voucherBasis');
        $this->assertSame([$businessA->id], $basis['eligible_business_ids']);
        $this->assertSame(54000.0, (float) $basis['eligible_subtotal_by_qty'][1]);

        $preview = $this->simulatePreviewDiscount($basis, $voucher, 1, 0.0);
        $this->assertSame(10800.0, $preview);
        $this->assertSame($preview, (float) $response->viewData('discount'));

        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'transfer',
            'delivery_method' => 'pickup',
            'checkout_qty' => 1,
        ])->assertRedirect();

        $order = Order::query()->firstOrFail();
        $this->assertSame($preview, (float) $order->discount_amount);
        $this->assertSame(79200.0, (float) $order->total);

        $order->load(['orderBusinesses', 'items', 'voucher']);
        $partA = $order->orderBusinesses->firstWhere('business_id', $businessA->id);
        $partB = $order->orderBusinesses->firstWhere('business_id', $businessB->id);
        $this->assertSame(10800.0, $order->discountForPart($partA));
        $this->assertSame(0.0, $order->discountForPart($partB));
        $this->assertPartTotalsSumToOrderTotal($order);
    }

    public function test_store_free_shipping_voucher_preview_equals_final(): void
    {
        $customer = User::factory()->create();
        $businessA = BusinessProfile::factory()->create(['name' => 'Toko A']);
        $businessB = BusinessProfile::factory()->create(['name' => 'Toko B']);

        $bundle = $this->makeBundle([
            ['business' => $businessA, 'price' => 50000],
            ['business' => $businessB, 'price' => 50000],
        ], 80000, 'paket-fr38-ongkir');

        $address = UserAddress::create([
            'user_id' => $customer->id,
            'label' => 'Rumah',
            'recipient_name' => $customer->name,
            'phone' => '081234567890',
            'address' => 'Jl. Fr38 No. 1',
            'city' => 'Bogor',
            'is_default' => true,
        ]);

        // Gratis ongkir Toko A s.d. 10.000; ongkir flat transfer 15.000/UMKM.
        $voucher = Voucher::create([
            'business_id' => $businessA->id,
            'code' => 'FR38ONGKIR',
            'name' => 'Gratis Ongkir Toko A',
            'type' => Voucher::TYPE_FREE_SHIPPING,
            'value' => 10000,
            'min_order' => 0,
            'is_active' => true,
        ]);

        $this->actingAs($customer)->post(route('bundles.cart', $bundle));
        $this->actingAs($customer)->post(route('cart.voucher.apply'), ['voucher_code' => 'FR38ONGKIR']);

        $response = $this->actingAs($customer)
            ->get(route('checkout.index', ['item' => 'bundle:'.$bundle->id, 'checkout_qty' => 1]))
            ->assertOk();

        $basis = $response->viewData('voucherBasis');
        $shippingMap = $response->viewData('addressShippingMap');
        $this->assertSame(30000.0, (float) $shippingMap[$address->id]['transfer']);
        $this->assertSame(15000.0, (float) $shippingMap[$address->id]['eligible']['transfer']);
        $this->assertSame(15000.0, (float) $response->viewData('eligibleShippingFallback')['transfer']);

        // Pratinjau ambil sendiri: ongkir eligible 0 -> diskon 0.
        $this->assertSame(0.0, $this->simulatePreviewDiscount($basis, $voucher, 1, 0.0));
        $this->assertSame(0.0, (float) $response->viewData('discount'));

        // Pratinjau diantar (transfer): min(cap 10.000, ongkir eligible 15.000).
        $preview = $this->simulatePreviewDiscount($basis, $voucher, 1, (float) $shippingMap[$address->id]['eligible']['transfer']);
        $this->assertSame(10000.0, $preview);

        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'transfer',
            'delivery_method' => 'delivery',
            'address_id' => $address->id,
            'checkout_qty' => 1,
        ])->assertRedirect();

        $order = Order::query()->firstOrFail();
        $this->assertSame($preview, (float) $order->discount_amount);
        $this->assertSame(100000.0, (float) $order->total);
        $this->assertPartTotalsSumToOrderTotal($order);
    }

    public function test_part_totals_sum_exactly_to_order_total_with_rounding_remainder(): void
    {
        $customer = User::factory()->create();
        $businessA = BusinessProfile::factory()->create(['name' => 'Toko A']);
        $businessB = BusinessProfile::factory()->create(['name' => 'Toko B']);

        // Diskon platform 99 atas dua bagian seimbang 5.000/5.000:
        // pembulatan mandiri per bagian menghasilkan 50 + 50 = 100
        // (selisih Rp1); sisa pembulatan harus ke bagian terakhir (FR-40:
        // seluruh uang rupiah bulat).
        $bundle = $this->makeBundle([
            ['business' => $businessA, 'price' => 5000],
            ['business' => $businessB, 'price' => 5000],
        ], 10000, 'paket-fr38-bulat');

        Voucher::create([
            'business_id' => null,
            'code' => 'FR38BULAT',
            'name' => 'Potongan Platform',
            'type' => Voucher::TYPE_FIXED,
            'value' => 99,
            'min_order' => 0,
            'is_active' => true,
        ]);

        $this->actingAs($customer)->post(route('bundles.cart', $bundle));
        $this->actingAs($customer)->post(route('cart.voucher.apply'), ['voucher_code' => 'FR38BULAT']);
        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'transfer',
            'delivery_method' => 'pickup',
            'checkout_qty' => 1,
        ])->assertRedirect();

        $order = Order::query()->firstOrFail();
        $this->assertSame(99.0, (float) $order->discount_amount);
        $this->assertSame(9901.0, (float) $order->total);

        $order->load(['orderBusinesses', 'items', 'voucher']);
        $partA = $order->orderBusinesses->firstWhere('business_id', $businessA->id);
        $partB = $order->orderBusinesses->firstWhere('business_id', $businessB->id);
        $this->assertSame(50.0, $order->discountForPart($partA));
        $this->assertSame(49.0, $order->discountForPart($partB));
        $this->assertPartTotalsSumToOrderTotal($order);
    }

    public function test_three_umkm_bundle_discount_allocation_sums_exactly(): void
    {
        $customer = User::factory()->create();
        $businessA = BusinessProfile::factory()->create(['name' => 'Toko A']);
        $businessB = BusinessProfile::factory()->create(['name' => 'Toko B']);
        $businessC = BusinessProfile::factory()->create(['name' => 'Toko C']);

        // Diskon 100 atas tiga bagian seimbang: 33,33 + 33,33 + 33,34.
        $bundle = $this->makeBundle([
            ['business' => $businessA, 'price' => 10000],
            ['business' => $businessB, 'price' => 10000],
            ['business' => $businessC, 'price' => 10000],
        ], 30000, 'paket-fr38-tiga');

        Voucher::create([
            'business_id' => null,
            'code' => 'FR38TIGA',
            'name' => 'Potongan Platform 100',
            'type' => Voucher::TYPE_FIXED,
            'value' => 100,
            'min_order' => 0,
            'is_active' => true,
        ]);

        $this->actingAs($customer)->post(route('bundles.cart', $bundle));
        $this->actingAs($customer)->post(route('cart.voucher.apply'), ['voucher_code' => 'FR38TIGA']);
        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'transfer',
            'delivery_method' => 'pickup',
            'checkout_qty' => 1,
        ])->assertRedirect();

        $order = Order::query()->firstOrFail();
        $this->assertSame(100.0, (float) $order->discount_amount);
        $this->assertSame(29900.0, (float) $order->total);

        $order->load(['orderBusinesses', 'items', 'voucher']);
        $discounts = $order->orderBusinesses
            ->sortBy('id')
            ->map(fn ($part): float => $order->discountForPart($part))
            ->values()
            ->all();
        $this->assertSame([33.0, 33.0, 34.0], $discounts);
        $this->assertPartTotalsSumToOrderTotal($order);
    }

    public function test_checkout_view_ships_eligible_basis_and_preserves_delivery_selection(): void
    {
        $customer = User::factory()->create();
        $businessA = BusinessProfile::factory()->create(['name' => 'Toko A']);
        $businessB = BusinessProfile::factory()->create(['name' => 'Toko B']);

        $bundle = $this->makeBundle([
            ['business' => $businessA, 'price' => 50000],
            ['business' => $businessB, 'price' => 50000],
        ], 80000, 'paket-fr38-view');

        Voucher::create([
            'business_id' => $businessA->id,
            'code' => 'FR38VIEW',
            'name' => 'Diskon 50% Toko A',
            'type' => Voucher::TYPE_PERCENT,
            'value' => 50,
            'min_order' => 0,
            'is_active' => true,
        ]);

        $this->actingAs($customer)->post(route('bundles.cart', $bundle));
        $this->actingAs($customer)->post(route('cart.voucher.apply'), ['voucher_code' => 'FR38VIEW']);

        $this->actingAs($customer)
            ->get(route('checkout.index', ['item' => 'bundle:'.$bundle->id, 'checkout_qty' => 1]))
            ->assertOk()
            ->assertSee('eligibleSubtotalByQty', false)
            ->assertSee('eligibleSubtotal()', false)
            ->assertSee('eligibleShipping()', false)
            ->assertSee('ranaya:checkout:', false)
            ->assertSee('restoreSelections', false)
            ->assertSee('persistSelections', false);
    }
}
