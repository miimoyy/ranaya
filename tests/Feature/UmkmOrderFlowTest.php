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

class UmkmOrderFlowTest extends TestCase
{
    use RefreshDatabase;

    private function makeOrderFor(BusinessProfile $business, array $overrides = []): Order
    {
        $order = Order::create([
            'user_id' => User::factory()->create()->id,
            'code' => 'RNY-TEST-'.fake()->unique()->numerify('####'),
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'transfer',
            'payment_status' => 'unpaid',
            'delivery_method' => 'pickup',
            'total' => 100000,
            ...$overrides,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'product_id' => Product::factory()->create(['business_id' => $business->id])->id,
            'name' => 'Produk uji',
            'quantity' => 1,
            'price' => 100000,
            'subtotal' => 100000,
        ]);

        OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'status' => Order::STATUS_PENDING,
        ]);

        return $order;
    }

    public function test_umkm_can_move_their_part_through_status_flow(): void
    {
        $business = BusinessProfile::factory()->create();
        $order = $this->makeOrderFor($business, ['payment_method' => 'cod']);

        $this->actingAs($business->user)
            ->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_PROCESSING])
            ->assertRedirect();

        $this->assertSame(Order::STATUS_PROCESSING, $order->fresh()->status);

        $this->actingAs($business->user)
            ->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_SHIPPED]);

        $this->actingAs($business->user)
            ->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_COMPLETED])
            ->assertRedirect();

        $order->refresh();

        $this->assertSame(Order::STATUS_COMPLETED, $order->status);
        $this->assertSame('unpaid', $order->payment_status);
        $this->assertNotNull($order->completed_at);

        $this->actingAs($business->user)
            ->patch(route('umkm.orders.payment.cod', $order))
            ->assertRedirect();

        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_umkm_cannot_update_another_business_part(): void
    {
        $business = BusinessProfile::factory()->create();
        $other = BusinessProfile::factory()->create();
        $order = $this->makeOrderFor($business);

        $this->actingAs($other->user)
            ->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_PROCESSING])
            ->assertForbidden();
    }

    public function test_invalid_status_transition_is_rejected(): void
    {
        $business = BusinessProfile::factory()->create();
        $order = $this->makeOrderFor($business);

        $this->actingAs($business->user)
            ->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_COMPLETED])
            ->assertSessionHasErrors('status');
    }

    public function test_customer_cannot_access_umkm_order_pages(): void
    {
        $business = BusinessProfile::factory()->create();
        $order = $this->makeOrderFor($business);

        $this->actingAs(User::factory()->create())
            ->get(route('umkm.orders.show', $order))
            ->assertForbidden();
    }
}
