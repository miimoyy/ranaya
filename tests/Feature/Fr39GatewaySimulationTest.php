<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * FR-39 bagian A: pembayaran prabayar hanya via simulasi gateway.
 */
class Fr39GatewaySimulationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<int, BusinessProfile>  $businesses
     * @param  array<string, mixed>  $overrides
     * @return array{0: User, 1: Order, 2: array<int, OrderBusiness>}
     */
    private function makeOrder(array $businesses, array $overrides = []): array
    {
        $customer = User::factory()->create();

        $order = Order::create([
            'user_id' => $customer->id,
            'code' => 'RNY-FR39-'.fake()->unique()->numerify('####'),
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'sandbox',
            'is_sandbox' => true,
            'payment_status' => Order::PAYMENT_UNPAID,
            'payment_deadline_at' => now()->addHours(24),
            'delivery_method' => 'pickup',
            'total' => 100000 * count($businesses),
            ...$overrides,
        ]);

        $parts = [];

        foreach ($businesses as $business) {
            OrderItem::create([
                'order_id' => $order->id,
                'business_id' => $business->id,
                'product_id' => Product::factory()->create(['business_id' => $business->id])->id,
                'name' => 'Produk '.$business->name,
                'quantity' => 1,
                'price' => 100000,
                'subtotal' => 100000,
            ]);

            $parts[] = OrderBusiness::create([
                'order_id' => $order->id,
                'business_id' => $business->id,
                'status' => Order::STATUS_PENDING,
            ]);
        }

        return [$customer, $order, $parts];
    }

    public function test_checkout_offers_only_gateway_simulation_and_cod(): void
    {
        $customer = User::factory()->create();
        $product = Product::factory()->create(['stock' => 5, 'price' => 50000]);

        $this->actingAs($customer)
            ->post(route('cart.store', $product), ['quantity' => 1])
            ->assertRedirect();

        $this->actingAs($customer)
            ->get(route('checkout.index'))
            ->assertOk()
            ->assertSee('RANAYA Pay (Simulasi Gateway — Demo)')
            ->assertSee('COD')
            ->assertDontSee('Transfer manual')
            ->assertDontSee('value="transfer"', false);
    }

    public function test_checkout_normalizes_transfer_to_gateway_simulation(): void
    {
        $customer = User::factory()->create();
        $product = Product::factory()->create(['stock' => 5, 'price' => 50000]);

        $this->actingAs($customer)
            ->post(route('cart.store', $product), ['quantity' => 1])
            ->assertRedirect();

        $this->actingAs($customer)
            ->post(route('checkout.store'), [
                'payment_method' => 'transfer',
                'delivery_method' => 'pickup',
            ])
            ->assertRedirect();

        $order = Order::query()->firstOrFail();

        $this->assertSame('sandbox', $order->payment_method);
        $this->assertTrue((bool) $order->is_sandbox);
        $this->assertNotNull($order->payment_deadline_at);
        $this->assertNull($order->orderBusinesses()->firstOrFail()->payment_account_number);
    }

    public function test_checkout_rejects_unknown_payment_method(): void
    {
        $customer = User::factory()->create();
        $product = Product::factory()->create(['stock' => 5, 'price' => 50000]);

        $this->actingAs($customer)
            ->post(route('cart.store', $product), ['quantity' => 1])
            ->assertRedirect();

        $this->actingAs($customer)
            ->post(route('checkout.store'), [
                'payment_method' => 'kartu-kredit',
                'delivery_method' => 'pickup',
            ])
            ->assertSessionHasErrors('payment_method');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_simulation_page_shows_per_umkm_totals_and_pay_cancel_buttons(): void
    {
        $businessA = BusinessProfile::factory()->create(['name' => 'UMKM Alpha']);
        $businessB = BusinessProfile::factory()->create(['name' => 'UMKM Beta']);
        [$customer, $order] = $this->makeOrder([$businessA, $businessB]);

        $this->actingAs($customer)
            ->get(route('orders.gateway-simulation', $order))
            ->assertOk()
            ->assertSee('UMKM Alpha')
            ->assertSee('UMKM Beta')
            ->assertSee('Rp 100.000')
            ->assertSee('Rp 200.000')
            ->assertSee('Bayar (Simulasi)')
            ->assertSee('Batalkan');
    }

    public function test_successful_simulation_pays_every_part_opens_receipt_and_notifies_umkm(): void
    {
        $businessA = BusinessProfile::factory()->create();
        $businessB = BusinessProfile::factory()->create();
        [$customer, $order, $parts] = $this->makeOrder([$businessA, $businessB]);

        $this->actingAs($customer)
            ->post(route('orders.gateway-simulation.pay', $order), [
                'channel' => 'qris',
                'outcome' => 'success',
            ])
            ->assertRedirect(route('orders.show', $order));

        $order->refresh();
        $this->assertSame(Order::PAYMENT_PAID, $order->payment_status);
        $this->assertTrue((bool) $order->is_sandbox);
        $this->assertNotNull($order->paid_at);
        $this->assertStringStartsWith('SIM-', (string) $order->sandbox_reference);

        foreach ($parts as $part) {
            $this->assertSame(OrderBusiness::PAYMENT_PAID, $part->fresh()->payment_status);
        }

        // Nota terbuka setelah lunas.
        $this->actingAs($customer)
            ->get(route('orders.receipt', $order))
            ->assertOk();

        foreach ([$businessA, $businessB] as $business) {
            $notification = $business->user->notifications()->first();
            $this->assertNotNull($notification);
            $this->assertStringContainsString('simulasi gateway', $notification->data['title']);
            $this->assertStringContainsString('bukan dana asli', $notification->data['message']);
            $this->assertStringContainsString('Silakan proses pesanan', $notification->data['message']);
        }
    }

    public function test_cancelled_and_failed_simulation_keep_order_unpaid_and_repayable(): void
    {
        $business = BusinessProfile::factory()->create();
        [$customer, $order, [$part]] = $this->makeOrder([$business]);

        $this->actingAs($customer)
            ->post(route('orders.gateway-simulation.pay', $order), [
                'channel' => 'va_bca',
                'outcome' => 'cancelled',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(Order::PAYMENT_UNPAID, $order->fresh()->payment_status);
        $this->assertSame(OrderBusiness::PAYMENT_UNPAID, $part->fresh()->payment_status);

        $this->actingAs($customer)
            ->post(route('orders.gateway-simulation.pay', $order), [
                'channel' => 'va_bca',
                'outcome' => 'failed',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(Order::PAYMENT_UNPAID, $order->fresh()->payment_status);

        // Pembeli masih bisa membayar lagi sebelum deadline.
        $this->actingAs($customer)
            ->post(route('orders.gateway-simulation.pay', $order), [
                'channel' => 'va_bca',
                'outcome' => 'success',
            ])
            ->assertRedirect(route('orders.show', $order));

        $this->assertSame(Order::PAYMENT_PAID, $order->fresh()->payment_status);
        $this->assertSame(OrderBusiness::PAYMENT_PAID, $part->fresh()->payment_status);
    }

    public function test_legacy_transfer_order_with_waiting_part_can_pay_via_simulation(): void
    {
        $businessA = BusinessProfile::factory()->create();
        $businessB = BusinessProfile::factory()->create();
        [$customer, $order, $parts] = $this->makeOrder([$businessA, $businessB], [
            'payment_method' => 'transfer',
            'is_sandbox' => false,
            'payment_status' => Order::PAYMENT_WAITING,
        ]);

        $parts[0]->update([
            'payment_status' => OrderBusiness::PAYMENT_WAITING,
            'payment_proof' => 'payment-proofs/bukti-lama.jpg',
        ]);
        $parts[1]->update(['payment_status' => OrderBusiness::PAYMENT_REJECTED]);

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

        $order->refresh();
        $this->assertSame('sandbox', $order->payment_method);
        $this->assertTrue((bool) $order->is_sandbox);
        $this->assertSame(Order::PAYMENT_PAID, $order->payment_status);

        foreach ($parts as $part) {
            $this->assertSame(OrderBusiness::PAYMENT_PAID, $part->fresh()->payment_status);
        }

        // Kolom bukti lama tidak dihapus.
        $this->assertSame('payment-proofs/bukti-lama.jpg', $parts[0]->fresh()->payment_proof);
    }

    public function test_fully_paid_legacy_transfer_order_is_not_changed(): void
    {
        $business = BusinessProfile::factory()->create();
        [$customer, $order, [$part]] = $this->makeOrder([$business], [
            'payment_method' => 'transfer',
            'is_sandbox' => false,
            'payment_status' => Order::PAYMENT_PAID,
            'paid_at' => now()->subHour(),
        ]);
        $part->update(['payment_status' => OrderBusiness::PAYMENT_PAID]);

        $this->actingAs($customer)
            ->get(route('orders.gateway-simulation', $order))
            ->assertRedirect(route('orders.show', $order));

        $order->refresh();
        $this->assertSame('transfer', $order->payment_method);
        $this->assertFalse((bool) $order->is_sandbox);
        $this->assertNull($order->sandbox_reference);
    }

    public function test_expired_order_cannot_be_paid_via_simulation(): void
    {
        $business = BusinessProfile::factory()->create();
        [$customer, $order, [$part]] = $this->makeOrder([$business], [
            'payment_deadline_at' => now()->subHour(),
        ]);

        $this->actingAs($customer)
            ->post(route('orders.gateway-simulation.pay', $order), [
                'channel' => 'qris',
                'outcome' => 'success',
            ])
            ->assertRedirect(route('orders.show', $order));

        $order->refresh();
        $this->assertNotSame(Order::PAYMENT_PAID, $order->payment_status);
        $this->assertSame(Order::STATUS_CANCELLED, $part->fresh()->status);
    }

    public function test_cod_order_has_no_simulation_page(): void
    {
        $business = BusinessProfile::factory()->create();
        [$customer, $order] = $this->makeOrder([$business], [
            'payment_method' => 'cod',
            'is_sandbox' => false,
            'payment_deadline_at' => null,
        ]);

        $this->actingAs($customer)
            ->get(route('orders.gateway-simulation', $order))
            ->assertNotFound();
    }
}
