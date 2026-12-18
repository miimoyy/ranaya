<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\DemandRequest;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SmokePagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_umkm_pages_render(): void
    {
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id]);
        $demand = DemandRequest::factory()->create([
            'category_id' => $business->category_id,
            'city' => $business->city,
        ]);

        $order = Order::create([
            'user_id' => User::factory()->create()->id,
            'code' => 'RNY-SMOKE-01',
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'transfer',
            'payment_status' => 'unpaid',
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
            'status' => Order::STATUS_PENDING,
        ]);

        $user = $business->user;

        foreach ([
            route('umkm.dashboard'),
            route('umkm.products.index'),
            route('umkm.products.create'),
            route('umkm.products.edit', $product),
            route('umkm.products.movements', $product),
            route('umkm.bundles.index'),
            route('umkm.vouchers.index'),
            route('umkm.orders.index'),
            route('umkm.orders.deliveries'),
            route('umkm.orders.show', $order),
            route('umkm.demands.index'),
            route('umkm.demands.show', $demand),
            route('umkm.reviews.index'),
            route('umkm.wallet.index'),
            route('umkm.finance.index'),
            route('umkm.settings.edit'),
            route('chat.index'),
        ] as $url) {
            $this->actingAs($user)->get($url)->assertOk();
        }
    }

    public function test_admin_pages_render(): void
    {
        $admin = User::factory()->admin()->create();
        $business = BusinessProfile::factory()->pending()->create();
        $product = Product::factory()->create();
        $demand = DemandRequest::factory()->create();
        $order = Order::create([
            'user_id' => User::factory()->create()->id,
            'code' => 'RNY-SMOKE-02',
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'cod',
            'payment_status' => 'unpaid',
            'delivery_method' => 'pickup',
            'total' => 50000,
        ]);
        OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $product->business_id,
            'status' => Order::STATUS_PENDING,
        ]);

        foreach ([
            route('admin.dashboard'),
            route('admin.businesses.index'),
            route('admin.businesses.show', $business),
            route('admin.categories.index'),
            route('admin.users.index'),
            route('admin.users.show', $admin),
            route('admin.products.index'),
            route('admin.demands.index'),
            route('admin.demands.show', $demand),
            route('admin.orders.index'),
            route('admin.orders.show', $order),
            route('admin.transactions.index'),
            route('admin.payouts.index'),
            route('admin.disputes.index'),
            route('admin.settings.edit'),
            route('admin.audit-logs.index'),
        ] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }

        $this->assertNotNull($business->fresh());
        $this->assertNotNull($demand->fresh());
    }

    public function test_customer_pages_render(): void
    {
        $customer = User::factory()->create();
        $order = Order::create([
            'user_id' => $customer->id,
            'code' => 'RNY-SMOKE-03',
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'transfer',
            'payment_status' => 'unpaid',
            'delivery_method' => 'pickup',
            'total' => 50000,
        ]);
        $product = Product::factory()->create();
        OrderItem::create([
            'order_id' => $order->id,
            'business_id' => $product->business_id,
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => 1,
            'price' => 50000,
            'subtotal' => 50000,
        ]);
        OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $product->business_id,
            'status' => Order::STATUS_PENDING,
        ]);
        $demand = DemandRequest::factory()->create([
            'user_id' => $customer->id,
            'category_id' => Category::factory()->create()->id,
        ]);

        foreach ([
            route('cart.index'),
            route('orders.index'),
            route('orders.show', $order),
            route('demands.index'),
            route('demands.create'),
            route('demands.show', $demand),
            route('profile.edit'),
            route('wishlist.index'),
            route('chat.index'),
        ] as $url) {
            $this->actingAs($customer)->get($url)->assertOk();
        }
    }
}
