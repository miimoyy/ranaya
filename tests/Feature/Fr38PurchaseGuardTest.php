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
use App\Models\Report;
use App\Models\User;
use App\Models\Voucher;
use App\Services\CartService;
use App\Services\OrderService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use PDOException;
use Tests\TestCase;

/**
 * Perbaikan catatan verifikasi independen FR-38:
 * - Bundel aktif yang komposisinya rusak (produk di-force-delete di luar
 *   jalur UI) tidak boleh lolos lewat keranjang lama / checkout.
 * - QueryException sengketa hanya dipetakan ke pesan "komplain masih
 *   aktif" bila benar-benar pelanggaran unik open_lock_key; error
 *   database lain diteruskan sebagai error.
 */
class Fr38PurchaseGuardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
    }

    private function makeActiveBundle(BusinessProfile $owner): array
    {
        $first = Product::factory()->create(['business_id' => $owner->id, 'price' => 60000, 'stock' => 5]);
        $second = Product::factory()->create(['business_id' => $owner->id, 'price' => 50000, 'stock' => 5]);

        $bundle = ProductBundle::create([
            'business_id' => $owner->id,
            'partner_business_id' => null,
            'name' => 'Paket Guard Beli',
            'slug' => 'paket-guard-beli-'.uniqid(),
            'bundle_price' => 90000,
            'is_active' => true,
            'expected_item_count' => 2,
        ]);

        foreach ([$first, $second] as $product) {
            ProductBundleItem::create([
                'product_bundle_id' => $bundle->id,
                'product_id' => $product->id,
                'quantity' => 1,
                'allocated_price' => $product->price,
                'approval_status' => ProductBundleItem::APPROVAL_APPROVED,
                'approved_at' => now(),
            ]);
        }

        return [$bundle->fresh(), $first, $second];
    }

    public function test_bundle_in_old_cart_is_excluded_and_checkout_rejected_after_constituent_force_deleted(): void
    {
        $owner = BusinessProfile::factory()->create();
        $customer = User::factory()->create();
        [$bundle, $first, $second] = $this->makeActiveBundle($owner);

        $this->actingAs($customer)
            ->post(route('bundles.cart', $bundle))
            ->assertRedirect(route('cart.index'));

        $this->actingAs($customer)
            ->get(route('cart.index'))
            ->assertOk()
            ->assertSee('Paket Guard Beli');

        // Produk dihapus permanen di luar jalur UI: FK cascade menghapus
        // baris item, komposisi bundel rusak sementara bundel tetap aktif.
        $second->forceDelete();
        $this->assertFalse($bundle->fresh()->compositionIntact());
        $this->assertTrue($bundle->fresh()->is_active);

        // Keranjang lama tidak lagi menampilkan bundel rusak itu.
        $this->actingAs($customer)
            ->get(route('cart.index'))
            ->assertOk()
            ->assertDontSee('Paket Guard Beli');

        $this->assertCount(0, app(CartService::class)->items());

        // Checkout ditolak dan tidak ada pesanan tercipta.
        $this->actingAs($customer)
            ->post(route('checkout.store'), [
                'payment_method' => 'transfer',
                'delivery_method' => 'pickup',
                'checkout_qty' => 1,
            ])
            ->assertSessionHasErrors('cart');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_add_to_cart_rejected_after_constituent_force_deleted(): void
    {
        $owner = BusinessProfile::factory()->create();
        $customer = User::factory()->create();
        [$bundle, $first, $second] = $this->makeActiveBundle($owner);

        $second->forceDelete();

        $this->actingAs($customer)
            ->post(route('bundles.cart', $bundle))
            ->assertSessionHas('error');

        $this->actingAs($customer)
            ->get(route('cart.index'))
            ->assertOk()
            ->assertDontSee('Paket Guard Beli');
    }

    public function test_order_service_rejects_bundle_with_broken_composition(): void
    {
        $owner = BusinessProfile::factory()->create();
        $customer = User::factory()->create();
        [$bundle, $first, $second] = $this->makeActiveBundle($owner);

        $second->forceDelete();

        // Keranjang basi yang masih membawa bundel (mis. sesi lama) harus
        // ditolak di pembuatan pesanan, bukan dijual sebagian harga lama.
        $staleCart = new class($bundle, $first) extends CartService
        {
            public function __construct(private ProductBundle $bundle, private Product $first) {}

            public function items(bool $onlySelected = false): Collection
            {
                return collect([[
                    'key' => 'bundle:'.$this->bundle->id,
                    'product' => $this->first,
                    'variant' => null,
                    'bundle' => $this->bundle,
                    'bundle_id' => $this->bundle->id,
                    'unit_price' => 90000.0,
                    'available_stock' => 5,
                    'quantity' => 1,
                    'subtotal' => 90000.0,
                    'selected' => true,
                ]]);
            }

            public function currentVoucher(bool $onlySelected = true, ?int $userId = null): ?Voucher
            {
                return null;
            }
        };

        try {
            (new OrderService($staleCart))->createFromCart($customer, [
                'payment_method' => 'transfer',
                'delivery_method' => 'pickup',
            ]);
            $this->fail('createFromCart seharusnya menolak bundel ber-komposisi rusak.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('isi paket berubah', $e->errors()['cart'][0] ?? '');
        }

        $this->assertDatabaseCount('orders', 0);
    }

    private function queryException(string $sqlState, int $driverCode, string $message): QueryException
    {
        $pdo = new PDOException($message);
        $pdo->errorInfo = [$sqlState, $driverCode, $message];

        return new QueryException('testing', 'insert into "order_disputes" ("open_lock_key") values (?)', ['7'], $pdo);
    }

    public function test_open_lock_unique_violation_detection_is_narrow(): void
    {
        // Duplikat unik MySQL & SQLite pada open_lock_key -> duplikat sengketa.
        $this->assertTrue(OrderDispute::isOpenLockUniqueViolation(
            $this->queryException('23000', 1062, "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '7' for key 'order_disputes_open_lock_key_unique'"),
        ));
        $this->assertTrue(OrderDispute::isOpenLockUniqueViolation(
            $this->queryException('23000', 19, 'SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed: order_disputes.open_lock_key'),
        ));

        // Pelanggaran integritas lain (FK) dan error skema bukan duplikat.
        $this->assertFalse(OrderDispute::isOpenLockUniqueViolation(
            $this->queryException('23000', 1452, 'SQLSTATE[23000]: Integrity constraint violation: 1452 Cannot add or update a child row: a foreign key constraint fails'),
        ));
        $this->assertFalse(OrderDispute::isOpenLockUniqueViolation(
            $this->queryException('42S02', 1146, "SQLSTATE[42S02]: Base table or view not found: 1146 Table 'ranaya.order_disputes' doesn't exist"),
        ));
    }

    /**
     * @return array{order: Order, part: OrderBusiness, business: BusinessProfile, customer: User}
     */
    private function makePaidOrder(): array
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create(['name' => 'Toko Guard Sengketa']);
        $product = Product::factory()->create(['business_id' => $business->id, 'price' => 50000, 'stock' => 5]);

        $order = Order::create([
            'user_id' => $customer->id,
            'code' => 'RNY-FR38-GUARD',
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_COMPLETED,
            'payment_method' => 'transfer',
            'payment_status' => 'paid',
            'delivery_method' => 'pickup',
            'total' => 50000,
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

        $part = OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'status' => Order::STATUS_COMPLETED,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
            'shipping_fee' => 0,
        ]);

        return ['order' => $order, 'part' => $part, 'business' => $business, 'customer' => $customer];
    }

    private function reportPayload(array $ctx): array
    {
        return [
            'business_id' => $ctx['business']->id,
            'order_id' => $ctx['order']->id,
            'reason' => Report::REASON_NOT_AS_DESCRIBED,
            'description' => 'Barang yang diterima tidak sesuai dengan pesanan saya.',
        ];
    }

    public function test_duplicate_dispute_still_gets_friendly_message(): void
    {
        $ctx = $this->makePaidOrder();

        $this->actingAs($ctx['customer'])
            ->post(route('reports.store'), $this->reportPayload($ctx))
            ->assertRedirect()
            ->assertSessionHas('success');

        // Komplain kedua pada bagian yang sama -> pesan ramah, bukan error.
        $this->actingAs($ctx['customer'])
            ->post(route('reports.store'), $this->reportPayload($ctx))
            ->assertSessionHasErrors('description');

        $this->assertDatabaseCount('order_disputes', 1);
    }

    public function test_unique_race_on_open_lock_key_still_gets_friendly_message(): void
    {
        $ctx = $this->makePaidOrder();

        // Keadaan balapan: sengketa lama sudah selesai tetapi kunci uniknya
        // masih terisi, sehingga cek "sudah terbuka" lolos dan INSERT
        // menabrak unique open_lock_key.
        OrderDispute::create([
            'order_id' => $ctx['order']->id,
            'order_business_id' => $ctx['part']->id,
            'user_id' => $ctx['customer']->id,
            'business_id' => $ctx['business']->id,
            'reason' => 'tidak_sesuai',
            'description' => 'Sengketa lama yang sudah selesai.',
            'resolution_type' => 'refund',
            'status' => OrderDispute::STATUS_RESOLVED_REFUND,
            'open_lock_key' => (string) $ctx['part']->id,
        ]);

        $this->actingAs($ctx['customer'])
            ->post(route('reports.store'), $this->reportPayload($ctx))
            ->assertSessionHasErrors('description');

        $this->assertDatabaseCount('order_disputes', 1);
    }

    public function test_unrelated_query_exception_is_not_masked_as_duplicate_dispute(): void
    {
        $ctx = $this->makePaidOrder();

        // Error database lain (tabel sengketa hilang) harus muncul sebagai
        // error server, bukan disamarkan menjadi "komplain masih aktif".
        Schema::rename('order_disputes', 'order_disputes_guard_backup');

        try {
            $this->actingAs($ctx['customer'])
                ->post(route('reports.store'), $this->reportPayload($ctx))
                ->assertServerError();
        } finally {
            Schema::rename('order_disputes_guard_backup', 'order_disputes');
        }
    }
}
