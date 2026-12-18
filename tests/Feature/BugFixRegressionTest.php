<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\UserAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BugFixRegressionTest extends TestCase
{
    use RefreshDatabase;

    private function completedOrderFor(User $customer, BusinessProfile $business, array $products): Order
    {
        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'status' => Order::STATUS_COMPLETED,
            'payment_status' => Order::PAYMENT_PAID,
        ]);

        OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'status' => Order::STATUS_COMPLETED,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
        ]);

        foreach ($products as $product) {
            OrderItem::create([
                'order_id' => $order->id,
                'business_id' => $business->id,
                'product_id' => $product->id,
                'name' => $product->name,
                'quantity' => 1,
                'price' => (float) $product->price,
                'subtotal' => (float) $product->price,
            ]);
        }

        return $order;
    }

    public function test_product_review_form_stays_visible_for_other_products_in_same_order(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $productA = Product::factory()->create(['business_id' => $business->id]);
        $productB = Product::factory()->create(['business_id' => $business->id]);

        $this->completedOrderFor($customer, $business, [$productA, $productB]);

        $this->actingAs($customer)->post(route('products.reviews.store', $productA), ['rating' => 5])->assertRedirect();

        $this->actingAs($customer)->get(route('products.show', $productB))
            ->assertOk()
            ->assertSee(route('products.reviews.store', $productB), false);
    }

    public function test_order_review_rejects_product_from_another_order_and_keeps_per_product_rating(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $productA = Product::factory()->create(['business_id' => $business->id]);
        $productB = Product::factory()->create(['business_id' => $business->id]);
        $strangerProduct = Product::factory()->create();

        $firstOrder = $this->completedOrderFor($customer, $business, [$productA]);

        $this->actingAs($customer)->post(route('products.reviews.store', $productA), ['rating' => 1])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('reviews', ['order_id' => $firstOrder->id, 'product_id' => $productA->id]);
        $this->assertEquals(1.0, (float) $productA->fresh()->rating_avg);

        $secondOrder = $this->completedOrderFor($customer, $business, [$productA, $productB]);

        $this->actingAs($customer)->post(route('reviews.store', $secondOrder), [
            'business_id' => $business->id,
            'product_id' => $strangerProduct->id,
            'rating' => 5,
        ])->assertSessionHasErrors('product_id');

        $this->actingAs($customer)->post(route('reviews.store', $secondOrder), [
            'business_id' => $business->id,
            'product_id' => $productB->id,
            'rating' => 5,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertEquals(1.0, (float) $productA->fresh()->rating_avg);
        $this->assertEquals(5.0, (float) $productB->fresh()->rating_avg);
    }

    public function test_deleting_last_default_address_clears_user_default_address(): void
    {
        $user = User::factory()->create(['default_address' => 'Alamat Lama']);
        $address = UserAddress::create([
            'user_id' => $user->id,
            'label' => 'Rumah',
            'recipient_name' => $user->name,
            'phone' => '08123456789',
            'address' => 'Jl. Lalala No. 1',
            'city' => 'Bogor',
            'is_default' => true,
        ]);

        $this->actingAs($user)->delete(route('addresses.destroy', $address))->assertRedirect();

        $this->assertNull($user->fresh()->default_address);
    }

    public function test_removing_variant_used_by_order_deactivates_instead_of_deleting(): void
    {
        $business = BusinessProfile::factory()->create();
        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'business_id' => $business->id,
            'category_id' => $category->id,
            'price' => 50000,
            'stock' => 5,
        ]);
        $usedVariant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => 'Ukuran L',
            'price' => 55000,
            'stock' => 5,
            'is_active' => true,
        ]);
        $unusedVariant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => 'Ukuran M',
            'price' => 50000,
            'stock' => 5,
            'is_active' => true,
        ]);

        $order = Order::factory()->create(['user_id' => User::factory()->create()->id]);
        OrderItem::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'product_id' => $product->id,
            'product_variant_id' => $usedVariant->id,
            'name' => $product->name,
            'variant_name' => $usedVariant->name,
            'quantity' => 1,
            'price' => 55000,
            'subtotal' => 55000,
        ]);

        $this->actingAs($business->user)->patch(route('umkm.products.update', $product), [
            'name' => $product->name,
            'category_id' => $category->id,
            'price' => 50000,
            'stock' => 5,
            'status' => Product::STATUS_ACTIVE,
            'variants' => [],
        ])->assertRedirect(route('umkm.products.index'));

        $this->assertDatabaseHas('product_variants', ['id' => $usedVariant->id, 'is_active' => false]);
        $this->assertDatabaseMissing('product_variants', ['id' => $unusedVariant->id]);
    }

    public function test_only_business_with_cancelled_part_can_mark_order_refunded(): void
    {
        $customer = User::factory()->create();
        $businessA = BusinessProfile::factory()->create();
        $businessB = BusinessProfile::factory()->create();

        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'status' => Order::STATUS_PROCESSING,
            'payment_status' => Order::PAYMENT_PARTIAL,
            'refund_due' => 50000,
            'refund_status' => Order::REFUND_PENDING,
        ]);

        OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $businessA->id,
            'status' => Order::STATUS_CANCELLED,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
        ]);
        OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $businessB->id,
            'status' => Order::STATUS_PROCESSING,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
        ]);

        $this->actingAs($businessB->user)
            ->patch(route('umkm.orders.refunded', $order), ['refund_reference' => 'REF-B'])
            ->assertForbidden();

        $this->assertSame(Order::REFUND_PENDING, $order->fresh()->refund_status);

        $this->actingAs($businessA->user)
            ->patch(route('umkm.orders.refunded', $order), ['refund_reference' => 'REF-A'])
            ->assertRedirect();

        $this->assertSame(Order::REFUND_REFUNDED, $order->fresh()->refund_status);
    }

    public function test_percent_voucher_above_100_is_rejected(): void
    {
        $business = BusinessProfile::factory()->create();

        $this->actingAs($business->user)->post(route('umkm.vouchers.store'), [
            'code' => 'EXTREME200',
            'name' => 'Diskon Ekstrem',
            'type' => 'percent',
            'value' => 200,
        ])->assertSessionHasErrors('value');

        $this->assertDatabaseMissing('vouchers', ['code' => 'EXTREME200']);
    }
}
