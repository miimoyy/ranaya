<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CartCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_add_product_to_cart(): void
    {
        $customer = User::factory()->create();
        $product = Product::factory()->create(['stock' => 5]);

        $this->actingAs($customer)
            ->post(route('cart.store', $product), ['quantity' => 2])
            ->assertRedirect();

        $this->actingAs($customer)
            ->get(route('cart.index'))
            ->assertOk()
            ->assertSee($product->name);
    }

    public function test_checkout_creates_order_and_decrements_stock(): void
    {
        $customer = User::factory()->create();
        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'price' => 100000,
            'stock' => 10,
        ]);

        $this->actingAs($customer)
            ->post(route('cart.store', $product), ['quantity' => 3]);

        $this->actingAs($customer)
            ->post(route('checkout.store'), [
                'payment_method' => 'transfer',
                'delivery_method' => 'pickup',
            ])
            ->assertRedirect();

        $order = Order::query()->firstOrFail();

        $this->assertSame($customer->id, $order->user_id);
        $this->assertEquals(300000, (float) $order->total);
        $this->assertSame(7, $product->fresh()->stock);
        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 3,
        ]);
    }

    public function test_combined_order_creates_one_part_per_business(): void
    {
        $customer = User::factory()->create();
        $productA = Product::factory()->create(['stock' => 5]);
        $productB = Product::factory()->create(['stock' => 5]);

        $this->actingAs($customer)
            ->post(route('cart.store', $productA), ['quantity' => 1])
            ->assertRedirect();

        $this->actingAs($customer)
            ->post(route('cart.store', $productB), ['quantity' => 1])
            ->assertRedirect();

        $this->actingAs($customer)
            ->post(route('checkout.store'), [
                'payment_method' => 'cod',
                'delivery_method' => 'pickup',
            ])
            ->assertRedirect();

        $order = Order::query()->with('orderBusinesses')->firstOrFail();

        $this->assertCount(2, $order->orderBusinesses);
        $this->assertSame(2, $order->items()->count());
    }

    public function test_customer_cannot_add_more_than_available_stock(): void
    {
        $customer = User::factory()->create();
        $product = Product::factory()->create(['stock' => 2]);

        $this->actingAs($customer)
            ->post(route('cart.store', $product), ['quantity' => 5])
            ->assertSessionHasErrors('quantity');
    }

    public function test_umkm_user_cannot_access_checkout(): void
    {
        $umkm = User::factory()->umkm()->create();

        $this->actingAs($umkm)
            ->get(route('checkout.index'))
            ->assertForbidden();
    }
}
