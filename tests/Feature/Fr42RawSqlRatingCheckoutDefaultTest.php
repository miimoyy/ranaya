<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\ProductBundleItem;
use App\Models\Review;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * FR-42: perbaikan hasil diagnosis live 19 Des 2026.
 *
 * 1. HTTP 500 /umkm/paket: hasBeenOrdered() memakai LIKE ... ESCAPE '\'
 *    yang tidak valid di MariaDB (1064). Kini INSTR(note, ?) > 0 dengan
 *    binding — portabel dan aman untuk nama paket berkarakter khusus.
 * 2. Kedaluwarsa pesanan: bagian pending melewati deadline menjadi
 *    batal dengan expired_at terisi; yang belum lewat tidak berubah.
 * 3. Migrasi 000007: ulasan yang menempel ke toko legacy dipindahkan ke
 *    pemilik produk pesanannya saat ini + cache rating dihitung ulang.
 * 4. Checkout: tidak ada metode pembayaran tercentang bawaan; submit
 *    tanpa pilihan ditolak dengan pesan Indonesia dan isian utuh.
 */
class Fr42RawSqlRatingCheckoutDefaultTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    /** @return array{business: BusinessProfile, product: Product, bundle: ProductBundle} */
    private function makeBundle(string $name): array
    {
        $business = BusinessProfile::factory()->create(['name' => 'Toko FR-42']);
        $product = Product::factory()->create(['business_id' => $business->id, 'price' => 50000, 'stock' => 10]);

        $bundle = ProductBundle::create([
            'business_id' => $business->id,
            'name' => $name,
            'slug' => 'paket-fr42-'.uniqid(),
            'bundle_price' => 45000,
            'is_active' => true,
            'expected_item_count' => 1,
        ]);

        ProductBundleItem::create([
            'product_bundle_id' => $bundle->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'allocated_price' => 50000,
            'approval_status' => ProductBundleItem::APPROVAL_APPROVED,
            'approved_at' => now(),
        ]);

        return ['business' => $business, 'product' => $product, 'bundle' => $bundle->fresh()];
    }

    private function simulateBundleOrder(ProductBundle $bundle, Product $product, string $partStatus = Order::STATUS_COMPLETED): void
    {
        $order = Order::factory()->create();

        OrderItem::factory()->create([
            'order_id' => $order->id,
            'business_id' => $product->business_id,
            'product_id' => $product->id,
            'name' => $product->name,
        ]);

        OrderBusiness::factory()->create([
            'order_id' => $order->id,
            'business_id' => $product->business_id,
            'status' => $partStatus,
            'payment_status' => $partStatus === Order::STATUS_CANCELLED
                ? OrderBusiness::PAYMENT_UNPAID
                : OrderBusiness::PAYMENT_PAID,
        ]);

        InventoryMovement::factory()->create([
            'product_id' => $product->id,
            'business_id' => $product->business_id,
            'order_id' => $order->id,
            'type' => InventoryMovement::TYPE_OUT,
            'quantity' => 1,
            'note' => 'Pesanan '.$order->code.' (paket '.$bundle->name.')',
        ]);
    }

    public function test_has_been_ordered_handles_special_characters_in_bundle_name(): void
    {
        ['business' => $business, 'product' => $product, 'bundle' => $bundle] = $this->makeBundle('Paket 100% Spesial (Edisi_Uji)');

        // Belum pernah dipesan: tidak error, hasil false.
        $this->assertFalse($bundle->fresh()->hasBeenOrdered());

        // Halaman paket UMKM (yang 500 di live) harus terbuka.
        $this->actingAs($business->user)
            ->get(route('umkm.bundles.index'))
            ->assertOk();

        // Sesudah dipesan: terdeteksi walau nama mengandung %, _ dan kurung.
        $this->simulateBundleOrder($bundle, $product);
        $this->assertTrue($bundle->fresh()->hasBeenOrdered());

        $this->actingAs($business->user)
            ->get(route('umkm.bundles.index'))
            ->assertOk()
            ->assertSee('Sudah pernah dipesan');
    }

    public function test_has_been_ordered_ignores_cancelled_parts(): void
    {
        ['product' => $product, 'bundle' => $bundle] = $this->makeBundle('Paket Batal FR-42');

        $this->simulateBundleOrder($bundle, $product, Order::STATUS_CANCELLED);

        $this->assertFalse($bundle->fresh()->hasBeenOrdered());
    }

    public function test_expire_overdue_orders_cancels_only_overdue_pending_parts(): void
    {
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id, 'stock' => 5]);

        $overdue = Order::factory()->create([
            'payment_method' => 'sandbox',
            'status' => Order::STATUS_PENDING,
            'payment_deadline_at' => now()->subHour(),
        ]);
        $overduePart = OrderBusiness::factory()->create([
            'order_id' => $overdue->id,
            'business_id' => $business->id,
            'status' => Order::STATUS_PENDING,
            'payment_status' => OrderBusiness::PAYMENT_UNPAID,
        ]);
        OrderItem::factory()->create([
            'order_id' => $overdue->id,
            'business_id' => $business->id,
            'product_id' => $product->id,
            'quantity' => 1,
        ]);

        $fresh = Order::factory()->create([
            'payment_method' => 'sandbox',
            'status' => Order::STATUS_PENDING,
            'payment_deadline_at' => now()->addHours(5),
        ]);
        $freshPart = OrderBusiness::factory()->create([
            'order_id' => $fresh->id,
            'business_id' => $business->id,
            'status' => Order::STATUS_PENDING,
            'payment_status' => OrderBusiness::PAYMENT_UNPAID,
        ]);

        $expired = app(OrderService::class)->expireOverdueOrders();

        $this->assertSame(1, $expired);
        $this->assertSame(Order::STATUS_CANCELLED, $overduePart->fresh()->status);
        $this->assertNotNull($overduePart->fresh()->expired_at);
        $this->assertSame(Order::STATUS_CANCELLED, $overdue->fresh()->status);
        $this->assertSame(Order::STATUS_PENDING, $freshPart->fresh()->status);
        $this->assertNull($freshPart->fresh()->expired_at);
        $this->assertSame(Order::STATUS_PENDING, $fresh->fresh()->status);
    }

    public function test_migration_000007_moves_legacy_review_to_current_product_owner(): void
    {
        $legacy = BusinessProfile::factory()->create([
            'name' => 'Kopi Cipaku',
            'status' => BusinessProfile::STATUS_REJECTED,
            'rating_avg' => 5.00,
            'reviews_count' => 1,
        ]);
        $active = BusinessProfile::factory()->create([
            'name' => 'Kopi & Kue Cipaku',
            'rating_avg' => 0,
            'reviews_count' => 0,
        ]);
        $rina = BusinessProfile::factory()->create(['name' => 'Rina Hampers']);

        $product = Product::factory()->create(['business_id' => $active->id]);
        $order = Order::factory()->create();
        OrderItem::factory()->create([
            'order_id' => $order->id,
            'business_id' => $active->id,
            'product_id' => $product->id,
        ]);

        $legacyReview = Review::create([
            'order_id' => $order->id,
            'product_id' => null,
            'business_id' => $legacy->id,
            'user_id' => User::factory()->create()->id,
            'rating' => 5,
            'comment' => 'Mantap',
        ]);

        // Rina: dua ulasan toko 5 + 4 -> 4,5 (2), tidak boleh berubah.
        foreach ([5, 4] as $rating) {
            Review::create([
                'order_id' => Order::factory()->create()->id,
                'product_id' => null,
                'business_id' => $rina->id,
                'user_id' => User::factory()->create()->id,
                'rating' => $rating,
                'comment' => 'Bagus',
            ]);
        }

        $migration = require database_path('migrations/2026_12_19_000007_fix_review_business_ownership_and_rating_cache.php');
        $migration->up();

        $this->assertSame($active->id, $legacyReview->fresh()->business_id);
        $this->assertSame(5.0, (float) $active->fresh()->rating_avg);
        $this->assertSame(1, (int) $active->fresh()->reviews_count);
        $this->assertSame(5.0, $active->fresh()->averageRating());
        $this->assertSame(1, $active->fresh()->reviewsCount());
        $this->assertSame(0, (int) $legacy->fresh()->reviews_count);
        $this->assertSame(4.5, (float) $rina->fresh()->rating_avg);
        $this->assertSame(2, (int) $rina->fresh()->reviews_count);

        // Idempoten: menjalankan ulang tidak mengubah hasil.
        $migration->up();
        $this->assertSame(5.0, (float) $active->fresh()->rating_avg);
        $this->assertSame(1, (int) $active->fresh()->reviews_count);
    }

    public function test_checkout_has_no_preselected_payment_method(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id, 'price' => 50000, 'stock' => 5]);

        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 1]);

        $html = $this->actingAs($customer)
            ->get(route('checkout.index'))
            ->assertOk()
            ->getContent();

        // Tidak ada radio pembayaran yang tercentang bawaan.
        $this->assertDoesNotMatchRegularExpression('/name="payment_method"[^>]*\bchecked\b/', $html);
        $this->assertStringContainsString("payment: ''", $html);
    }

    public function test_checkout_without_payment_method_is_rejected_with_indonesian_message(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id, 'price' => 50000, 'stock' => 5]);

        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 1]);

        $this->actingAs($customer)
            ->from(route('checkout.index'))
            ->post(route('checkout.store'), [
                'delivery_method' => 'pickup',
                'notes' => 'catatan fr42',
            ])
            ->assertRedirect(route('checkout.index'))
            ->assertSessionHasErrors([
                'payment_method' => 'Pilih metode pembayaran terlebih dahulu.',
            ])
            ->assertSessionHasInput('notes', 'catatan fr42');

        $this->assertSame(0, Order::count());
    }

    public function test_checkout_with_explicit_sandbox_and_cod_still_works(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id, 'price' => 50000, 'stock' => 5]);

        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 1]);
        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'sandbox',
            'delivery_method' => 'pickup',
        ])->assertRedirect();
        $this->assertSame('sandbox', Order::latest('id')->firstOrFail()->payment_method);

        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 1]);
        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'cod',
            'delivery_method' => 'pickup',
        ])->assertRedirect();
        $this->assertSame('cod', Order::latest('id')->firstOrFail()->payment_method);
    }
}
