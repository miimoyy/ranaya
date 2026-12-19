<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * FR-41:
 * - Bug 2: rating toko satu sumber di semua permukaan, termasuk ulasan
 *   legacy yang business_id-nya masih menunjuk toko lama "Kopi Cipaku"
 *   sementara produknya sudah milik toko aktif "Kopi & Kue Cipaku".
 * - Bug 8: migrasi 000006 mengisi foto dua produk varian demo.
 */
class Fr41StoreRatingConsistencyTest extends TestCase
{
    use RefreshDatabase;

    // ------------------------------------------------------------------
    // Bug 2 — rating toko konsisten antar permukaan
    // ------------------------------------------------------------------

    public function test_legacy_review_counts_for_active_store_on_all_surfaces(): void
    {
        [$legacy, $active, $product] = $this->makeLegacyReviewScenario();

        // Sumber tunggal: ulasan 5★ atas produk toko aktif terhitung untuk
        // toko aktif, bukan lagi untuk toko legacy pemilik business_id lama.
        $this->assertSame(5.0, $active->averageRating());
        $this->assertSame(1, $active->reviewsCount());
        $this->assertNull($legacy->averageRating());
        $this->assertSame(0, $legacy->reviewsCount());

        $active->syncCachedMetrics();
        $this->assertSame(5.0, (float) $active->fresh()->rating_avg);
        $this->assertSame(1, (int) $active->fresh()->reviews_count);

        // Halaman produk: kartu toko menampilkan rating yang sama.
        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSee('5,0 (1)');

        // Profil publik toko: rating + ulasan legacy tampil.
        $this->get(route('businesses.show', $active))
            ->assertOk()
            ->assertSee('5,0 (1 ulasan)')
            ->assertSee('Kopi legacy mantap');

        // /peta: rating yang sama pada daftar toko.
        $this->get(route('map.index'))
            ->assertOk()
            ->assertSee('5,0 (1)');

        // Homepage: kartu toko dan kartu produk menampilkan rating sama.
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('5,0 (1)');

        // Filter katalog "rating minimal toko" memakai sumber yang sama.
        $this->get(route('catalog.index', ['rating' => 4.5]))
            ->assertOk()
            ->assertViewHas('products', fn ($products) => $products->getCollection()->contains('id', $product->id));
        $this->get(route('catalog.index', ['rating' => 5.5]))
            ->assertOk()
            ->assertViewHas('products', fn ($products) => ! $products->getCollection()->contains('id', $product->id));
    }

    public function test_store_review_without_product_counts_via_business_id(): void
    {
        [, $active, $product] = $this->makeLegacyReviewScenario();
        $customer = User::factory()->create();
        $order = $this->makeCompletedOrder($customer, $active, [$product]);

        // Ulasan toko murni (tanpa produk) tetap terhitung via business_id:
        // (5 + 4) / 2 = 4,5 dari 2 ulasan di semua permukaan.
        Review::create([
            'order_id' => $order->id,
            'product_id' => null,
            'business_id' => $active->id,
            'user_id' => $customer->id,
            'rating' => 4,
            'comment' => 'Pelayanan ramah',
        ]);

        $this->assertSame(4.5, $active->averageRating());
        $this->assertSame(2, $active->reviewsCount());

        $this->get(route('businesses.show', $active))
            ->assertOk()
            ->assertSee('4,5 (2 ulasan)')
            ->assertSee('Pelayanan ramah');

        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSee('4,5 (2)');
    }

