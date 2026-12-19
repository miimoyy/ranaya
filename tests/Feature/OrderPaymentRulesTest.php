<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrderPaymentRulesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<int, BusinessProfile>  $businesses
     * @param  array<string, mixed>  $overrides
     * @param  array<string, mixed>  $partOverrides
     * @return array{0: User, 1: Order, 2: array<int, OrderBusiness>}
     */
    private function makeOrder(array $businesses, array $overrides = [], array $partOverrides = [], int $shippingFee = 0): array
    {
        $customer = User::factory()->create();

        $order = Order::create([
            'user_id' => $customer->id,
            'code' => 'RNY-RULE-'.fake()->unique()->numerify('####'),
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'transfer',
            'payment_status' => 'unpaid',
            'delivery_method' => 'pickup',
            'total' => 100000 * count($businesses) + ($shippingFee * count($businesses)),
            ...$overrides,
        ]);

        $parts = [];

        foreach ($businesses as $business) {
            $product = Product::factory()->create([
                'business_id' => $business->id,
                'price' => 100000,
                'stock' => 10,
            ]);

            OrderItem::create([
                'order_id' => $order->id,
                'business_id' => $business->id,
                'product_id' => $product->id,
                'name' => 'Produk '.$business->name,
                'quantity' => 1,
                'price' => 100000,
                'subtotal' => 100000,
            ]);

            $parts[] = OrderBusiness::create([
                'order_id' => $order->id,
                'business_id' => $business->id,
                'status' => Order::STATUS_PENDING,
                'shipping_fee' => $shippingFee,
                ...$partOverrides,
            ]);
        }

        return [$customer, $order, $parts];
    }

    public function test_checkout_applies_flat_transfer_shipping_fee_per_business(): void
    {
        $customer = User::factory()->create();
        $productA = Product::factory()->create(['price' => 100000, 'stock' => 10]);
        $productB = Product::factory()->create(['price' => 100000, 'stock' => 10]);

        $this->actingAs($customer)->post(route('cart.store', $productA), ['quantity' => 1]);
        $this->actingAs($customer)->post(route('cart.store', $productB), ['quantity' => 1]);

        $this->actingAs($customer)
            ->post(route('checkout.store'), [
                'payment_method' => 'transfer',
                'delivery_method' => 'delivery',
                'shipping_address' => 'Jl. Pajajaran No. 10, Bogor',
            ])
            ->assertRedirect();

        $order = Order::query()->with('orderBusinesses')->firstOrFail();

        $this->assertEquals(230000, (float) $order->total);
        $this->assertCount(2, $order->orderBusinesses);
        $this->assertSame(15000, $order->orderBusinesses->first()->shipping_fee);
        $this->assertEquals(115000, $order->orderBusinesses->first()->subtotal());
        $this->assertEquals(30000, $order->shippingTotal());
        $this->assertNotNull($order->payment_deadline_at);
        $this->assertTrue($order->payment_deadline_at->between(now()->addHours(23), now()->addHours(25)));

        foreach ($order->orderBusinesses as $part) {
            $notification = $part->business->user->notifications()->first();
            $this->assertNotNull($notification);
            $this->assertStringContainsString(rupiah(115000), $notification->data['message']);
        }
    }

    public function test_checkout_applies_flat_cod_shipping_fee_without_payment_deadline(): void
    {
        $customer = User::factory()->create();
        $productA = Product::factory()->create(['price' => 100000, 'stock' => 10]);
        $productB = Product::factory()->create(['price' => 100000, 'stock' => 10]);

        $this->actingAs($customer)->post(route('cart.store', $productA), ['quantity' => 1]);
        $this->actingAs($customer)->post(route('cart.store', $productB), ['quantity' => 1]);

        $this->actingAs($customer)
            ->post(route('checkout.store'), [
                'payment_method' => 'cod',
                'delivery_method' => 'delivery',
                'shipping_address' => 'Jl. Pajajaran No. 10, Bogor',
            ])
            ->assertRedirect();

        $order = Order::query()->with('orderBusinesses')->firstOrFail();

        $this->assertEquals(220000, (float) $order->total);
        $this->assertNull($order->payment_deadline_at);
        $this->assertSame(10000, $order->orderBusinesses->first()->shipping_fee);
        $this->assertEquals(110000, $order->orderBusinesses->first()->subtotal());
    }

    public function test_checkout_pickup_has_no_shipping_fee(): void
    {
        $customer = User::factory()->create();
        $productA = Product::factory()->create(['price' => 100000, 'stock' => 10]);
        $productB = Product::factory()->create(['price' => 100000, 'stock' => 10]);

        $this->actingAs($customer)->post(route('cart.store', $productA), ['quantity' => 1]);
        $this->actingAs($customer)->post(route('cart.store', $productB), ['quantity' => 1]);

        $this->actingAs($customer)
            ->post(route('checkout.store'), [
                'payment_method' => 'transfer',
                'delivery_method' => 'pickup',
            ])
            ->assertRedirect();

        $order = Order::query()->with('orderBusinesses')->firstOrFail();

        $this->assertEquals(200000, (float) $order->total);
        $this->assertEquals(0, $order->shippingTotal());
        $this->assertSame(0, $order->orderBusinesses->first()->shipping_fee);
    }

    public function test_buyer_can_cancel_unpaid_pending_transfer_order_and_all_parts_restock(): void
    {
        $customer = User::factory()->create();
        $businessA = BusinessProfile::factory()->create();
        $businessB = BusinessProfile::factory()->create();
        $productA = Product::factory()->create(['business_id' => $businessA->id, 'price' => 100000, 'stock' => 10]);
        $productB = Product::factory()->create(['business_id' => $businessB->id, 'price' => 100000, 'stock' => 10]);

        $this->actingAs($customer)->post(route('cart.store', $productA), ['quantity' => 2]);
        $this->actingAs($customer)->post(route('cart.store', $productB), ['quantity' => 1]);

        $this->actingAs($customer)
            ->post(route('checkout.store'), [
                'payment_method' => 'transfer',
                'delivery_method' => 'pickup',
            ])
            ->assertRedirect();

        $order = Order::query()->with('orderBusinesses')->firstOrFail();

        $this->assertSame(8, $productA->fresh()->stock);
        $this->assertSame(9, $productB->fresh()->stock);

        $this->actingAs($customer)
            ->post(route('orders.cancel', $order))
            ->assertRedirect(route('orders.show', $order));

        $order->refresh();

        $this->assertSame(Order::STATUS_CANCELLED, $order->status);
        $this->assertSame(Order::PAYMENT_UNPAID, $order->payment_status);
        $this->assertSame(10, $productA->fresh()->stock);
        $this->assertSame(10, $productB->fresh()->stock);
        $this->assertSame(2, InventoryMovement::query()->where('order_id', $order->id)->where('type', InventoryMovement::TYPE_IN)->count());

        foreach ($order->orderBusinesses as $part) {
            $this->assertSame(Order::STATUS_CANCELLED, $part->status);
            $this->assertNotNull(
                $part->business->user->notifications()->where('data->title', 'like', '%dibatalkan%')->first(),
            );
        }
    }

    public function test_buyer_can_cancel_pending_cod_order(): void
    {
        $business = BusinessProfile::factory()->create();
        [$customer, $order] = $this->makeOrder([$business], ['payment_method' => 'cod']);

        $this->actingAs($customer)
            ->post(route('orders.cancel', $order))
            ->assertRedirect(route('orders.show', $order));

        $this->assertSame(Order::STATUS_CANCELLED, $order->fresh()->status);
        $this->assertSame(Order::STATUS_CANCELLED, $order->orderBusinesses()->firstOrFail()->status);
    }

    public function test_buyer_cannot_cancel_when_payment_is_waiting_or_paid(): void
    {
        $businessA = BusinessProfile::factory()->create();
        $businessB = BusinessProfile::factory()->create();
        [$customer, $order, [$partA, $partB]] = $this->makeOrder([$businessA, $businessB]);

        $partA->update(['payment_status' => OrderBusiness::PAYMENT_WAITING, 'payment_proof' => 'payment-proofs/a.jpg']);

        $this->actingAs($customer)
            ->post(route('orders.cancel', $order))
            ->assertStatus(422);

        $this->assertSame(Order::STATUS_PENDING, $order->fresh()->status);

        $partA->update(['payment_status' => OrderBusiness::PAYMENT_PAID]);
        $partB->update(['payment_status' => OrderBusiness::PAYMENT_UNPAID]);
        app(OrderService::class)->syncPaymentStatus($order->fresh('orderBusinesses'));

        $this->actingAs($customer)
            ->post(route('orders.cancel', $order))
            ->assertStatus(422);

        $this->assertSame(Order::STATUS_PENDING, $order->fresh()->status);
        $this->assertSame(OrderBusiness::PAYMENT_PAID, $partA->fresh()->payment_status);
    }

    public function test_buyer_cannot_cancel_when_a_part_is_already_processed(): void
    {
        $business = BusinessProfile::factory()->create();
        [$customer, $order, [$part]] = $this->makeOrder([$business]);
        $part->update(['status' => Order::STATUS_PROCESSING, 'payment_status' => OrderBusiness::PAYMENT_PAID]);
        $order->update(['status' => Order::STATUS_PROCESSING, 'payment_status' => Order::PAYMENT_PAID]);

        $this->actingAs($customer)
            ->post(route('orders.cancel', $order))
            ->assertStatus(422);

        $this->assertSame(Order::STATUS_PROCESSING, $order->fresh()->status);
    }

    public function test_other_customer_cannot_cancel_the_order(): void
    {
        $business = BusinessProfile::factory()->create();
        [, $order] = $this->makeOrder([$business]);

        $this->actingAs(User::factory()->create())
            ->post(route('orders.cancel', $order))
            ->assertForbidden();

        $this->assertSame(Order::STATUS_PENDING, $order->fresh()->status);
    }

    public function test_payment_status_derivation_for_waiting_partial_and_paid(): void
    {
        $businessA = BusinessProfile::factory()->create();
        $businessB = BusinessProfile::factory()->create();
        [, $order, [$partA, $partB]] = $this->makeOrder([$businessA, $businessB]);

        $partA->update(['payment_status' => OrderBusiness::PAYMENT_WAITING, 'payment_proof' => 'payment-proofs/a.jpg']);
        $partB->update(['payment_status' => OrderBusiness::PAYMENT_WAITING, 'payment_proof' => 'payment-proofs/b.jpg']);
        app(OrderService::class)->syncPaymentStatus($order->fresh('orderBusinesses'));

        $order->refresh();
        $this->assertSame(Order::PAYMENT_WAITING, $order->payment_status);
        $this->assertSame('Menunggu verifikasi', $order->paymentStatusLabel());

        $partA->update(['payment_status' => OrderBusiness::PAYMENT_PAID]);
        app(OrderService::class)->syncPaymentStatus($order->fresh('orderBusinesses'));

        $order->refresh();
        $this->assertSame(Order::PAYMENT_PARTIAL, $order->payment_status);
        $this->assertSame('Dibayar sebagian', $order->paymentStatusLabel());
        $this->assertSame('amber', $order->paymentStatusColor());
        $this->assertFalse($order->isFullyPaid());

        $partB->update(['payment_status' => OrderBusiness::PAYMENT_PAID]);
        app(OrderService::class)->syncPaymentStatus($order->fresh('orderBusinesses'));

        $order->refresh();
        $this->assertSame(Order::PAYMENT_PAID, $order->payment_status);
        $this->assertSame('Lunas', $order->paymentStatusLabel());
        $this->assertTrue($order->isFullyPaid());
    }

    public function test_unpaid_part_keeps_order_unpaid_even_when_another_part_is_waiting(): void
    {
        $businessA = BusinessProfile::factory()->create();
        $businessB = BusinessProfile::factory()->create();
        [, $order, [$partA]] = $this->makeOrder([$businessA, $businessB]);

        $partA->update(['payment_status' => OrderBusiness::PAYMENT_WAITING, 'payment_proof' => 'payment-proofs/a.jpg']);
        app(OrderService::class)->syncPaymentStatus($order->fresh('orderBusinesses'));

        $this->assertSame(Order::PAYMENT_UNPAID, $order->fresh()->payment_status);
    }

    public function test_umkm_cannot_process_prepaid_part_before_gateway_simulation_payment(): void
    {
        $business = BusinessProfile::factory()->create();
        [$customer, $order, [$part]] = $this->makeOrder([$business]);

        // FR-39: pagar proses UMKM tetap berlaku — pesan pagar kini
        // mengarahkan pembeli ke simulasi gateway, bukan konfirmasi bukti.
        $this->actingAs($business->user)
            ->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_PROCESSING])
            ->assertSessionHasErrors([
                'status' => 'Pembayaran bagian ini belum lunas. Pembeli harus menyelesaikan pembayaran via simulasi gateway dulu sebelum pesanan diproses.',
            ]);

        $this->assertSame(Order::STATUS_PENDING, $part->fresh()->status);

        // Pembeli melunasi via simulasi gateway, lalu UMKM bisa memproses.
        $this->actingAs($customer)
            ->post(route('orders.gateway-simulation.pay', $order), [
                'channel' => 'qris',
                'outcome' => 'success',
            ])
            ->assertRedirect(route('orders.show', $order));

        $this->assertSame(OrderBusiness::PAYMENT_PAID, $part->fresh()->payment_status);
        $this->assertTrue((bool) $part->fresh()->paid_via_simulation);

        $this->actingAs($business->user)
            ->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_PROCESSING])
            ->assertRedirect();

        $this->assertSame(Order::STATUS_PROCESSING, $part->fresh()->status);
        $this->assertSame(Order::STATUS_PROCESSING, $order->fresh()->status);
    }

    public function test_cod_part_can_be_processed_without_prior_payment(): void
    {
        $business = BusinessProfile::factory()->create();
        [, $order, [$part]] = $this->makeOrder([$business], ['payment_method' => 'cod']);

        $this->actingAs($business->user)
            ->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_PROCESSING])
            ->assertRedirect();

        $this->assertSame(Order::STATUS_PROCESSING, $part->fresh()->status);
        $this->assertSame(OrderBusiness::PAYMENT_UNPAID, $part->fresh()->payment_status);
    }

    public function test_legacy_waiting_and_rejected_parts_are_paid_via_gateway_simulation(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('payment-proofs/bukti.jpg', 'bukti');

        $businessA = BusinessProfile::factory()->create();
        $businessB = BusinessProfile::factory()->create();
        [$customer, $order, [$partA, $partB]] = $this->makeOrder([$businessA, $businessB]);

        // Keadaan warisan pra-FR-39: bagian A menunggu verifikasi bukti,
        // bagian B buktinya pernah ditolak. Alur tolak/unggah-ulang/konfirmasi
        // sudah dihapus — keduanya kini dilunasi via simulasi gateway.
        $partA->update([
            'payment_status' => OrderBusiness::PAYMENT_WAITING,
            'payment_proof' => 'payment-proofs/bukti.jpg',
        ]);
        $partB->update(['payment_status' => OrderBusiness::PAYMENT_REJECTED]);
        app(OrderService::class)->syncPaymentStatus($order->fresh('orderBusinesses'));
        $this->assertSame(Order::PAYMENT_UNPAID, $order->fresh()->payment_status);

        $this->actingAs($customer)
            ->get(route('orders.gateway-simulation', $order))
            ->assertOk()
            ->assertSee('Pesanan lama ini dibuat dengan transfer manual');

        $this->actingAs($customer)
            ->post(route('orders.gateway-simulation.pay', $order), [
                'channel' => 'qris',
                'outcome' => 'success',
            ])
            ->assertRedirect(route('orders.show', $order));

        $partA->refresh();
        $partB->refresh();
        $this->assertSame(OrderBusiness::PAYMENT_PAID, $partA->payment_status);
        $this->assertSame(OrderBusiness::PAYMENT_PAID, $partB->payment_status);
        $this->assertTrue((bool) $partA->paid_via_simulation);
        $this->assertTrue((bool) $partB->paid_via_simulation);
        $this->assertSame(Order::PAYMENT_PAID, $order->fresh()->payment_status);

        // Bukti lama tidak dihapus; tetap dapat dilihat read-only.
        $this->assertSame('payment-proofs/bukti.jpg', $partA->payment_proof);
        Storage::disk('local')->assertExists('payment-proofs/bukti.jpg');
        $this->actingAs($customer)
            ->get(route('orders.proof.show', [$order, $partA]))
            ->assertOk();
    }

    public function test_umkm_cancel_restocks_products_and_records_inventory_movement(): void
    {
        $businessA = BusinessProfile::factory()->create();
        $businessB = BusinessProfile::factory()->create();
        [, $order, [$partA, $partB]] = $this->makeOrder([$businessA, $businessB]);

        $item = OrderItem::query()->where('business_id', $businessA->id)->firstOrFail();
        $product = Product::query()->findOrFail($item->product_id);
        $product->decrement('stock', $item->quantity);

        $partA->update(['payment_status' => OrderBusiness::PAYMENT_PAID]);
        $order->update(['payment_status' => Order::PAYMENT_PARTIAL]);

        $this->actingAs($businessA->user)
            ->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_CANCELLED])
            ->assertRedirect();

        $this->assertSame(Order::STATUS_CANCELLED, $partA->fresh()->status);
        $this->assertSame(10, $product->fresh()->stock);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'order_id' => $order->id,
            'type' => InventoryMovement::TYPE_IN,
            'quantity' => $item->quantity,
        ]);

        $this->assertSame(Order::STATUS_PENDING, $order->fresh()->status);
        $this->assertSame(Order::PAYMENT_UNPAID, $order->fresh()->payment_status);
        $this->assertSame(Order::STATUS_PENDING, $partB->fresh()->status);
    }

    public function test_order_page_lazily_expires_overdue_unpaid_transfer_order(): void
    {
        $customer = User::factory()->create();
        $businessA = BusinessProfile::factory()->create();
        $businessB = BusinessProfile::factory()->create();
        $productA = Product::factory()->create(['business_id' => $businessA->id, 'price' => 100000, 'stock' => 10]);
        $productB = Product::factory()->create(['business_id' => $businessB->id, 'price' => 100000, 'stock' => 10]);

        $this->actingAs($customer)->post(route('cart.store', $productA), ['quantity' => 2]);
        $this->actingAs($customer)->post(route('cart.store', $productB), ['quantity' => 1]);

        $this->actingAs($customer)
            ->post(route('checkout.store'), [
                'payment_method' => 'transfer',
                'delivery_method' => 'pickup',
            ])
            ->assertRedirect();

        $order = Order::query()->with('orderBusinesses')->firstOrFail();
        $order->update(['payment_deadline_at' => now()->subMinute()]);

        $this->actingAs($customer)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Dibatalkan');

        $order->refresh();

        $this->assertSame(Order::STATUS_CANCELLED, $order->status);
        $this->assertSame(10, $productA->fresh()->stock);
        $this->assertSame(10, $productB->fresh()->stock);
        $this->assertSame(2, InventoryMovement::query()->where('order_id', $order->id)->where('type', InventoryMovement::TYPE_IN)->count());
        $this->assertNotNull($customer->notifications()->where('data->title', 'like', '%kedaluwarsa%')->first());

        foreach ($order->orderBusinesses as $part) {
            $this->assertSame(Order::STATUS_CANCELLED, $part->status);
            $this->assertNotNull($part->business->user->notifications()->where('data->title', 'like', '%kedaluwarsa%')->first());
        }
    }

    public function test_expire_command_only_cancels_eligible_overdue_transfer_orders(): void
    {
        $business = BusinessProfile::factory()->create();
        [, $expiredOrder] = $this->makeOrder([$business], ['payment_deadline_at' => now()->subMinute()]);
        [, $futureOrder] = $this->makeOrder([$business], ['payment_deadline_at' => now()->addHour()]);
        [, $waitingOrder, [$waitingPart]] = $this->makeOrder([$business], ['payment_deadline_at' => now()->subMinute()]);
        $waitingPart->update(['payment_status' => OrderBusiness::PAYMENT_WAITING, 'payment_proof' => 'payment-proofs/a.jpg']);
        [, $codOrder] = $this->makeOrder([$business], ['payment_method' => 'cod', 'payment_deadline_at' => now()->subMinute()]);

        $this->artisan('orders:expire-unpaid')->assertSuccessful();

        $this->assertSame(Order::STATUS_CANCELLED, $expiredOrder->fresh()->status);
        $this->assertSame(Order::STATUS_PENDING, $futureOrder->fresh()->status);
        // T11: Overdue waiting_verification also expires so unverified proofs don't hang forever
        $this->assertSame(Order::STATUS_CANCELLED, $waitingOrder->fresh()->status);
        $this->assertSame(Order::STATUS_PENDING, $codOrder->fresh()->status);
    }

    public function test_payment_after_deadline_is_rejected_for_simulation_and_legacy_proof_upload(): void
    {
        Storage::fake('local');
        $business = BusinessProfile::factory()->create();
        [$customer, $order, [$part]] = $this->makeOrder([$business], ['payment_deadline_at' => now()->subMinute()]);

        // Endpoint unggah bukti lama sudah tidak ada (405), termasuk
        // setelah batas waktu pembayaran lewat.
        $this->actingAs($customer)
            ->post("/pesanan/{$order->id}/bagian/{$part->id}/bukti-transfer", [
                'payment_proof' => UploadedFile::fake()->image('bukti.jpg'),
            ])
            ->assertStatus(405);

        // Pembayaran simulasi setelah deadline ditolak dan pesanan
        // kedaluwarsa dibatalkan.
        $this->actingAs($customer)
            ->post(route('orders.gateway-simulation.pay', $order), [
                'channel' => 'qris',
                'outcome' => 'success',
            ])
            ->assertRedirect(route('orders.show', $order))
            ->assertSessionHas('error');

        $this->assertSame(Order::STATUS_CANCELLED, $order->fresh()->status);
        $this->assertSame(Order::STATUS_CANCELLED, $part->fresh()->status);
        $this->assertNotSame(OrderBusiness::PAYMENT_PAID, $part->fresh()->payment_status);
        $this->assertNull($part->fresh()->payment_proof);
    }

    public function test_receipt_is_locked_until_order_is_fully_paid(): void
    {
        $businessA = BusinessProfile::factory()->create();
        $businessB = BusinessProfile::factory()->create();
        [$customer, $order, [$partA, $partB]] = $this->makeOrder([$businessA, $businessB]);

        $partA->update(['payment_status' => OrderBusiness::PAYMENT_PAID]);
        $partB->update(['payment_status' => OrderBusiness::PAYMENT_UNPAID]);
        app(OrderService::class)->syncPaymentStatus($order->fresh('orderBusinesses'));

        $this->actingAs($customer)
            ->get(route('orders.receipt', $order))
            ->assertForbidden();

        $this->actingAs($customer)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Nota PDF terkunci')
            ->assertSee('Nota tersedia setelah pembayaran lunas.');

        $partB->update(['payment_status' => OrderBusiness::PAYMENT_PAID]);
        app(OrderService::class)->syncPaymentStatus($order->fresh('orderBusinesses'));

        $response = $this->actingAs($customer)->get(route('orders.receipt', $order));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_payment_status_endpoint_returns_part_summary_for_owner_only(): void
    {
        $businessA = BusinessProfile::factory()->create(['name' => 'UMKM A']);
        $businessB = BusinessProfile::factory()->create(['name' => 'UMKM B']);
        [$customer, $order, [$partA]] = $this->makeOrder([$businessA, $businessB], [], [], 15000);

        $partA->update(['payment_status' => OrderBusiness::PAYMENT_PAID]);
        app(OrderService::class)->syncPaymentStatus($order->fresh('orderBusinesses'));

        $response = $this->actingAs($customer)
            ->getJson(route('orders.payment-status', $order))
            ->assertOk()
            ->assertJsonPath('code', $order->code)
            ->assertJsonPath('status', Order::STATUS_PENDING)
            ->assertJsonPath('payment_status', Order::PAYMENT_PARTIAL)
            ->assertJsonPath('payment_status_label', 'Dibayar sebagian')
            ->assertJsonPath('can_cancel', false)
            ->assertJsonPath('can_download_receipt', false)
            ->assertJsonCount(2, 'parts');

        $parts = collect($response->json('parts'))->keyBy('business');

        $this->assertSame(15000, $parts['UMKM A']['shipping_fee']);
        $this->assertEquals(115000, $parts['UMKM A']['subtotal']);
        $this->assertSame(OrderBusiness::PAYMENT_PAID, $parts['UMKM A']['payment_status']);

        $this->actingAs($businessA->user)
            ->getJson(route('orders.payment-status', $order))
            ->assertForbidden();

        $this->actingAs(User::factory()->create())
            ->getJson(route('orders.payment-status', $order))
            ->assertForbidden();
    }

    public function test_order_payment_page_offers_gateway_simulation_and_in_page_cancel_modal(): void
    {
        $business = BusinessProfile::factory()->create([
            'payment_provider' => 'BCA',
            'payment_account_number' => '1234567890',
            'payment_account_holder' => 'Rina Kartika',
            'payment_qris_image' => null,
        ]);
        [$customer, $order] = $this->makeOrder([$business]);

        // FR-39: tidak ada lagi petunjuk QRIS/rekening transfer manual;
        // halaman pesanan mengarahkan ke simulasi gateway.
        $this->actingAs($customer)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Selesaikan pembayaran melalui Simulasi Gateway')
            ->assertSee('Bayar via Simulasi Gateway')
            ->assertSee('Transfer manual tidak lagi tersedia')
            ->assertDontSee('UMKM ini belum mengunggah QRIS')
            ->assertDontSee('1234567890')
            ->assertSee('role="dialog"', false)
            ->assertSee('Batalkan pesanan')
            ->assertDontSee('onsubmit="return confirm', false);
    }

    public function test_umkm_order_page_uses_pickup_labels_progress_and_payment_gate(): void
    {
        $business = BusinessProfile::factory()->create();
        [, $order, [$part]] = $this->makeOrder([$business], [], [], 15000);

        $part->update(['status' => Order::STATUS_PROCESSING, 'payment_status' => OrderBusiness::PAYMENT_PAID]);
        $order->update(['status' => Order::STATUS_PROCESSING, 'payment_status' => Order::PAYMENT_PAID]);

        $this->actingAs($business->user)
            ->get(route('umkm.orders.show', $order))
            ->assertOk()
            ->assertSee('Siap diambil')
            ->assertSee('Tandai siap diambil')
            ->assertSee('progress-bar')
            ->assertSee('115.000')
            ->assertSee('Ongkos kirim')
            ->assertDontSee('onsubmit="return confirm', false);

        $businessB = BusinessProfile::factory()->create();
        [, $unpaidOrder, [$unpaidPart]] = $this->makeOrder([$businessB]);

        $this->actingAs($businessB->user)
            ->get(route('umkm.orders.show', $unpaidOrder))
            ->assertOk()
            ->assertSee('Pembayaran bagian ini belum lunas. Menunggu customer menyelesaikan pembayaran via simulasi gateway sebelum pesanan dapat diproses.')
            ->assertSee('aria-disabled="true"', false)
            ->assertSee('role="dialog"', false);
    }

    public function test_umkm_order_list_uses_part_subtotal_including_shipping(): void
    {
        $business = BusinessProfile::factory()->create();
        [, $order] = $this->makeOrder([$business], [], [], 15000);

        $this->actingAs($business->user)
            ->get(route('umkm.orders.index'))
            ->assertOk()
            ->assertSee('115.000');
    }

    public function test_public_copy_reflects_per_business_payment(): void
    {
        $customer = User::factory()->create();
        $product = Product::factory()->create(['stock' => 5]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('satu pesanan, pembayaran per UMKM')
            ->assertSee('data-count-up', false);

        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 1]);

        $this->actingAs($customer)
            ->get(route('cart.index'))
            ->assertOk()
            ->assertSee('Satu pesanan bisa berisi beberapa UMKM. Pembayaran prabayar dilakukan sekali via simulasi gateway untuk seluruh bagian UMKM sekaligus (atau bayar tunai per bagian dengan COD).')
            ->assertDontSee('transfer dan unggah bukti');

        $this->actingAs($customer)
            ->get(route('checkout.index'))
            ->assertOk()
            ->assertSee('Ongkos kirim flat per UMKM')
            ->assertSee('Rp 15.000')
            ->assertSee('Rp 10.000');
    }

    public function test_receipt_view_and_umkm_transaction_view_include_shipping_breakdown(): void
    {
        $business = BusinessProfile::factory()->create();
        [$customer, $order, [$part]] = $this->makeOrder(
            [$business],
            ['status' => Order::STATUS_COMPLETED, 'payment_status' => Order::PAYMENT_PAID, 'payment_method' => 'transfer'],
            ['status' => Order::STATUS_COMPLETED, 'payment_status' => OrderBusiness::PAYMENT_PAID],
            15000,
        );
        $order->load(['items.business', 'orderBusinesses.business', 'customer']);

        $html = view('pdf.order-receipt', ['order' => $order])->render();
        $this->assertStringContainsString('Ongkos kirim', $html);
        $this->assertStringContainsString('15.000', $html);
        $this->assertStringContainsString('115.000', $html);

        $this->actingAs($business->user)
            ->get(route('umkm.transactions.index'))
            ->assertOk()
            ->assertSee('115.000');

        $this->assertNotNull($customer->fresh());
    }

    public function test_admin_can_filter_transactions_by_partial_payment_status(): void
    {
        $business = BusinessProfile::factory()->create();
        [, $order, [$partA]] = $this->makeOrder([$business, BusinessProfile::factory()->create()], [
            'code' => 'RNY-PARTIAL-01',
            'payment_status' => Order::PAYMENT_PARTIAL,
        ]);
        $partA->update(['payment_status' => OrderBusiness::PAYMENT_PAID]);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.transactions.index', ['payment_status' => 'partial']))
            ->assertOk()
            ->assertSee('RNY-PARTIAL-01');
    }

    public function test_animation_assets_honor_reduced_motion_and_use_no_extra_library(): void
    {
        $animationCss = file_get_contents(resource_path('css/animations.css'));
        $appJs = file_get_contents(resource_path('js/app.js'));
        $packageJson = json_decode(file_get_contents(base_path('package.json')), true);
        $dependencies = array_merge($packageJson['dependencies'] ?? [], $packageJson['devDependencies'] ?? []);

        $this->assertLessThan(15 * 1024, strlen($animationCss));
        $this->assertStringContainsString('prefers-reduced-motion', $animationCss);
        $this->assertStringContainsString('transform', $animationCss);
        $this->assertStringContainsString('opacity', $animationCss);
        $this->assertStringContainsString('data-payment-status-url', $appJs);
        $this->assertStringContainsString('IntersectionObserver', $appJs);
        $this->assertArrayNotHasKey('gsap', $dependencies);
        $this->assertArrayNotHasKey('framer-motion', $dependencies);
        $this->assertArrayHasKey('alpinejs', $dependencies);

        $layout = file_get_contents(resource_path('views/layouts/app.blade.php'));
        $this->assertStringContainsString('classList.add(\'js\')', $layout);
    }
}
