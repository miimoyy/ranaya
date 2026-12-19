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
 * FR-40: regresi bug UAT4 pesanan bundel kolaborasi RNY-261219-Y7XM —
 * jumlah total per bagian (Rp160.967) tidak sama dengan total pesanan
 * (Rp160.968) karena alokasi harga bundel pecahan sen dibulatkan tidak
 * konsisten antara komponen yang ditampilkan dan total bagian.
 *
 * Perbaikan: seluruh uang rupiah bulat (pembulatan 0 desimal, sisa ke
 * baris/bagian terakhir) di alokasi bundel, alokasi diskon, voucher,
 * pratinjau JS, dan total — sehingga komponen tampil selalu
 * rekonsiliasi: total bagian = subtotal bagian + ongkir − diskon, dan
 * Σ total bagian = total pesanan persis.
 *
 * Skenario reproduksi meniru angka Y7XM: bundel Rp140.000 dari produk
 * normal Rp100.000 (Toko A) + Rp55.000 (Toko B), voucher persen 10%
 * Toko A, ongkir diantar Rp15.000 per UMKM.
 */
class Fr40BundleRoundingTest extends TestCase
{
    use RefreshDatabase;

    private function makeY7xmScenario(): array
    {
        $customer = User::factory()->create();
        $businessA = BusinessProfile::factory()->create(['name' => 'Rina Hampers']);
        $businessB = BusinessProfile::factory()->create(['name' => 'Kopi Cipaku']);

        $bundle = ProductBundle::create([
            'business_id' => $businessA->id,
            'partner_business_id' => $businessB->id,
            'name' => 'Paket Kolaborasi FR40',
            'slug' => 'paket-fr40-y7xm',
            'bundle_price' => 140000,
            'is_active' => true,
        ]);

        foreach ([[$businessA, 100000], [$businessB, 55000]] as [$business, $price]) {
            $product = Product::factory()->create([
                'business_id' => $business->id,
                'price' => $price,
                'stock' => 10,
            ]);

            ProductBundleItem::create([
                'product_bundle_id' => $bundle->id,
                'product_id' => $product->id,
                'quantity' => 1,
                'approval_status' => ProductBundleItem::APPROVAL_APPROVED,
            ]);
        }

        $voucher = Voucher::create([
            'business_id' => $businessA->id,
            'code' => 'FR40PERSEN',
            'name' => 'Diskon 10% Rina',
            'type' => Voucher::TYPE_PERCENT,
            'value' => 10,
            'min_order' => 0,
            'is_active' => true,
        ]);

        $address = UserAddress::create([
            'user_id' => $customer->id,
            'label' => 'Rumah',
            'recipient_name' => $customer->name,
            'phone' => '081234567890',
            'address' => 'Jl. Fr40 No. 1',
            'city' => 'Bogor',
            'is_default' => true,
        ]);

        return [$customer, $businessA, $businessB, $bundle, $voucher, $address];
    }