    public function test_review_counts_only_for_current_product_owner(): void
    {
        $owner = BusinessProfile::factory()->create(['name' => 'Toko Pemilik Produk']);
        $other = BusinessProfile::factory()->create(['name' => 'Toko Lain']);
        $customer = User::factory()->create();
        $product = Product::factory()->create(['business_id' => $owner->id]);
        $order = $this->makeCompletedOrder($customer, $owner, [$product]);

        // business_id menunjuk toko lain, tetapi produk milik $owner:
        // ulasan terhitung tepat satu kali, untuk pemilik produk.
        Review::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'business_id' => $other->id,
            'user_id' => $customer->id,
            'rating' => 3,
        ]);

        $this->assertSame(3.0, $owner->averageRating());
        $this->assertSame(1, $owner->reviewsCount());
        $this->assertNull($other->averageRating());
        $this->assertSame(0, $other->reviewsCount());
    }

    // ------------------------------------------------------------------
    // Bug 8 — migrasi foto produk varian demo
    // ------------------------------------------------------------------

    public function test_migration_backfills_variant_demo_photos_idempotently(): void
    {
        $kopi = BusinessProfile::factory()->create(['name' => 'Kopi & Kue Cipaku']);
        $rinaUser = User::factory()->umkm()->create(['email' => 'umkm@ranaya.id']);
        $rina = BusinessProfile::factory()->create(['user_id' => $rinaUser->id, 'name' => 'Rina Hampers']);

        $kopiSource = Product::factory()->create(['business_id' => $kopi->id, 'name' => 'Kopi Robusta Cipaku 250g']);
        ProductImage::create(['product_id' => $kopiSource->id, 'path' => 'products/demo-drinks.svg', 'sort_order' => 0]);
        $kopiVariant = Product::factory()->create(['business_id' => $kopi->id, 'name' => 'Kopi Robusta Cipaku Varian']);

        $hampersSource = Product::factory()->create(['business_id' => $rina->id, 'name' => 'Hampers Batik Mini']);
        ProductImage::create(['product_id' => $hampersSource->id, 'path' => 'products/demo-hampers.svg', 'sort_order' => 0]);
        $hampersVariant = Product::factory()->create(['business_id' => $rina->id, 'name' => 'Hampers Batik Varian']);

        $migration = require database_path('migrations/2026_12_19_000006_backfill_variant_demo_product_photos.php');
        $migration->up();

        $this->assertSame('products/demo-drinks.svg', $kopiVariant->images()->value('path'));
        $this->assertSame('products/demo-hampers.svg', $hampersVariant->images()->value('path'));

        // Idempoten: menjalankan ulang tidak menambah baris foto.
        $migration->up();

        $this->assertSame(1, $kopiVariant->images()->count());
        $this->assertSame(1, $hampersVariant->images()->count());
        $this->assertSame('products/demo-drinks.svg', $kopiVariant->images()->value('path'));
    }

    public function test_migration_does_not_overwrite_existing_photo(): void
    {
        $kopi = BusinessProfile::factory()->create(['name' => 'Kopi & Kue Cipaku']);

        $kopiSource = Product::factory()->create(['business_id' => $kopi->id, 'name' => 'Kopi Robusta Cipaku 250g']);
        ProductImage::create(['product_id' => $kopiSource->id, 'path' => 'products/demo-drinks.svg', 'sort_order' => 0]);
        $kopiVariant = Product::factory()->create(['business_id' => $kopi->id, 'name' => 'Kopi Robusta Cipaku Varian']);
        ProductImage::create(['product_id' => $kopiVariant->id, 'path' => 'products/foto-sendiri.jpg', 'sort_order' => 0]);

        $migration = require database_path('migrations/2026_12_19_000006_backfill_variant_demo_product_photos.php');
        $migration->up();

        $this->assertSame(1, $kopiVariant->images()->count());
        $this->assertSame('products/foto-sendiri.jpg', $kopiVariant->images()->value('path'));
    }

    public function test_migration_is_noop_when_demo_products_absent(): void
    {
        $migration = require database_path('migrations/2026_12_19_000006_backfill_variant_demo_product_photos.php');
        $migration->up();
        $migration->down();

        $this->assertSame(0, ProductImage::query()->count());
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * Skenario live: produk sudah milik toko aktif "Kopi & Kue Cipaku",
     * tetapi ulasan 5★-nya masih tercatat atas business_id toko legacy
     * "Kopi Cipaku" yang sudah ditolak/nonaktif.
     *
     * @return array{0: BusinessProfile, 1: BusinessProfile, 2: Product}
     */
    private function makeLegacyReviewScenario(): array
    {
        $legacy = BusinessProfile::factory()->create([
            'name' => 'Kopi Cipaku',
            'status' => BusinessProfile::STATUS_REJECTED,
            'rejection_reason' => 'Dinonaktifkan dari tampilan katalog demo.',
        ]);
        $active = BusinessProfile::factory()->create([
            'name' => 'Kopi & Kue Cipaku',
            'latitude' => -6.6200,
            'longitude' => 106.8100,
        ]);
        $customer = User::factory()->create();
        $product = Product::factory()->create([
            'business_id' => $active->id,
            'name' => 'Kopi Robusta Cipaku 250g',
            'rating_avg' => 0,
        ]);
        $order = $this->makeCompletedOrder($customer, $active, [$product]);

        Review::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'business_id' => $legacy->id,
            'user_id' => $customer->id,
            'rating' => 5,
            'comment' => 'Kopi legacy mantap',
        ]);

        return [$legacy, $active, $product];
    }

    private function makeCompletedOrder(User $customer, BusinessProfile $business, array $products): Order
    {
        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'status' => Order::STATUS_COMPLETED,
            'payment_status' => Order::PAYMENT_PAID,
            'total' => 100000,
        ]);

        foreach ($products as $product) {
            OrderItem::factory()->create([
                'order_id' => $order->id,
                'business_id' => $business->id,
                'product_id' => $product->id,
                'name' => $product->name,
                'quantity' => 1,
                'price' => $product->price,
                'subtotal' => $product->price,
            ]);
        }

        OrderBusiness::factory()->create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'status' => Order::STATUS_COMPLETED,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
        ]);

        return $order;
    }
}
