<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\BusinessSanction;
use App\Models\DemandRequest;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusinessSuspensionTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_suspend_business_and_sanction_is_recorded(): void
    {
        $admin = User::factory()->admin()->create();
        $business = BusinessProfile::factory()->create();

        $this->actingAs($admin)
            ->patch(route('admin.businesses.suspend', $business), [
                'suspension_reason' => 'Produk tidak sesuai pesanan.',
            ])
            ->assertRedirect();

        $business->refresh();

        $this->assertSame(BusinessProfile::STATUS_SUSPENDED, $business->status);
        $this->assertSame('Produk tidak sesuai pesanan.', $business->suspension_reason);
        $this->assertNotNull($business->suspended_at);
        $this->assertDatabaseHas('business_sanctions', [
            'business_id' => $business->id,
            'admin_id' => $admin->id,
            'type' => BusinessSanction::TYPE_SUSPEND,
            'reason' => 'Produk tidak sesuai pesanan.',
        ]);
    }

    public function test_suspension_requires_reason(): void
    {
        $admin = User::factory()->admin()->create();
        $business = BusinessProfile::factory()->create();

        $this->actingAs($admin)
            ->patch(route('admin.businesses.suspend', $business), [])
            ->assertSessionHasErrors('suspension_reason');

        $this->assertSame(BusinessProfile::STATUS_APPROVED, $business->fresh()->status);
    }

    public function test_suspended_business_disappears_from_catalog_and_shop_is_frozen(): void
    {
        $admin = User::factory()->admin()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create([
            'business_id' => $business->id,
            'name' => 'Produk Tetap Terlihat',
            'status' => Product::STATUS_ACTIVE,
        ]);

        $this->get(route('catalog.index'))->assertOk()->assertSee($product->name);

        $this->actingAs($admin)->patch(route('admin.businesses.suspend', $business), [
            'suspension_reason' => 'Menunggu pemeriksaan.',
        ]);

        $this->get(route('catalog.index'))->assertOk()->assertDontSee($product->name);
        $this->get(route('businesses.show', $business))
            ->assertOk()
            ->assertSee('sedang dibekukan');
    }

    public function test_suspended_business_cannot_create_products_or_send_offers(): void
    {
        $business = BusinessProfile::factory()->create([
            'status' => BusinessProfile::STATUS_SUSPENDED,
            'suspension_reason' => 'Sedang ditinjau.',
        ]);
        $demand = DemandRequest::factory()->create([
            'category_id' => $business->category_id,
            'city' => $business->city,
            'status' => DemandRequest::STATUS_OPEN,
        ]);

        $this->actingAs($business->user)
            ->get(route('umkm.products.create'))
            ->assertForbidden();

        $this->actingAs($business->user)
            ->post(route('umkm.demands.offer', $demand), [
                'price' => 100000,
                'estimated_days' => 3,
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('demand_offers', 0);
    }

    public function test_suspended_business_can_finish_existing_orders(): void
    {
        $business = BusinessProfile::factory()->create([
            'status' => BusinessProfile::STATUS_SUSPENDED,
            'suspension_reason' => 'Sedang ditinjau.',
        ]);
        $product = Product::factory()->create(['business_id' => $business->id]);
        $order = Order::create([
            'user_id' => User::factory()->create()->id,
            'code' => 'RNY-SUSPEND-01',
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_PENDING,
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
            'status' => Order::STATUS_PENDING,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
        ]);

        $this->actingAs($business->user)
            ->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_PROCESSING])
            ->assertRedirect();

        $this->assertDatabaseHas('order_businesses', [
            'order_id' => $order->id,
            'business_id' => $business->id,
            'status' => Order::STATUS_PROCESSING,
        ]);
    }

    public function test_admin_can_reactivate_business_and_history_is_shown(): void
    {
        $admin = User::factory()->admin()->create();
        $business = BusinessProfile::factory()->create([
            'status' => BusinessProfile::STATUS_SUSPENDED,
            'suspension_reason' => 'Pemeriksaan selesai.',
            'suspended_at' => now()->subDay(),
        ]);
        BusinessSanction::create([
            'business_id' => $business->id,
            'admin_id' => $admin->id,
            'type' => BusinessSanction::TYPE_SUSPEND,
            'reason' => 'Pemeriksaan selesai.',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.businesses.show', $business))
            ->assertOk()
            ->assertSee('Riwayat sanksi')
            ->assertSee('Pemeriksaan selesai.');

        $this->actingAs($admin)
            ->patch(route('admin.businesses.reactivate', $business))
            ->assertRedirect();

        $business->refresh();

        $this->assertSame(BusinessProfile::STATUS_APPROVED, $business->status);
        $this->assertNull($business->suspension_reason);
        $this->assertNull($business->suspended_at);
        $this->assertDatabaseHas('business_sanctions', [
            'business_id' => $business->id,
            'type' => BusinessSanction::TYPE_UNSUSPEND,
        ]);
    }
}
