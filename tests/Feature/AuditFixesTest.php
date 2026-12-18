<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderDispute;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\ProductBundleItem;
use App\Models\User;
use App\Models\Voucher;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_transfer_confirmation_holds_escrow_and_completion_releases_funds_to_wallet(): void
    {
        Storage::fake('local');

        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create([
            'business_id' => $business->id,
            'price' => 100000,
            'stock' => 5,
        ]);

        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 1])->assertRedirect();
        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'transfer',
            'delivery_method' => 'pickup',
        ])->assertRedirect();

        $order = Order::query()->firstOrFail();
        $part = $order->orderBusinesses()->firstOrFail();

        $this->actingAs($customer)->post(route('orders.proof', [$order, $part]), [
            'payment_proof' => UploadedFile::fake()->image('bukti.jpg'),
        ])->assertRedirect();

        $this->actingAs($business->user)
            ->patch(route('umkm.orders.payment.confirm', $order))
            ->assertRedirect();

        $part->refresh();
        $business->refresh();

        $this->assertSame(OrderBusiness::PAYMENT_PAID, $part->payment_status);
        $this->assertSame(OrderBusiness::ESCROW_HELD, $part->escrow_status);
        $this->assertEquals(95000, (float) $business->pending_balance);
        $this->assertEquals(0, (float) $business->available_balance);

        $this->actingAs($business->user)
            ->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_PROCESSING])
            ->assertRedirect();
        $this->actingAs($business->user)
            ->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_SHIPPED])
            ->assertRedirect();

        $this->actingAs($customer)
            ->post(route('orders.confirm-receipt', [$order, $part]))
            ->assertRedirect();

        $part->refresh();
        $business->refresh();

        $this->assertSame(Order::STATUS_COMPLETED, $part->status);
        $this->assertSame(OrderBusiness::ESCROW_RELEASED, $part->escrow_status);
        $this->assertEquals(0, (float) $business->pending_balance);
        $this->assertEquals(95000, (float) $business->available_balance);
    }

    public function test_cod_cash_confirmation_credits_seller_wallet(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create([
            'business_id' => $business->id,
            'price' => 100000,
            'stock' => 5,
        ]);

        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 1])->assertRedirect();
        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'cod',
            'delivery_method' => 'pickup',
        ])->assertRedirect();

        $order = Order::query()->firstOrFail();
        $part = $order->orderBusinesses()->firstOrFail();

        $this->actingAs($business->user)
            ->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_PROCESSING])
            ->assertRedirect();
        $this->actingAs($business->user)
            ->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_SHIPPED])
            ->assertRedirect();
        $this->actingAs($customer)
            ->post(route('orders.confirm-receipt', [$order, $part]))
            ->assertRedirect();

        $this->actingAs($business->user)
            ->patch(route('umkm.orders.payment.cod', $order))
            ->assertRedirect();

        $part->refresh();
        $business->refresh();

        $this->assertSame(OrderBusiness::PAYMENT_PAID, $part->payment_status);
        $this->assertSame(OrderBusiness::ESCROW_RELEASED, $part->escrow_status);
        $this->assertEquals(95000, (float) $business->available_balance);
    }

    public function test_sandbox_payment_is_blocked_when_disabled(): void
    {
        config(['payment.sandbox_enabled' => false]);

        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id, 'price' => 50000, 'stock' => 5]);

        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 1])->assertRedirect();
        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'sandbox',
            'delivery_method' => 'pickup',
        ])->assertSessionHasErrors('payment_method');
        $this->assertDatabaseCount('orders', 0);

        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'payment_method' => 'sandbox',
            'total' => 50000,
        ]);

        $this->actingAs($customer)->get(route('orders.sandbox', $order))->assertNotFound();
        $this->actingAs($customer)->post(route('orders.sandbox.simulate', $order), [
            'channel' => 'qris',
            'outcome' => 'success',
        ])->assertNotFound();
        $this->assertNotSame(Order::PAYMENT_PAID, $order->fresh()->payment_status);
    }

    public function test_bundle_checkout_charges_bundle_price_and_restricts_bundle_products(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $partner = BusinessProfile::factory()->create();
        $ownProduct = Product::factory()->create(['business_id' => $business->id, 'price' => 80000, 'stock' => 5]);
        $partnerProduct = Product::factory()->create(['business_id' => $partner->id, 'price' => 50000, 'stock' => 5]);

        $bundle = ProductBundle::create([
            'business_id' => $business->id,
            'partner_business_id' => $partner->id,
            'name' => 'Hampers Kolaborasi',
            'slug' => 'hampers-kolaborasi',
            'bundle_price' => 100000,
            'is_active' => true,
        ]);
        ProductBundleItem::create(['product_bundle_id' => $bundle->id, 'product_id' => $ownProduct->id, 'quantity' => 1]);
        ProductBundleItem::create(['product_bundle_id' => $bundle->id, 'product_id' => $partnerProduct->id, 'quantity' => 1]);

        $this->actingAs($customer)->post(route('bundles.cart', $bundle))->assertRedirect(route('cart.index'));
        $this->actingAs($customer)->get(route('cart.index'))->assertOk()->assertSee('Hampers Kolaborasi');
        $this->actingAs($customer)->get(route('checkout.index'))->assertOk()->assertSee('Hampers Kolaborasi');

        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'transfer',
            'delivery_method' => 'pickup',
        ])->assertRedirect();

        $order = Order::query()->firstOrFail();

        $this->assertEquals(100000, (float) $order->total);
        $this->assertEquals(100000, (float) $order->items()->sum('subtotal'));
        $this->assertDatabaseCount('order_businesses', 2);
        $this->assertSame(4, $ownProduct->fresh()->stock);
        $this->assertSame(4, $partnerProduct->fresh()->stock);

        $stranger = BusinessProfile::factory()->create();
        $strangerProduct = Product::factory()->create(['business_id' => $stranger->id, 'price' => 30000, 'stock' => 5]);
        $extraOwnProduct = Product::factory()->create(['business_id' => $business->id, 'price' => 40000, 'stock' => 5]);

        $this->actingAs($business->user)->post(route('umkm.bundles.store'), [
            'name' => 'Paket Tidak Sah',
            'bundle_price' => 50000,
            'product_ids' => [$extraOwnProduct->id, $strangerProduct->id],
        ])->assertSessionHasErrors('product_ids');
    }

    public function test_voucher_usage_is_returned_when_order_is_cancelled(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id, 'price' => 100000, 'stock' => 5]);
        $voucher = Voucher::factory()->create([
            'code' => 'HEMAT10',
            'type' => Voucher::TYPE_FIXED,
            'value' => 10000,
            'min_order' => 50000,
            'usage_limit' => 1,
        ]);

        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 1])->assertRedirect();
        $this->actingAs($customer)->post(route('cart.voucher.apply'), ['voucher_code' => $voucher->code])->assertRedirect();
        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'transfer',
            'delivery_method' => 'pickup',
        ])->assertRedirect();

        $order = Order::query()->firstOrFail();
        $this->assertSame(1, $voucher->fresh()->used_count);

        $this->actingAs($customer)->post(route('orders.cancel', $order))->assertRedirect();

        $this->assertSame(0, $voucher->fresh()->used_count);
        $this->assertNull($order->fresh()->voucher_id);
        $this->assertSame(5, $product->fresh()->stock);
    }

    public function test_customer_can_review_multiple_products_from_same_completed_business(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $productA = Product::factory()->create(['business_id' => $business->id]);
        $productB = Product::factory()->create(['business_id' => $business->id]);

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
        OrderItem::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'product_id' => $productA->id,
            'name' => $productA->name,
            'quantity' => 1,
            'price' => 50000,
            'subtotal' => 50000,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'product_id' => $productB->id,
            'name' => $productB->name,
            'quantity' => 1,
            'price' => 50000,
            'subtotal' => 50000,
        ]);

        $this->actingAs($customer)->post(route('products.reviews.store', $productA), ['rating' => 5])->assertRedirect();
        $this->actingAs($customer)->post(route('products.reviews.store', $productB), ['rating' => 4])->assertRedirect();

        $this->assertDatabaseCount('reviews', 2);
        $this->assertDatabaseHas('reviews', ['product_id' => $productA->id, 'rating' => 5]);
        $this->assertDatabaseHas('reviews', ['product_id' => $productB->id, 'rating' => 4]);
    }

    public function test_dispute_evidence_is_private_and_only_accessible_to_authorized_users(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id]);
        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'status' => Order::STATUS_SHIPPED,
            'payment_status' => Order::PAYMENT_PAID,
        ]);
        $part = OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'status' => Order::STATUS_SHIPPED,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => 1,
            'price' => 50000,
            'subtotal' => 50000,
        ]);

        $this->actingAs($customer)->post(route('orders.disputes.store', [$order, $part]), [
            'reason' => 'barang_rusak',
            'resolution_type' => 'refund',
            'description' => 'Kemasan rusak parah saat diterima.',
            'evidence' => UploadedFile::fake()->image('rusak.jpg'),
        ])->assertRedirect();

        $dispute = OrderDispute::query()->firstOrFail();

        Storage::disk('local')->assertExists($dispute->evidence_path);
        Storage::disk('public')->assertMissing($dispute->evidence_path);

        $this->actingAs($customer)->get(route('disputes.evidence', $dispute))->assertOk();
        $this->actingAs($business->user)->get(route('disputes.evidence', $dispute))->assertOk();
        $this->actingAs(User::factory()->admin()->create())->get(route('disputes.evidence', $dispute))->assertOk();
        $this->actingAs(User::factory()->create())->get(route('disputes.evidence', $dispute))->assertForbidden();
    }

    public function test_admin_permission_groups_are_enforced(): void
    {
        $moderator = User::factory()->admin()->create(['admin_permissions' => ['moderation']]);

        $this->actingAs($moderator)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($moderator)->get(route('admin.transactions.index'))->assertForbidden();
        $this->actingAs($moderator)->get(route('admin.payouts.index'))->assertForbidden();
        $this->actingAs($moderator)->get(route('admin.settings.edit'))->assertForbidden();
        $this->actingAs($moderator)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($moderator)->post(route('admin.categories.store'), [
            'name' => 'Kategori Baru',
            'icon' => 'tag',
        ])->assertForbidden();

        $super = User::factory()->admin()->create(['admin_permissions' => ['super']]);
        $this->actingAs($super)->get(route('admin.transactions.index'))->assertOk();
        $this->actingAs($super)->get(route('admin.settings.edit'))->assertOk();
    }

    public function test_auto_complete_shipped_orders_releases_escrow(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create([
            'pending_balance' => 95000,
            'available_balance' => 0,
        ]);
        $product = Product::factory()->create(['business_id' => $business->id]);
        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'payment_method' => 'transfer',
            'status' => Order::STATUS_SHIPPED,
            'payment_status' => Order::PAYMENT_PAID,
        ]);
        $part = OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'status' => Order::STATUS_SHIPPED,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
            'escrow_status' => OrderBusiness::ESCROW_HELD,
            'platform_fee' => 5000,
            'seller_net_amount' => 95000,
            'auto_complete_at' => now()->subHour(),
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

        $count = app(OrderService::class)->autoCompleteShippedOrders();

        $this->assertSame(1, $count);
        $this->assertSame(Order::STATUS_COMPLETED, $part->fresh()->status);
        $this->assertSame(OrderBusiness::ESCROW_RELEASED, $part->fresh()->escrow_status);
        $this->assertEquals(0, (float) $business->fresh()->pending_balance);
        $this->assertEquals(95000, (float) $business->fresh()->available_balance);
    }
}
