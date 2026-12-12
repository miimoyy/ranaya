<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_review_completed_order_part(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id]);
        $order = $this->makeOrder($customer, $business, $product, Order::STATUS_COMPLETED);

        $this->actingAs($customer)
            ->post(route('reviews.store', $order), [
                'business_id' => $business->id,
                'rating' => 5,
                'comment' => 'Pelayanan cepat dan produk rapi.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('reviews', [
            'order_id' => $order->id,
            'business_id' => $business->id,
            'user_id' => $customer->id,
            'rating' => 5,
        ]);

        $this->get(route('businesses.show', $business))
            ->assertOk()
            ->assertSee('Ulasan pelanggan')
            ->assertSee('5,0 dari 5')
            ->assertSee('Pelayanan cepat dan produk rapi.');

        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSee('5,0 (1)');
    }

    public function test_review_can_only_be_given_once_per_order_and_business(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id]);
        $order = $this->makeOrder($customer, $business, $product, Order::STATUS_COMPLETED);
        Review::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'user_id' => $customer->id,
            'rating' => 4,
        ]);

        $this->actingAs($customer)
            ->post(route('reviews.store', $order), [
                'business_id' => $business->id,
                'rating' => 5,
            ])
            ->assertSessionHasErrors('rating');

        $this->assertDatabaseCount('reviews', 1);
    }

    public function test_review_requires_completed_order_part(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id]);
        $order = $this->makeOrder($customer, $business, $product, Order::STATUS_PROCESSING);

        $this->actingAs($customer)
            ->post(route('reviews.store', $order), [
                'business_id' => $business->id,
                'rating' => 5,
            ])
            ->assertSessionHasErrors('rating');

        $this->assertDatabaseCount('reviews', 0);
    }

    public function test_customer_cannot_review_someone_elses_order(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id]);
        $order = $this->makeOrder($owner, $business, $product, Order::STATUS_COMPLETED);

        $this->actingAs($other)
            ->post(route('reviews.store', $order), [
                'business_id' => $business->id,
                'rating' => 5,
            ])
            ->assertForbidden();
    }

    public function test_rating_must_be_between_one_and_five(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id]);
        $order = $this->makeOrder($customer, $business, $product, Order::STATUS_COMPLETED);

        $this->actingAs($customer)
            ->post(route('reviews.store', $order), [
                'business_id' => $business->id,
                'rating' => 6,
            ])
            ->assertSessionHasErrors('rating');
    }

    public function test_admin_can_list_and_delete_reviews(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->create(['name' => 'Pelanggan Ulasan']);
        $business = BusinessProfile::factory()->create(['name' => 'Toko Ulasan']);
        $product = Product::factory()->create(['business_id' => $business->id]);
        $order = $this->makeOrder($customer, $business, $product, Order::STATUS_COMPLETED);
        $review = Review::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'user_id' => $customer->id,
            'rating' => 2,
            'comment' => 'Ulasan yang akan dihapus.',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.reviews.index', ['rating' => 2]))
            ->assertOk()
            ->assertSee('Toko Ulasan')
            ->assertSee('Ulasan yang akan dihapus.');

        $this->actingAs($admin)
            ->delete(route('admin.reviews.destroy', $review))
            ->assertRedirect();

        $this->assertDatabaseMissing('reviews', ['id' => $review->id]);
    }

    private function makeOrder(User $customer, BusinessProfile $business, Product $product, string $partStatus): Order
    {
        $order = Order::create([
            'user_id' => $customer->id,
            'code' => 'RNY-REVIEW-'.fake()->unique()->numerify('###'),
            'source' => Order::SOURCE_CATALOG,
            'status' => $partStatus,
            'payment_method' => 'transfer',
            'payment_status' => 'paid',
            'delivery_method' => 'pickup',
            'total' => 100000,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => 1,
            'price' => 100000,
            'subtotal' => 100000,
        ]);

        OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'status' => $partStatus,
        ]);

        return $order;
    }
}