    public function test_collab_bundle_percent_voucher_part_totals_reconcile_exactly(): void
    {
        [$customer, $businessA, $businessB, $bundle, $voucher, $address] = $this->makeY7xmScenario();

        $this->actingAs($customer)->post(route('bundles.cart', $bundle));
        $this->actingAs($customer)->post(route('cart.voucher.apply'), ['voucher_code' => 'FR40PERSEN']);

        $response = $this->actingAs($customer)
            ->get(route('checkout.index', ['item' => 'bundle:'.$bundle->id, 'checkout_qty' => 1]))
            ->assertOk();

        // Basis pratinjau: alokasi Toko A = round(140.000 × 100.000/155.000)
        // = 90.323 (rupiah bulat), diskon pratinjau = round(90.323 × 10%) = 9.032.
        $basis = $response->viewData('voucherBasis');
        $this->assertSame(90323.0, (float) $basis['eligible_subtotal_by_qty'][1]);
        $this->assertSame(9032.0, (float) $response->viewData('discount'));

        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'sandbox',
            'delivery_method' => 'delivery',
            'address_id' => $address->id,
            'checkout_qty' => 1,
        ])->assertRedirect();

        $order = Order::query()->with(['orderBusinesses', 'items', 'voucher'])->firstOrFail();

        // Diskon final sama dengan pratinjau; total = 140.000 + 30.000 − 9.032.
        $this->assertSame(9032.0, (float) $order->discount_amount);
        $this->assertSame(160968.0, (float) $order->total);

        $partA = $order->orderBusinesses->firstWhere('business_id', $businessA->id);
        $partB = $order->orderBusinesses->firstWhere('business_id', $businessB->id);

        // Alokasi bundel rupiah bulat: A 90.323, B menyerap sisa 49.677.
        $itemsA = (float) $order->items->where('business_id', $businessA->id)->sum('subtotal');
        $itemsB = (float) $order->items->where('business_id', $businessB->id)->sum('subtotal');
        $this->assertSame(90323.0, $itemsA);
        $this->assertSame(49677.0, $itemsB);
        $this->assertSame(140000.0, $itemsA + $itemsB);

        // Total bagian = subtotal + ongkir − diskon, persis seperti tampil.
        // (Bug Y7XM: 90.323 + 15.000 − 9.032 tampil sebagai 96.290.)
        $this->assertSame(9032.0, $order->discountForPart($partA));
        $this->assertSame(0.0, $order->discountForPart($partB));
        $this->assertSame(96291.0, $order->payableSubtotalForPart($partA));
        $this->assertSame(64677.0, $order->payableSubtotalForPart($partB));

        // Σ total bagian = total pesanan persis (bukan 160.967).
        $this->assertSame(
            (float) $order->total,
            $order->payableSubtotalForPart($partA) + $order->payableSubtotalForPart($partB),
        );

        // Rekonsiliasi tampilan: komponen yang dibulatkan untuk tampil
        // harus menjumlah ke total bagian yang ditampilkan.
        foreach ($order->orderBusinesses as $part) {
            $displayedItems = (int) round((float) $order->items->where('business_id', $part->business_id)->sum('subtotal'));
            $displayedShipping = (int) round((float) $part->shipping_fee);
            $displayedDiscount = (int) round($order->discountForPart($part));
            $displayedTotal = (int) round($order->payableSubtotalForPart($part));

            $this->assertSame(
                $displayedTotal,
                $displayedItems + $displayedShipping - $displayedDiscount,
                'Komponen tampil harus rekonsiliasi dengan total bagian.',
            );

            // Semua nominal bagian adalah rupiah bulat (tanpa sen).
            $this->assertSame(0.0, fmod((float) $order->items->where('business_id', $part->business_id)->sum('subtotal'), 1.0));
            $this->assertSame(0.0, fmod($order->discountForPart($part), 1.0));
            $this->assertSame(0.0, fmod($order->payableSubtotalForPart($part), 1.0));
        }
    }

    public function test_buyer_order_list_pagination_is_indonesian(): void
    {
        $customer = User::factory()->create();
        Order::factory()->count(11)->create(['user_id' => $customer->id]);

        $this->actingAs($customer)
            ->get(route('orders.index'))
            ->assertOk()
            ->assertSee('Menampilkan')
            ->assertSee('sampai')
            ->assertDontSee('Showing');
    }

    public function test_umkm_order_list_shows_payable_total_after_discount(): void
    {
        [$customer, $businessA, $businessB, $bundle, $voucher, $address] = $this->makeY7xmScenario();

        $this->actingAs($customer)->post(route('bundles.cart', $bundle));
        $this->actingAs($customer)->post(route('cart.voucher.apply'), ['voucher_code' => 'FR40PERSEN']);
        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'sandbox',
            'delivery_method' => 'delivery',
            'address_id' => $address->id,
            'checkout_qty' => 1,
        ])->assertRedirect();

        // Total bagian A sesudah diskon 96.291; pra-diskon 105.323 tidak tampil.
        $this->actingAs($businessA->user)
            ->get(route('umkm.orders.index'))
            ->assertOk()
            ->assertSee('Rp 96.291')
            ->assertDontSee('Rp 105.323');
    }

    public function test_cod_completed_order_badge_uses_cash_wording_not_simulation(): void
    {
        $business = BusinessProfile::factory()->create();
        $customer = User::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id, 'price' => 55000, 'stock' => 5]);

        $this->actingAs($customer)->post(route('cart.store', $product));
        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'cod',
            'delivery_method' => 'pickup',
        ])->assertRedirect();

        $order = Order::query()->firstOrFail();

        foreach ([Order::STATUS_PROCESSING, Order::STATUS_SHIPPED, Order::STATUS_COMPLETED] as $status) {
            $this->actingAs($business->user)
                ->patch(route('umkm.orders.status', $order), ['status' => $status])
                ->assertRedirect();
        }

        // Selesai tetapi tunai belum dikonfirmasi: kata COD, bukan simulasi.
        $this->actingAs($business->user)
            ->get(route('umkm.orders.show', $order))
            ->assertOk()
            ->assertSee('COD — menunggu konfirmasi tunai diterima')
            ->assertDontSee('menunggu pembayaran simulasi customer');

        $this->actingAs($business->user)
            ->patch(route('umkm.orders.payment.cod', $order))
            ->assertRedirect();

        $this->actingAs($business->user)
            ->get(route('umkm.orders.show', $order))
            ->assertOk()
            ->assertSee('Tunai diterima UMKM')
            ->assertDontSee('menunggu pembayaran simulasi customer');
    }

    public function test_cancelled_order_chat_chip_shows_dibatalkan_not_rp0(): void
    {
        $cancelled = Order::factory()->create(['status' => Order::STATUS_CANCELLED, 'total' => 0]);
        $active = Order::factory()->create(['status' => Order::STATUS_PENDING, 'total' => 75000]);

        $this->assertSame('Dibatalkan', $cancelled->chatChipAmountLabel());
        $this->assertSame('Rp 75.000', $active->chatChipAmountLabel());
    }
}
