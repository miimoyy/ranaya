<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderDispute;
use App\Models\OrderItem;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class EnterpriseMarketplaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_sandbox_payment_direct_to_umkm_with_configurable_commission_and_confirmation(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create([
            'payment_provider' => 'BCA',
            'payment_account_number' => '1234567890',
            'payment_account_holder' => 'Rina Hampers',
        ]);
        $product = Product::factory()->create([
            'business_id' => $business->id,
            'price' => 100000,
            'stock' => 10,
        ]);
        $variant = ProductVariant::factory()->create([
            'product_id' => $product->id,
            'name' => 'Box Eksklusif',
            'price' => 120000,
            'stock' => 5,
        ]);

        // Admin sets commission fee rate to 10%
        $this->actingAs($admin)
            ->patch(route('admin.settings.update'), [
                'platform_fee_percent' => 10,
                'shipping_base_fee' => 8000,
                'shipping_per_km_fee' => 2000,
            ])
            ->assertRedirect();

        $voucher = Voucher::factory()->create([
            'code' => 'HEMAT20',
            'type' => Voucher::TYPE_FIXED,
            'value' => 20000,
            'min_order' => 50000,
        ]);

        $this->actingAs($customer)
            ->post(route('cart.store', $product), ['variant_id' => $variant->id, 'quantity' => 2])
            ->assertRedirect();

        $this->actingAs($customer)
            ->post(route('cart.voucher.apply'), ['voucher_code' => $voucher->code])
            ->assertRedirect();

        $this->actingAs($customer)
            ->post(route('checkout.store'), [
                'payment_method' => 'sandbox',
                'delivery_method' => 'pickup',
            ])
            ->assertRedirect();

        $order = Order::query()->firstOrFail();

        // 2 * 120.000 - 20.000 voucher = 220.000; 10% platform commission = 22.000; UMKM net = 198.000
        $this->assertEquals(220000, (float) $order->total);
        $this->assertSame('HEMAT20', $order->voucher_code);
        $this->assertSame(3, $variant->fresh()->stock);

        $part = $order->orderBusinesses()->firstOrFail();
        $this->assertEquals(10.0, (float) $part->platform_fee_percent);
        $this->assertEquals(22000.0, (float) $part->platform_fee);
        $this->assertEquals(198000.0, (float) $part->seller_net_amount);

        $this->actingAs($customer)
            ->post(route('orders.sandbox.simulate', $order), [
                'channel' => 'qris',
                'outcome' => 'success',
            ])
            ->assertRedirect(route('orders.show', $order));

        $order->refresh();
        $this->assertSame(Order::PAYMENT_PAID, $order->payment_status);

        $this->actingAs($business->user)
            ->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_PROCESSING])
            ->assertRedirect();

        $this->actingAs($business->user)
            ->patch(route('umkm.orders.status', $order), [
                'status' => Order::STATUS_SHIPPED,
                'courier_name' => 'Kurir Toko',
                'tracking_number' => 'RNY-RESI-99',
            ])
            ->assertRedirect();

        $this->actingAs($customer)
            ->post(route('orders.confirm-receipt', [$order, $part]))
            ->assertRedirect();

        $this->assertSame(Order::STATUS_COMPLETED, $order->fresh()->status);

        $this->actingAs($business->user)
            ->get(route('umkm.orders.show', $order))
            ->assertOk()
            ->assertSee('10,0%')
            ->assertSee('Rp 22.000')
            ->assertSee('Rp 198.000');
    }

    public function test_partial_cancellation_recalculates_order_total_and_records_refund_due_when_paid(): void
    {
        $customer = User::factory()->create();
        $businessA = BusinessProfile::factory()->create();
        $businessB = BusinessProfile::factory()->create();
        $productA = Product::factory()->create(['business_id' => $businessA->id, 'price' => 100000, 'stock' => 10]);
        $productB = Product::factory()->create(['business_id' => $businessB->id, 'price' => 50000, 'stock' => 10]);

        // FR-39: refund_due uang nyata hanya lahir dari pesanan transfer
        // lama. Fixture dibangun langsung di DB sebagai pesanan lama yang
        // sudah lunas nyata (bukti terisi, bukan simulasi).
        $order = Order::create([
            'user_id' => $customer->id,
            'code' => 'RNY-PARTIAL-LEGACY',
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'transfer',
            'is_sandbox' => false,
            'payment_status' => Order::PAYMENT_PAID,
            'paid_at' => now()->subHour(),
            'delivery_method' => 'pickup',
            'total' => 150000,
        ]);

        foreach ([[$businessA, $productA, 100000], [$businessB, $productB, 50000]] as [$business, $product, $amount]) {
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

            OrderBusiness::create([
                'order_id' => $order->id,
                'business_id' => $business->id,
                'status' => Order::STATUS_PENDING,
                'payment_status' => OrderBusiness::PAYMENT_PAID,
                'payment_proof' => 'payment-proofs/bukti-'.$business->id.'.jpg',
                'paid_via_simulation' => false,
            ]);
        }

        $this->assertEquals(150000, (float) $order->total);

        $this->actingAs($businessA->user)
            ->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_CANCELLED])
            ->assertRedirect();

        $order->refresh();
        $this->assertEquals(50000, (float) $order->total);
        $this->assertEquals(100000, (float) $order->refund_due);
        $this->assertSame(Order::REFUND_PENDING, $order->refund_status);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)
            ->patch(route('admin.orders.refunded', $order))
            ->assertRedirect();

        $this->assertSame(Order::REFUND_REFUNDED, $order->fresh()->refund_status);
    }

    public function test_dispute_resolution_refunds_customer_and_restocks_items(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id, 'price' => 80000, 'stock' => 5]);

        // FR-39: sengketa refund uang nyata memakai pesanan transfer lama
        // yang dibangun langsung di DB (lunas nyata, bukti terisi).
        $order = Order::create([
            'user_id' => $customer->id,
            'code' => 'RNY-DISPUTE-LEGACY',
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'transfer',
            'is_sandbox' => false,
            'payment_status' => Order::PAYMENT_PAID,
            'paid_at' => now()->subHour(),
            'delivery_method' => 'pickup',
            'total' => 80000,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => 1,
            'price' => 80000,
            'subtotal' => 80000,
        ]);
        $product->decrement('stock'); // stok berkurang seperti saat checkout
        $part = OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'status' => Order::STATUS_PENDING,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
            'payment_proof' => 'payment-proofs/bukti.jpg',
            'paid_via_simulation' => false,
        ]);
        $this->assertFalse($part->isSimulationPaid());

        $this->actingAs($business->user)->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_PROCESSING]);
        $this->actingAs($business->user)->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_SHIPPED]);

        $this->actingAs($customer)->post(route('orders.disputes.store', [$order, $part]), [
            'reason' => 'tidak_sesuai',
            'resolution_type' => 'refund',
            'description' => 'Varian pesanan tidak sesuai permintaan.',
            'refund_method' => 'bank_transfer',
            'refund_provider' => 'BCA',
            'refund_account_number' => '8810123456',
            'refund_account_holder' => $customer->name,
        ])->assertRedirect();

        $dispute = OrderDispute::query()->firstOrFail();
        $this->assertSame('BCA', $dispute->refund_provider);
        $this->assertSame('8810123456', $dispute->refund_account_number);

        $this->actingAs($business->user)->post(route('umkm.orders.disputes.respond', [$order, $dispute]), [
            'seller_response' => 'Mohon maaf, kami setuju pengembalian dana.',
        ])->assertRedirect();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->patch(route('admin.disputes.refund', $dispute), [
            'admin_note' => 'Refund disetujui sesuai bukti.',
        ])->assertRedirect();

        $this->assertSame(OrderDispute::STATUS_RESOLVED_REFUND, $dispute->fresh()->status);
        $this->assertEquals(80000, (float) $order->fresh()->refund_due);
        // T6: Stock stays 4 until UMKM confirms return_received
        $this->assertSame(4, $product->fresh()->stock);

        $this->actingAs($business->user)->post(route('umkm.orders.disputes.return-received', [$order, $dispute]))
            ->assertRedirect();

        $this->assertSame(5, $product->fresh()->stock);
    }

    public function test_customer_profile_address_wishlist_chat_and_password_reset(): void
    {
        $customer = User::factory()->create(['email' => 'buyer@example.com']);
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id]);

        $this->actingAs($customer)->post(route('addresses.store'), [
            'label' => 'Rumah',
            'recipient_name' => 'Ani',
            'phone' => '08123456789',
            'address' => 'Jl. Merdeka No. 1',
            'city' => 'kota bogor',
            'latitude' => -6.5950,
            'longitude' => 106.8166,
            'is_default' => 1,
        ])->assertRedirect();

        $this->assertDatabaseHas('user_addresses', [
            'user_id' => $customer->id,
            'city' => 'Bogor',
        ]);

        $this->actingAs($customer)->post(route('wishlist.toggle', $product))->assertRedirect();
        $this->assertDatabaseHas('wishlists', ['user_id' => $customer->id, 'product_id' => $product->id]);

        $this->actingAs($customer)->post(route('businesses.follow', $business))->assertRedirect();
        $this->assertDatabaseHas('business_follows', ['user_id' => $customer->id, 'business_id' => $business->id]);

        $this->actingAs($customer)->post(route('chat.start', $business))->assertRedirect();
        $conv = Conversation::query()->firstOrFail();

        $this->actingAs($customer)->post(route('chat.store', $conv), ['body' => 'Halo, stok ready?'])->assertRedirect();
        $this->actingAs($business->user)->post(route('chat.store', $conv), ['body' => 'Ready kak, silakan dipesan.'])->assertRedirect();
        $this->assertDatabaseCount('messages', 2);

        $this->actingAs($customer)->post(route('logout'));

        $this->post(route('password.email'), ['email' => 'buyer@example.com'])->assertSessionHas('demo_reset_url');
        $rawToken = 'test-reset-token-123';
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => 'buyer@example.com'],
            ['token' => Hash::make($rawToken), 'created_at' => now()],
        );

        $this->post(route('password.update'), [
            'token' => $rawToken,
            'email' => 'buyer@example.com',
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('newpassword123', $customer->fresh()->password));
    }

    public function test_admin_category_crud_and_settings(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.categories.store'), [
            'name' => 'Fashion Lokal',
            'icon' => 'tag',
        ])->assertRedirect();

        $category = Category::query()->where('name', 'Fashion Lokal')->firstOrFail();

        $this->actingAs($admin)->patch(route('admin.categories.update', $category), [
            'name' => 'Busana Bogor',
            'icon' => 'gift',
        ])->assertRedirect();

        $this->assertSame('Busana Bogor', $category->fresh()->name);

        $this->actingAs($admin)->patch(route('admin.settings.update'), [
            'platform_fee_percent' => 7,
            'shipping_base_fee' => 10000,
            'shipping_per_km_fee' => 2500,
            'platform_bank_name' => 'Mandiri',
            'platform_account_number' => '9900112233',
            'platform_account_holder' => 'RANAYA',
        ])->assertRedirect();

        $this->assertEquals(7.0, PlatformSetting::platformFeePercent());
    }
}
