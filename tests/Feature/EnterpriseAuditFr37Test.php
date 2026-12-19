<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Conversation;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderDispute;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\ProductBundleItem;
use App\Models\Review;
use App\Models\User;
use App\Models\UserAddress;
use App\Models\Voucher;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EnterpriseAuditFr37Test extends TestCase
{
    use RefreshDatabase;

    public function test_k1_k2_multi_umkm_refund_per_part_and_two_cycles_no_double_counting(): void
    {
        $customer = User::factory()->create();
        $businessA = BusinessProfile::factory()->create(['name' => 'Toko A']);
        $businessB = BusinessProfile::factory()->create(['name' => 'Toko B']);
        $productA = Product::factory()->create(['business_id' => $businessA->id, 'price' => 50000, 'stock' => 5]);
        $productB = Product::factory()->create(['business_id' => $businessB->id, 'price' => 30000, 'stock' => 5]);

        // FR-39: jalur refund uang nyata hanya tersisa pada pesanan transfer
        // lama. Fixture dibangun langsung di DB sebagai pesanan lama yang
        // kedua bagiannya sudah lunas nyata (bukti terisi, bukan simulasi) —
        // checkout baru selalu ternormalisasi menjadi simulasi gateway.
        $order = Order::create([
            'user_id' => $customer->id,
            'code' => 'RNY-K1K2-LEGACY',
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'transfer',
            'is_sandbox' => false,
            'payment_status' => Order::PAYMENT_PAID,
            'paid_at' => now()->subHour(),
            'delivery_method' => 'pickup',
            'total' => 80000,
        ]);

        foreach ([[$businessA, $productA, 50000], [$businessB, $productB, 30000]] as [$business, $product, $amount]) {
            OrderItem::create([
                'order_id' => $order->id,
                'business_id' => $business->id,
                'product_id' => $product->id,
                'name' => $product->name,
                'quantity' => 1,
                'price' => $amount,
                'subtotal' => $amount,
            ]);
            $product->decrement('stock');
        }

        $partA = OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $businessA->id,
            'status' => Order::STATUS_PENDING,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
            'payment_proof' => 'payment-proofs/bukti-a.jpg',
            'paid_via_simulation' => false,
        ]);
        $partB = OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $businessB->id,
            'status' => Order::STATUS_PENDING,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
            'payment_proof' => 'payment-proofs/bukti-b.jpg',
            'paid_via_simulation' => false,
        ]);

        $this->assertFalse($partA->isSimulationPaid());
        $this->assertFalse($partB->isSimulationPaid());

        // Cycle 1: Business A cancels its paid part -> only Business A has refund obligation (50,000)
        $this->actingAs($businessA->user)->patch(route('umkm.orders.status', $order), [
            'status' => Order::STATUS_CANCELLED,
        ])->assertRedirect();

        $this->assertEquals(50000.0, (float) $partA->fresh()->refund_due);
        $this->assertEquals(0.0, (float) $partB->fresh()->refund_due);

        // Business B cannot mark Business A's refund done
        $this->actingAs($businessB->user)
            ->patch(route('umkm.orders.refunded', $order), ['refund_reference' => 'REF-B'])
            ->assertForbidden();

        // Business A marks its refund done -> partA refund_due resets to 0, refunded_amount = 50000
        $this->actingAs($businessA->user)
            ->patch(route('umkm.orders.refunded', $order), ['refund_reference' => 'REF-A'])
            ->assertRedirect();

        $partA->refresh();
        $this->assertEquals(0.0, (float) $partA->refund_due);
        $this->assertEquals(50000.0, (float) $partA->refunded_amount);
        $this->assertSame(Order::REFUND_REFUNDED, $partA->refund_status);

        // Cycle 2: Business B cancels its paid part -> order.refund_due only shows new 30,000 obligation
        $this->actingAs($businessB->user)->patch(route('umkm.orders.status', $order), [
            'status' => Order::STATUS_CANCELLED,
        ])->assertRedirect();

        $order->refresh();
        $partB->refresh();
        $this->assertEquals(30000.0, (float) $partB->refund_due);
        $this->assertEquals(30000.0, (float) $order->refund_due);
        $this->assertSame(Order::REFUND_PENDING, $order->refund_status);

        // Buyer refund stats: refunded = 50,000, pending = 30,000 (no double counting!)
        $this->actingAs($customer)
            ->get(route('refunds.index'))
            ->assertOk()
            ->assertViewHas('stats', fn (array $stats): bool => (float) $stats['total_refunded_rp'] === 50000.0
                && (float) $stats['pending_payout_rp'] === 30000.0);
    }

    public function test_t1_cross_umkm_bundle_requires_partner_approval_before_purchase(): void
    {
        $customer = User::factory()->create();
        $businessA = BusinessProfile::factory()->create();
        $businessB = BusinessProfile::factory()->create();
        $productA = Product::factory()->create(['business_id' => $businessA->id, 'price' => 40000, 'stock' => 5]);
        $productB = Product::factory()->create(['business_id' => $businessB->id, 'price' => 60000, 'stock' => 5]);

        $this->actingAs($businessA->user)->post(route('umkm.bundles.store'), [
            'name' => 'Paket Kolaborasi',
            'partner_business_id' => $businessB->id,
            'bundle_price' => 90000,
            'product_ids' => [$productA->id, $productB->id],
        ])->assertRedirect();

        $bundle = ProductBundle::query()->firstOrFail();
        $this->assertFalse($bundle->is_active);
        $this->assertFalse($bundle->hasAllItemsApproved());

        // Cannot add to cart while partner hasn't approved
        $this->actingAs($customer)->post(route('bundles.cart', $bundle))->assertNotFound();

        $partnerItem = ProductBundleItem::query()
            ->where('product_bundle_id', $bundle->id)
            ->where('product_id', $productB->id)
            ->firstOrFail();

        $this->assertSame(ProductBundleItem::APPROVAL_PENDING, $partnerItem->approval_status);

        // Partner approves -> bundle activates and becomes purchasable
        $this->actingAs($businessB->user)
            ->patch(route('umkm.bundles.items.approve', $partnerItem))
            ->assertRedirect();

        $bundle->refresh();
        $this->assertTrue($bundle->is_active);
        $this->assertTrue($bundle->hasAllItemsApproved());

        $this->actingAs($customer)
            ->post(route('bundles.cart', $bundle))
            ->assertRedirect(route('cart.index'));
    }

    public function test_t2_event_voucher_without_participants_is_not_eligible_for_any_business(): void
    {
        $business = BusinessProfile::factory()->create();
        $eventVoucher = Voucher::create([
            'business_id' => null,
            'is_event' => true,
            'code' => 'EMPTYEVENT',
            'name' => 'Event Tanpa Peserta',
            'type' => Voucher::TYPE_FIXED,
            'value' => 10000,
            'min_order' => 0,
            'is_active' => true,
        ]);

        $this->assertFalse($eventVoucher->isEligibleForBusiness($business->id));
    }

    public function test_t3_voucher_edit_preserves_fields_not_submitted(): void
    {
        $business = BusinessProfile::factory()->create();
        $voucher = Voucher::create([
            'business_id' => $business->id,
            'code' => 'KEEPFIELDS',
            'name' => 'Promo Awal',
            'type' => Voucher::TYPE_PERCENT,
            'value' => 10,
            'min_order' => 50000,
            'max_discount' => 25000,
            'usage_limit' => 30,
            'per_user_limit' => 2,
            'ends_at' => now()->addDays(10)->startOfDay(),
            'is_active' => true,
        ]);

        $this->actingAs($business->user)->patch(route('umkm.vouchers.update', $voucher), [
            'name' => 'Promo Baru',
            'value' => 15,
        ])->assertRedirect();

        $voucher->refresh();
        $this->assertSame('Promo Baru', $voucher->name);
        $this->assertEquals(15.0, (float) $voucher->value);
        $this->assertEquals(50000.0, (float) $voucher->min_order);
        $this->assertEquals(25000.0, (float) $voucher->max_discount);
        $this->assertSame(30, $voucher->usage_limit);
        $this->assertSame(2, $voucher->per_user_limit);
        $this->assertNotNull($voucher->ends_at);
    }

    public function test_t4_voucher_discount_is_frozen_on_order_creation_and_restores_quota_on_full_cancel(): void
    {
        $customer = User::factory()->create();
        $businessA = BusinessProfile::factory()->create();
        $businessB = BusinessProfile::factory()->create();
        $productA = Product::factory()->create(['business_id' => $businessA->id, 'price' => 60000, 'stock' => 5]);
        $productB = Product::factory()->create(['business_id' => $businessB->id, 'price' => 40000, 'stock' => 5]);

        $voucher = Voucher::create([
            'business_id' => null,
            'code' => 'FROZEN20',
            'name' => 'Diskon 20rb',
            'type' => Voucher::TYPE_FIXED,
            'value' => 20000,
            'min_order' => 80000,
            'usage_limit' => 5,
            'per_user_limit' => 1,
            'is_active' => true,
        ]);

        $this->actingAs($customer)->post(route('cart.store', $productA), ['quantity' => 1]);
        $this->actingAs($customer)->post(route('cart.store', $productB), ['quantity' => 1]);
        $this->actingAs($customer)->post(route('cart.voucher.apply'), ['voucher_code' => 'FROZEN20']);
        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'transfer',
            'delivery_method' => 'pickup',
        ])->assertRedirect();

        $order = Order::query()->firstOrFail();
        $this->assertEquals(20000.0, (float) $order->discount_amount);
        $this->assertEquals(80000.0, (float) $order->total);
        $this->assertSame(1, $voucher->fresh()->used_count);

        // Voucher is now deactivated/expired AFTER order creation
        $voucher->update(['is_active' => false, 'ends_at' => now()->subDay()]);

        // Partial cancel of businessB (40% of 100,000) keeps proportional snapshot discount (12,000)
        $this->actingAs($businessB->user)->patch(route('umkm.orders.status', $order), [
            'status' => Order::STATUS_CANCELLED,
        ])->assertRedirect();

        $order->refresh();
        $this->assertEquals(12000.0, (float) $order->discount_amount);
        $this->assertEquals(48000.0, (float) $order->total);
        $this->assertSame(1, $voucher->fresh()->used_count);

        // Full cancel restores quota
        $this->actingAs($businessA->user)->patch(route('umkm.orders.status', $order), [
            'status' => Order::STATUS_CANCELLED,
        ])->assertRedirect();

        $this->assertSame(Order::STATUS_CANCELLED, $order->fresh()->status);
        $this->assertSame(0, $voucher->fresh()->used_count);
    }

    public function test_t5_preview_discount_equals_final_order_discount_including_cross_umkm_bundle(): void
    {
        $customer = User::factory()->create();
        $businessA = BusinessProfile::factory()->create();
        $businessB = BusinessProfile::factory()->create();
        $productA = Product::factory()->create(['business_id' => $businessA->id, 'price' => 50000, 'stock' => 5]);
        $productB = Product::factory()->create(['business_id' => $businessB->id, 'price' => 50000, 'stock' => 5]);

        $bundle = ProductBundle::create([
            'business_id' => $businessA->id,
            'partner_business_id' => $businessB->id,
            'name' => 'Paket Preview Sama',
            'slug' => 'paket-preview-sama',
            'bundle_price' => 80000,
            'is_active' => true,
        ]);
        ProductBundleItem::create([
            'product_bundle_id' => $bundle->id,
            'product_id' => $productA->id,
            'quantity' => 1,
            'approval_status' => ProductBundleItem::APPROVAL_APPROVED,
        ]);
        ProductBundleItem::create([
            'product_bundle_id' => $bundle->id,
            'product_id' => $productB->id,
            'quantity' => 1,
            'approval_status' => ProductBundleItem::APPROVAL_APPROVED,
        ]);

        // Store-specific voucher on Business A (eligible share = 40,000 of 80,000)
        Voucher::create([
            'business_id' => $businessA->id,
            'code' => 'TOKOA50',
            'name' => 'Diskon 50% Toko A',
            'type' => Voucher::TYPE_PERCENT,
            'value' => 50,
            'min_order' => 30000,
            'is_active' => true,
        ]);

        $this->actingAs($customer)->post(route('bundles.cart', $bundle));
        $this->actingAs($customer)->post(route('cart.voucher.apply'), ['voucher_code' => 'TOKOA50']);

        $previewResponse = $this->actingAs($customer)->get(route('checkout.index'))->assertOk();
        $previewDiscount = (float) $previewResponse->viewData('discount');
        $this->assertEquals(20000.0, $previewDiscount);

        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'transfer',
            'delivery_method' => 'pickup',
        ])->assertRedirect();

        $order = Order::query()->firstOrFail();
        $this->assertEquals($previewDiscount, (float) $order->discount_amount);
        $this->assertEquals(60000.0, (float) $order->total);
    }

    public function test_t6_dispute_refund_only_restocks_after_umkm_confirms_return_received(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id, 'price' => 45000, 'stock' => 10]);

        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 2]);
        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'transfer',
            'delivery_method' => 'pickup',
        ]);

        $order = Order::query()->firstOrFail();
        $part = $order->orderBusinesses()->firstOrFail();
        $part->update(['payment_status' => OrderBusiness::PAYMENT_PAID, 'status' => Order::STATUS_SHIPPED]);
        $order->update(['payment_status' => Order::PAYMENT_PAID, 'status' => Order::STATUS_SHIPPED]);

        $this->assertSame(8, $product->fresh()->stock);

        $this->actingAs($customer)->post(route('orders.disputes.store', [$order, $part]), [
            'reason' => 'tidak_sesuai',
            'resolution_type' => 'refund',
            'description' => 'Produk yang dikirim salah warna.',
        ])->assertRedirect();

        $dispute = OrderDispute::query()->firstOrFail();

        $this->actingAs($admin)->patch(route('admin.disputes.refund', $dispute), [
            'admin_note' => 'Setuju refund.',
        ])->assertRedirect();

        // Stock must NOT be restocked yet!
        $this->assertSame(8, $product->fresh()->stock);

        // UMKM confirms return received -> stock restocked to 10
        $this->actingAs($business->user)
            ->post(route('umkm.orders.disputes.return-received', [$order, $dispute]))
            ->assertRedirect();

        $this->assertSame(10, $product->fresh()->stock);
        $this->assertNotNull($dispute->fresh()->return_received_at);
    }

    public function test_t11_per_part_expiry_cancels_overdue_waiting_part_without_stalling_paid_part(): void
    {
        $customer = User::factory()->create();
        $businessA = BusinessProfile::factory()->create();
        $businessB = BusinessProfile::factory()->create();
        $productA = Product::factory()->create(['business_id' => $businessA->id, 'price' => 30000, 'stock' => 5]);
        $productB = Product::factory()->create(['business_id' => $businessB->id, 'price' => 40000, 'stock' => 5]);

        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'status' => Order::STATUS_PROCESSING,
            'payment_method' => 'transfer',
            'payment_status' => Order::PAYMENT_PARTIAL,
            'payment_deadline_at' => now()->subMinute(),
            'total' => 70000,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'business_id' => $businessA->id,
            'product_id' => $productA->id,
            'name' => $productA->name,
            'quantity' => 1,
            'price' => 30000,
            'subtotal' => 30000,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'business_id' => $businessB->id,
            'product_id' => $productB->id,
            'name' => $productB->name,
            'quantity' => 1,
            'price' => 40000,
            'subtotal' => 40000,
        ]);

        $partA = OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $businessA->id,
            'status' => Order::STATUS_PROCESSING,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
        ]);
        $partB = OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $businessB->id,
            'status' => Order::STATUS_PENDING,
            'payment_status' => OrderBusiness::PAYMENT_WAITING,
            'payment_proof' => 'payment-proofs/late.jpg',
        ]);

        // FR-39: konfirmasi pembayaran oleh UMKM sudah dihapus. Upaya
        // membayar bagian yang sudah lewat deadline via simulasi gateway
        // tidak boleh menghidupkan bagian itu — bagian kedaluwarsa
        // dibatalkan dan pesanan lunas sebagian tetap berjalan.
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('umkm.orders.payment.confirm'));

        $this->actingAs($customer)
            ->post(route('orders.gateway-simulation.pay', $order), [
                'channel' => 'qris',
                'outcome' => 'success',
            ])
            ->assertRedirect(route('orders.show', $order));

        $this->assertNotSame(OrderBusiness::PAYMENT_PAID, $partB->fresh()->payment_status);
        $this->assertFalse((bool) $partB->fresh()->paid_via_simulation);

        $this->artisan('orders:expire-unpaid')->assertSuccessful();

        $this->assertSame(Order::STATUS_PROCESSING, $partA->fresh()->status);
        $this->assertSame(Order::STATUS_CANCELLED, $partB->fresh()->status);
        $this->assertNotNull($partB->fresh()->expired_at);
        $this->assertSame(6, $productB->fresh()->stock);
        $this->assertSame(Order::STATUS_PROCESSING, $order->fresh()->status);
        $this->assertSame(Order::PAYMENT_PAID, $order->fresh()->payment_status);
    }

    public function test_s11_admin_moderated_product_cannot_be_reactivated_by_umkm(): void
    {
        $admin = User::factory()->admin()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id, 'status' => Product::STATUS_ACTIVE]);

        $this->actingAs($admin)->patch(route('admin.products.toggle', $product), [
            'moderation_reason' => 'Melanggar ketentuan produk.',
        ])->assertRedirect();

        $product->refresh();
        $this->assertSame(Product::STATUS_INACTIVE, $product->status);
        $this->assertSame('Melanggar ketentuan produk.', $product->moderation_reason);

        // UMKM tries to reactivate -> rejected
        $this->actingAs($business->user)->patch(route('umkm.products.update', $product), [
            'name' => $product->name,
            'category_id' => $product->category_id,
            'price' => $product->price,
            'stock' => $product->stock,
            'status' => Product::STATUS_ACTIVE,
        ])->assertSessionHasErrors('status');

        $this->assertSame(Product::STATUS_INACTIVE, $product->fresh()->status);

        // UMKM edits description while keeping inactive -> moderation_reason preserved
        $this->actingAs($business->user)->patch(route('umkm.products.update', $product), [
            'name' => $product->name,
            'category_id' => $product->category_id,
            'description' => 'Deskripsi diperbaiki',
            'price' => $product->price,
            'stock' => $product->stock,
            'status' => Product::STATUS_INACTIVE,
        ])->assertRedirect();

        $this->assertSame('Melanggar ketentuan produk.', $product->fresh()->moderation_reason);
    }

    public function test_s15_email_verification_route_works_and_verifies_user(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email_verified_at' => null]);

        $verifyUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['user' => $user->id, 'hash' => sha1($user->email)],
        );

        $this->actingAs($user)
            ->post(route('verification.send'))
            ->assertRedirect();

        $this->actingAs($user)
            ->get($verifyUrl)
            ->assertRedirect(route('profile.edit'));

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_sandbox_order_creates_no_real_refund_due_and_is_excluded_from_revenue_stats(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id, 'price' => 50000, 'stock' => 5]);

        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 1]);
        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'sandbox',
            'delivery_method' => 'pickup',
        ])->assertRedirect();

        $order = Order::query()->firstOrFail();
        $this->assertTrue($order->is_sandbox);

        $this->actingAs($customer)->post(route('orders.sandbox.simulate', $order), [
            'channel' => 'qris',
            'outcome' => 'success',
        ])->assertRedirect();

        $this->actingAs($business->user)->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_PROCESSING]);
        $this->actingAs($business->user)->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_SHIPPED]);
        $this->actingAs($business->user)->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_COMPLETED]);

        // Admin & UMKM revenue stats must exclude sandbox order (0.0)
        $this->actingAs($business->user)
            ->get(route('umkm.transactions.index'))
            ->assertOk()
            ->assertViewHas('summary', fn (array $summary): bool => (float) $summary['gross'] === 0.0);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('stats', fn (array $stats): bool => (float) $stats['revenue'] === 0.0);

        // Cancelling/refunding a sandbox order creates NO real refund_due
        $part = $order->orderBusinesses()->firstOrFail();
        $service = app(OrderService::class);
        $createdRealRefund = $service->refundDisputedPart($order, $part, 'tidak_sesuai');

        $this->assertFalse($createdRealRefund);
        $this->assertEquals(0.0, (float) $order->fresh()->refund_due);
        $this->assertEquals(0.0, (float) $part->fresh()->refund_due);
    }

    public function test_s10_s13_s16_s23_address_reverification_review_sync_and_chat_context(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $businessA = BusinessProfile::factory()->create([
            'payment_provider' => 'BCA',
            'payment_account_number' => '111222333',
            'payment_account_holder' => 'Owner A',
        ]);
        $businessB = BusinessProfile::factory()->create();
        $productA = Product::factory()->create(['business_id' => $businessA->id, 'price' => 40000, 'stock' => 5]);

        // S10: address_id enforces stored address text
        $address = UserAddress::create([
            'user_id' => $customer->id,
            'label' => 'Rumah',
            'recipient_name' => 'Budi',
            'phone' => '0812345',
            'address' => 'Jl. Pajajaran No. 10',
            'city' => 'Bogor',
            'is_default' => true,
        ]);

        $this->actingAs($customer)->post(route('cart.store', $productA), ['quantity' => 1]);
        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'transfer',
            'delivery_method' => 'delivery',
            'address_id' => $address->id,
            'shipping_address' => 'Alamat palsu yang tidak cocok',
        ])->assertRedirect();

        $orderA = Order::query()->firstOrFail();
        $this->assertStringContainsString('Jl. Pajajaran No. 10', (string) $orderA->shipping_address);

        // S13: Changing approved business payment details queues pending_profile_changes until admin approves
        $this->actingAs($businessA->user)->patch(route('umkm.settings.update'), [
            'name' => $businessA->name,
            'category_id' => $businessA->category_id,
            'city' => $businessA->city,
            'phone' => $businessA->phone,
            'target_margin' => 25,
            'payment_provider' => 'Mandiri',
            'payment_account_number' => '999888777',
            'payment_account_holder' => 'Owner Baru',
        ])->assertRedirect();

        $businessA->refresh();
        $this->assertSame('111222333', $businessA->payment_account_number);
        $this->assertSame('999888777', $businessA->pending_profile_changes['payment_account_number'] ?? null);

        $this->actingAs($admin)->patch(route('admin.businesses.approve', $businessA))->assertRedirect();
        $this->assertSame('999888777', $businessA->fresh()->payment_account_number);
        $this->assertNull($businessA->fresh()->pending_profile_changes);

        // S16: Deleting review updates product & business rating_avg
        $review = Review::create([
            'order_id' => $orderA->id,
            'product_id' => $productA->id,
            'business_id' => $businessA->id,
            'user_id' => $customer->id,
            'rating' => 5,
            'comment' => 'Mantap',
        ]);
        $businessA->syncCachedMetrics();
        $productA->update(['rating_avg' => 5]);

        $this->actingAs($admin)->delete(route('admin.reviews.destroy', $review))->assertRedirect();
        $this->assertEquals(0.0, (float) $businessA->fresh()->rating_avg);
        $this->assertEquals(0.0, (float) $productA->fresh()->rating_avg);

        // S23: Chat order context filtered to business's own orders
        $conversationB = Conversation::create([
            'user_id' => $customer->id,
            'business_id' => $businessB->id,
            'last_message_at' => now(),
        ]);

        $this->actingAs($customer)->post(route('chat.store', $conversationB), [
            'body' => 'Halo toko B',
            'order_id' => $orderA->id, // belongs to businessA, NOT businessB!
        ])->assertRedirect();

        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversationB->id,
            'order_id' => null,
        ]);
    }

    public function test_uat_live_fixes_chat_route_sandbox_defaults_dashboard_metrics_review_lock_and_variant_stock(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $business = BusinessProfile::factory()->create([
            'payment_qris_image' => 'qris/real-store-qr.png',
        ]);
        $product = Product::factory()->create([
            'business_id' => $business->id,
            'price' => 50000,
            'stock' => 20, // base stock 20 vs active variant stock 7
        ]);
        $variant = \App\Models\ProductVariant::create([
            'product_id' => $product->id,
            'name' => 'Varian Hemat',
            'sku' => 'VH-7',
            'price' => 50000,
            'stock' => 7,
            'is_active' => true,
        ]);

        // #23 Chat routes moved away from InfinityFree-blocked /chat -> /pesan & accessible to both roles
        $this->assertTrue(\Illuminate\Support\Facades\Route::has('chat.index'));
        $this->assertStringContainsString('/pesan', route('chat.index'));

        $conversation = Conversation::create([
            'user_id' => $customer->id,
            'business_id' => $business->id,
            'last_message_at' => now(),
        ]);

        $this->actingAs($customer)->get(route('chat.index'))->assertOk();
        $this->actingAs($customer)->get(route('chat.show', $conversation))->assertOk();
        $this->actingAs($business->user)->get(route('chat.index'))->assertOk();
        $this->actingAs($business->user)->get(route('chat.show', $conversation))->assertOk();

        // #24 FR-39: simulasi gateway adalah metode prabayar utama (terpilih
        // secara default) dengan bahasa simulasi gateway, transfer manual
        // tidak ditawarkan, dan QRIS toko asli tidak pernah dirender.
        $this->assertTrue((bool) config('payment.sandbox_enabled'));
        $this->actingAs($customer)->post(route('cart.store', $product), [
            'variant_id' => $variant->id,
            'quantity' => 1,
        ]);
        $checkoutHtml = $this->actingAs($customer)
            ->get(route('checkout.index'))
            ->assertOk()
            ->assertSee('RANAYA Pay (Simulasi Gateway — Demo)')
            ->assertSee('Simulasi gateway — bukan dana asli')
            ->assertDontSee('value="transfer"', false)
            ->assertDontSee('Mode demo — tanpa pembayaran asli')
            ->getContent();

        // FR-42: tidak ada radio pembayaran terpilih secara default —
        // simulasi berlabel demo tetapi pembeli memilih sendiri.
        $this->assertDoesNotMatchRegularExpression('/name="payment_method" value="sandbox"[^>]*\bchecked\b/', $checkoutHtml);
        $this->assertDoesNotMatchRegularExpression('/name="payment_method" value="cod"[^>]*\bchecked\b/', $checkoutHtml);

        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'sandbox',
            'delivery_method' => 'pickup',
        ])->assertRedirect();

        $sandboxOrder = Order::query()->where('payment_method', 'sandbox')->latest('id')->firstOrFail();
        $this->actingAs($customer)
            ->get(route('orders.sandbox', $sandboxOrder))
            ->assertOk()
            ->assertDontSee('real-store-qr.png')
            ->assertDontSee('QRIS Toko');

        // #25 Order-level refund flag syncs properly to refunded and moves across admin filters
        $paidOrder = Order::factory()->create([
            'user_id' => $customer->id,
            'status' => Order::STATUS_PROCESSING,
            'payment_method' => 'transfer',
            'is_sandbox' => false,
            'payment_status' => Order::PAYMENT_PAID,
            'total' => 75000,
        ]);
        OrderItem::create([
            'order_id' => $paidOrder->id,
            'business_id' => $business->id,
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => 1,
            'price' => 75000,
            'subtotal' => 75000,
        ]);
        $paidPart = OrderBusiness::create([
            'order_id' => $paidOrder->id,
            'business_id' => $business->id,
            'status' => Order::STATUS_PROCESSING,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
            'seller_net_amount' => 0, // legacy row before migration!
            'platform_fee' => 0,
        ]);

        // #26 Dashboard & UMKM revenue cards are NOT Rp0 on paid non-sandbox orders (even legacy seller_net_amount = 0)
        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('stats', fn (array $stats): bool => (float) $stats['revenue'] === 75000.0
                && (float) $stats['netUmkmRevenue'] === 75000.0
                && (float) $stats['platformFeePercent'] === 0.0);

        $this->actingAs($business->user)
            ->get(route('umkm.transactions.index'))
            ->assertOk()
            ->assertViewHas('summary', fn (array $summary): bool => (float) $summary['gross'] === 75000.0
                && (float) $summary['net'] === 75000.0);

        $this->actingAs($business->user)->patch(route('umkm.orders.status', $paidOrder), ['status' => Order::STATUS_CANCELLED]);
        $this->actingAs($admin)->get(route('admin.orders.index', ['refund' => 'pending']))->assertSee($paidOrder->code);
        $this->actingAs($business->user)->patch(route('umkm.orders.refunded', $paidOrder), ['refund_reference' => 'TRF-DONE-25']);

        $this->assertSame(Order::REFUND_REFUNDED, $paidOrder->fresh()->refund_status);
        $this->actingAs($admin)->get(route('admin.orders.index', ['refund' => 'pending']))->assertDontSee($paidOrder->code);
        $this->actingAs($admin)->get(route('admin.orders.index', ['refund' => 'refunded']))->assertSee($paidOrder->code);

        // #27 Completed order show page protects open review dialog from polling reloads
        $completedOrder = Order::factory()->create([
            'user_id' => $customer->id,
            'status' => Order::STATUS_COMPLETED,
            'payment_method' => 'transfer',
            'is_sandbox' => false,
            'payment_status' => Order::PAYMENT_PAID,
            'total' => 50000,
        ]);
        OrderItem::create([
            'order_id' => $completedOrder->id,
            'business_id' => $business->id,
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => 1,
            'price' => 50000,
            'subtotal' => 50000,
        ]);
        OrderBusiness::create([
            'order_id' => $completedOrder->id,
            'business_id' => $business->id,
            'status' => Order::STATUS_COMPLETED,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
        ]);

        $this->actingAs($customer)
            ->get(route('orders.show', $completedOrder))
            ->assertOk()
            ->assertSee('ranaya_review_open_', false)
            ->assertSee('data-keep-open-on-poll', false);

        // #28 Dashboard variant stock matches product totalStock() (7 instead of base stock 20)
        $variantOnlyProduct = Product::factory()->create([
            'business_id' => $business->id,
            'name' => 'Produk Varian Stok 7',
            'price' => 40000,
            'stock' => 20,
        ]);
        \App\Models\ProductVariant::create([
            'product_id' => $variantOnlyProduct->id,
            'name' => 'Ukuran S',
            'sku' => 'VS-7',
            'price' => 40000,
            'stock' => 7,
            'is_active' => true,
        ]);

        $this->actingAs($business->user)
            ->get(route('umkm.dashboard'))
            ->assertOk()
            ->assertSee('Stok 7')
            ->assertDontSee('Stok 20');
    }

    public function test_demo_seeder_two_umkm_login_shortcuts_and_cross_umkm_privacy(): void
    {
        $this->seed();

        // #29 & #31 Strictly 2 approved demo UMKM accounts with >= 6 products each (>= 12 total, >= 1 variant each)
        $approvedBusinesses = BusinessProfile::query()
            ->with(['user', 'products.variants'])
            ->where('status', BusinessProfile::STATUS_APPROVED)
            ->get();

        $this->assertCount(2, $approvedBusinesses);
        $emails = $approvedBusinesses->pluck('user.email')->sort()->values()->all();
        $this->assertSame(['umkm2@ranaya.id', 'umkm@ranaya.id'], $emails);

        foreach ($approvedBusinesses as $biz) {
            $activeProducts = $biz->products->where('status', Product::STATUS_ACTIVE);
            $this->assertGreaterThanOrEqual(6, $activeProducts->count());
            $this->assertGreaterThanOrEqual(1, $activeProducts->filter(fn ($p) => $p->variants->isNotEmpty())->count());
        }

        // #30 Login page exposes clickable 1-click demo cards for all 4 accounts
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('customer@ranaya.id')
            ->assertSee('umkm@ranaya.id')
            ->assertSee('umkm2@ranaya.id')
            ->assertSee('admin@ranaya.id')
            ->assertSee('Rina Hampers')
            ->assertSee('Kopi &amp; Kue Cipaku', false)
            ->assertSee('fillDemo(', false);

        // #32 Cross-UMKM privacy & mixed 2-UMKM cart distance shipping
        $customer = User::query()->where('email', 'customer@ranaya.id')->firstOrFail();
        $umkm1 = $approvedBusinesses->first(fn ($b) => $b->user->email === 'umkm@ranaya.id');
        $umkm2 = $approvedBusinesses->first(fn ($b) => $b->user->email === 'umkm2@ranaya.id');

        $prod1 = $umkm1->products()->where('status', Product::STATUS_ACTIVE)->firstOrFail();
        $prod2 = $umkm2->products()->where('status', Product::STATUS_ACTIVE)->firstOrFail();

        $address = $customer->addresses()->firstOrFail();
        $service = app(OrderService::class);

        $order1 = Order::factory()->create(['user_id' => $customer->id, 'payment_method' => 'transfer', 'total' => $prod1->price]);
        OrderItem::create([
            'order_id' => $order1->id,
            'business_id' => $umkm1->id,
            'product_id' => $prod1->id,
            'name' => $prod1->name,
            'quantity' => 1,
            'price' => $prod1->price,
            'subtotal' => $prod1->price,
        ]);
        $part1 = OrderBusiness::create([
            'order_id' => $order1->id,
            'business_id' => $umkm1->id,
            'status' => Order::STATUS_PENDING,
            'payment_status' => OrderBusiness::PAYMENT_WAITING,
            'payment_proof' => 'payment-proofs/secret1.jpg',
        ]);

        // UMKM-2 cannot view/update/confirm payment or view proof of UMKM-1's order
        $this->actingAs($umkm2->user)->get(route('umkm.orders.show', $order1))->assertForbidden();
        $this->actingAs($umkm2->user)->patch(route('umkm.orders.status', $order1), ['status' => Order::STATUS_PROCESSING])->assertForbidden();
        $this->actingAs($umkm2->user)->get(route('orders.proof.show', [$order1, $part1]))->assertForbidden();

        // Mixed 2-UMKM cart yields 2 parts with independent distance-based shipping
        $fee1 = $service->shippingFeeFor('transfer', 'delivery', $umkm1, $address);
        $fee2 = $service->shippingFeeFor('transfer', 'delivery', $umkm2, $address);
        $this->assertGreaterThanOrEqual(8000.0, $fee1);
        $this->assertGreaterThanOrEqual(8000.0, $fee2);
    }
}
