<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\DemandOffer;
use App\Models\DemandRequest;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\ProductBundleItem;
use App\Models\User;
use App\Models\Wishlist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FrontendAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_shows_bundles_and_analytics_copy_without_insight_ai(): void
    {
        $business = BusinessProfile::factory()->create();
        $productA = Product::factory()->create(['business_id' => $business->id, 'price' => 50000]);
        $productB = Product::factory()->create(['business_id' => $business->id, 'price' => 40000]);

        $bundle = ProductBundle::create([
            'business_id' => $business->id,
            'name' => 'Paket Hemat Bogor',
            'slug' => 'paket-hemat-bogor',
            'bundle_price' => 75000,
            'is_active' => true,
        ]);
        ProductBundleItem::create(['product_bundle_id' => $bundle->id, 'product_id' => $productA->id, 'quantity' => 1]);
        ProductBundleItem::create(['product_bundle_id' => $bundle->id, 'product_id' => $productB->id, 'quantity' => 1]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Paket Hemat Bogor')
            ->assertSee('Analitik Usaha')
            ->assertDontSee('Insight AI');
    }

    public function test_wishlist_button_shows_active_state_on_catalog_and_product_detail(): void
    {
        $customer = User::factory()->create();
        $product = Product::factory()->create(['name' => 'Kopi Favorit']);
        Wishlist::create(['user_id' => $customer->id, 'product_id' => $product->id]);

        $this->actingAs($customer)
            ->get(route('catalog.index'))
            ->assertOk()
            ->assertSee('aria-pressed="true"', false);

        $this->actingAs($customer)
            ->get(route('products.show', $product))
            ->assertOk()
            ->assertSee('Tersimpan di favorit');
    }

    public function test_customer_address_from_checkout_redirects_back_to_checkout(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)
            ->post(route('addresses.store'), [
                'redirect_to' => 'checkout',
                'label' => 'Kantor',
                'recipient_name' => 'Budi',
                'phone' => '08123456789',
                'address' => 'Jl. Pajajaran No. 10',
                'city' => 'Bogor',
            ])
            ->assertRedirect(route('checkout.index'));
    }

    public function test_order_filters_sandbox_and_reorder_and_active_subtotal(): void
    {
        $customer = User::factory()->create();
        $businessA = BusinessProfile::factory()->create(['name' => 'Toko Aktif']);
        $businessB = BusinessProfile::factory()->create(['name' => 'Toko Batal']);
        $productA = Product::factory()->create(['business_id' => $businessA->id, 'price' => 40000, 'stock' => 10]);

        $order = Order::create([
            'user_id' => $customer->id,
            'code' => 'RNY-AUDIT-01',
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_COMPLETED,
            'payment_method' => 'sandbox',
            'payment_status' => Order::PAYMENT_PAID,
            'delivery_method' => 'pickup',
            'total' => 40000,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'business_id' => $businessA->id,
            'product_id' => $productA->id,
            'name' => $productA->name,
            'quantity' => 1,
            'price' => 40000,
            'subtotal' => 40000,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'business_id' => $businessB->id,
            'name' => 'Produk Batal',
            'quantity' => 1,
            'price' => 25000,
            'subtotal' => 25000,
        ]);

        OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $businessA->id,
            'status' => Order::STATUS_COMPLETED,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
        ]);
        OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $businessB->id,
            'status' => Order::STATUS_CANCELLED,
            'payment_status' => OrderBusiness::PAYMENT_UNPAID,
        ]);

        $this->actingAs($customer)
            ->get(route('orders.index', ['metode' => 'sandbox']))
            ->assertOk()
            ->assertSee('RNY-AUDIT-01');

        $this->actingAs($customer)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Subtotal produk aktif')
            ->assertSee('Bagian dibatalkan');

        $this->actingAs($customer)
            ->post(route('orders.reorder', $order))
            ->assertRedirect(route('cart.index'));
    }

    public function test_demand_show_disables_late_offers_and_accepts_sandbox(): void
    {
        $customer = User::factory()->create();
        $category = Category::factory()->create();
        $businessLate = BusinessProfile::factory()->create(['category_id' => $category->id]);
        $businessOnTime = BusinessProfile::factory()->create(['category_id' => $category->id]);

        $demand = DemandRequest::factory()->create([
            'user_id' => $customer->id,
            'category_id' => $category->id,
            'deadline' => now()->addDays(3),
        ]);

        DemandOffer::create([
            'demand_request_id' => $demand->id,
            'business_id' => $businessLate->id,
            'price' => 100000,
            'estimated_days' => 10,
            'status' => DemandOffer::STATUS_OFFERED,
        ]);

        $onTimeOffer = DemandOffer::create([
            'demand_request_id' => $demand->id,
            'business_id' => $businessOnTime->id,
            'price' => 120000,
            'estimated_days' => 2,
            'status' => DemandOffer::STATUS_OFFERED,
        ]);

        $this->actingAs($customer)
            ->get(route('demands.show', $demand))
            ->assertOk()
            ->assertSee('Tidak dapat dipilih')
            ->assertSee('RANAYA Pay (Sandbox)');

        $this->actingAs($customer)
            ->post(route('demands.select', [$demand, $onTimeOffer]), [
                'payment_method' => 'sandbox',
                'delivery_method' => 'pickup',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('orders', [
            'demand_request_id' => $demand->id,
            'payment_method' => 'sandbox',
        ]);
    }

    public function test_admin_control_tower_and_business_detail_and_refund_filter(): void
    {
        $admin = User::factory()->admin()->create();
        $pendingBusiness = BusinessProfile::factory()->pending()->create(['name' => 'UMKM Pending Audit']);
        $demand = DemandRequest::factory()->create(['title' => 'Pengadaan Snack Rapat']);

        $refundOrder = Order::create([
            'user_id' => User::factory()->create()->id,
            'code' => 'RNY-REF-99',
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_CANCELLED,
            'payment_method' => 'sandbox',
            'payment_status' => Order::PAYMENT_PAID,
            'delivery_method' => 'pickup',
            'total' => 0,
            'refund_due' => 95000,
            'refund_status' => Order::REFUND_PENDING,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Control Tower E-Commerce')
            ->assertSee('Antrean tindakan admin');

        $this->actingAs($admin)
            ->get(route('admin.businesses.show', $pendingBusiness))
            ->assertOk()
            ->assertSee('Setujui usaha')
            ->assertSee('Tolak');

        $this->actingAs($admin)
            ->get(route('admin.orders.index', ['refund' => 'pending']))
            ->assertOk()
            ->assertSee($refundOrder->code);

        $this->actingAs($admin)
            ->get(route('admin.transactions.index', ['payment_method' => 'sandbox', 'refund_status' => 'pending']))
            ->assertOk()
            ->assertSee($refundOrder->code);

        $this->actingAs($admin)
            ->patch(route('admin.demands.close', $demand))
            ->assertRedirect();

        $this->assertSame(DemandRequest::STATUS_CANCELLED, $demand->fresh()->status);
    }
}
