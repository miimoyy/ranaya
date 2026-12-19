<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\DemandRequest;
use App\Models\FinancialTransaction;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\ProductBundleItem;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\User;
use App\Models\UserAddress;
use App\Services\InsightService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * FR-38 kelompok (f): temuan UAT live selain selisih Rp1 & voucher-reset.
 */
class Fr38UatFindingsTest extends TestCase
{
    use RefreshDatabase;

    // ------------------------------------------------------------------
    // 1. Rating produk hanya dari ulasan produk itu
    // ------------------------------------------------------------------

    public function test_product_rating_comes_only_from_its_own_reviews(): void
    {
        $business = BusinessProfile::factory()->create();
        $customer = User::factory()->create();
        $productA = Product::factory()->create(['business_id' => $business->id, 'name' => 'Produk A FR38']);
        $productB = Product::factory()->create(['business_id' => $business->id, 'name' => 'Produk B FR38']);
        $productC = Product::factory()->create(['business_id' => $business->id, 'name' => 'Produk C FR38']);

        $order = $this->makeCompletedOrder($customer, $business, [$productA]);
        $orderB = $this->makeCompletedOrder($customer, $business, [$productA]);

        // Ulasan produk A: 5 dan 4 (rata-rata 4,5). Ulasan toko tanpa produk: 5.
        Review::create(['order_id' => $order->id, 'product_id' => $productA->id, 'business_id' => $business->id, 'user_id' => $customer->id, 'rating' => 5]);
        Review::create(['order_id' => $orderB->id, 'product_id' => $productA->id, 'business_id' => $business->id, 'user_id' => $customer->id, 'rating' => 4]);
        Review::create(['order_id' => $order->id, 'product_id' => null, 'business_id' => $business->id, 'user_id' => $customer->id, 'rating' => 5]);

        // Agregat lama yang kotor (menempel rating toko).
        $productA->update(['rating_avg' => 4.8]);
        $productB->update(['rating_avg' => 4.8]);
        $business->syncCachedMetrics();
        $productA->syncCachedRating();
        $productB->syncCachedRating();

        $this->assertSame(4.5, (float) $productA->fresh()->rating_avg);
        $this->assertSame(0.0, (float) $productB->fresh()->rating_avg);
        // Rating toko tetap dari seluruh ulasan toko: (5+4+5)/3 = 4,67.
        $this->assertSame(4.67, (float) $business->fresh()->rating_avg);

        $this->get(route('products.show', $productA))
            ->assertOk()
            ->assertSee('4,5 (2 ulasan');

        $this->get(route('products.show', $productB))
            ->assertOk()
            ->assertSee('Belum ada ulasan untuk produk ini')
            ->assertDontSee('4,7 (3 ulasan');

        // Mengulas produk B lewat ulasan pesanan tidak mengubah rating A/C.
        $order2 = $this->makeCompletedOrder($customer, $business, [$productA, $productB, $productC]);

        $this->actingAs($customer)
            ->post(route('reviews.store', $order2), [
                'business_id' => $business->id,
                'product_id' => $productB->id,
                'rating' => 2,
                'comment' => 'Biasa saja.',
            ])
            ->assertRedirect();

        $this->assertSame(2.0, (float) $productB->fresh()->rating_avg);
        $this->assertSame(4.5, (float) $productA->fresh()->rating_avg);
        $this->assertSame(0.0, (float) $productC->fresh()->rating_avg);
    }

    // ------------------------------------------------------------------
    // 2. /permintaan publik
    // ------------------------------------------------------------------

    public function test_public_demand_board_is_visible_to_guests(): void
    {
        $demand = DemandRequest::factory()->create(['title' => 'Permintaan Publik FR38']);

        $this->get(route('demands.index'))
            ->assertOk()
            ->assertSee('Permintaan Publik FR38')
            ->assertSee('Masuk untuk mengajukan permintaan');

        $this->get(route('demands.show', $demand))
            ->assertOk()
            ->assertSee('Permintaan Publik FR38')
            ->assertSee('Masuk untuk mengajukan permintaan');

        // Membuat permintaan tetap meminta login.
        $this->get(route('demands.create'))->assertRedirect(route('login'));
    }

    // ------------------------------------------------------------------
    // 3. Matching permintaan berdasarkan kota pilihan
    // ------------------------------------------------------------------

    public function test_demand_city_choice_drives_matching_and_defaults_to_buyer_address(): void
    {
        $category = Category::factory()->create();
        $businessBogor = BusinessProfile::factory()->create(['category_id' => $category->id, 'city' => 'Bogor']);
        $businessDepok = BusinessProfile::factory()->create(['category_id' => $category->id, 'city' => 'Depok']);

        $customer = User::factory()->create();
        UserAddress::factory()->create(['user_id' => $customer->id, 'city' => 'Depok', 'is_default' => true]);

        // Kota awal form mengikuti kota alamat utama pembeli.
        $this->actingAs($customer)
            ->get(route('demands.create'))
            ->assertOk()
            ->assertSee('value="Depok" selected', false);

        // Pembeli memilih kota Bogor (bukan kota alamatnya).
        $this->actingAs($customer)
            ->post(route('demands.store'), [
                'title' => 'Permintaan Kota Bogor FR38',
                'category_id' => $category->id,
                'quantity' => 10,
                'max_budget' => 5000000,
                'deadline' => now()->addDays(10)->toDateString(),
                'city' => 'Bogor',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('demand_requests', ['title' => 'Permintaan Kota Bogor FR38', 'city' => 'Bogor']);

        $this->actingAs($businessBogor->user)
            ->get(route('umkm.demands.index'))
            ->assertOk()
            ->assertSee('Permintaan Kota Bogor FR38');

        $this->actingAs($businessDepok->user)
            ->get(route('umkm.demands.index'))
            ->assertOk()
            ->assertDontSee('Permintaan Kota Bogor FR38');

        // Kota lain via isian bebas juga dicocokkan ke kota itu.
        $this->actingAs($customer)
            ->post(route('demands.store'), [
                'title' => 'Permintaan Kota Depok FR38',
                'category_id' => $category->id,
                'quantity' => 5,
                'max_budget' => 2000000,
                'deadline' => now()->addDays(10)->toDateString(),
                'city' => '__other',
                'city_custom' => 'depok',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('demand_requests', ['title' => 'Permintaan Kota Depok FR38', 'city' => 'Depok']);

        $this->actingAs($businessDepok->user)
            ->get(route('umkm.demands.index'))
            ->assertOk()
            ->assertSee('Permintaan Kota Depok FR38');

        $this->actingAs($businessBogor->user)
            ->get(route('umkm.demands.index'))
            ->assertOk()
            ->assertDontSee('Permintaan Kota Depok FR38');
    }

    // ------------------------------------------------------------------
    // 5. Satu definisi pendapatan
    // ------------------------------------------------------------------

    public function test_revenue_definition_is_consistent_across_dashboard_history_and_finance(): void
    {
        $business = BusinessProfile::factory()->create();
        $customer = User::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id, 'price' => 100000]);

        // Bagian lunas & tidak dibatalkan: produk 200.000 + ongkir 10.000, fee aktif 0%.
        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'status' => Order::STATUS_COMPLETED,
            'payment_status' => Order::PAYMENT_PAID,
            'total' => 210000,
        ]);
        OrderItem::factory()->create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'price' => 100000,
            'subtotal' => 200000,
        ]);
        OrderBusiness::factory()->create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'status' => Order::STATUS_COMPLETED,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
            'shipping_fee' => 10000,
            'platform_fee' => 0,
            'platform_fee_percent' => 0,
            'seller_net_amount' => 210000,
        ]);

        // Bagian belum selesai: tidak masuk omzet/hak bersih.
        $pendingOrder = Order::factory()->create(['user_id' => $customer->id, 'total' => 50000]);
        OrderItem::factory()->create([
            'order_id' => $pendingOrder->id,
            'business_id' => $business->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'price' => 50000,
            'subtotal' => 50000,
        ]);
        OrderBusiness::factory()->create([
            'order_id' => $pendingOrder->id,
            'business_id' => $business->id,
            'status' => Order::STATUS_PENDING,
            'payment_status' => OrderBusiness::PAYMENT_UNPAID,
            'shipping_fee' => 0,
            'platform_fee' => 0,
            'platform_fee_percent' => 0,
            'seller_net_amount' => 0,
        ]);

        $insights = app(InsightService::class);
        $this->assertSame(210000.0, $insights->revenueSummary($business)['month']);
        $this->assertSame(210000.0, $insights->netRevenueBetween($business, now()->startOfMonth(), now()->endOfMonth()));
        $this->assertSame(210000.0, $insights->financeSummary($business)['revenue']);

        $this->actingAs($business->user)
            ->get(route('umkm.dashboard'))
            ->assertOk()
            ->assertSee('Rp 210.000');

        $this->actingAs($business->user)
            ->get(route('umkm.transactions.index'))
            ->assertOk()
            ->assertSee('Rp 210.000')
            ->assertSee('Tarif 0,0%')
            ->assertDontSee('Tarif 5,0%')
            ->assertSee('estimasi, belum selesai');

        $this->actingAs($business->user)
            ->get(route('umkm.finance.index'))
            ->assertOk()
            ->assertSee('Rp 210.000');
    }

    // ------------------------------------------------------------------
    // 6. Pencarian katalog menyertakan bundel
    // ------------------------------------------------------------------

    public function test_catalog_search_includes_bundles(): void
    {
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id, 'name' => 'Kopi Robusta FR38']);

        $bundle = ProductBundle::create([
            'business_id' => $business->id,
            'name' => 'Paket Ngopi Santai FR38',
            'slug' => 'paket-ngopi-santai-fr38',
            'description' => 'Paket kopi untuk santai.',
            'bundle_price' => 90000,
            'is_active' => true,
        ]);
        ProductBundleItem::create([
            'product_bundle_id' => $bundle->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'allocated_price' => 45000,
            'approval_status' => ProductBundleItem::APPROVAL_APPROVED,
        ]);

        $inactiveBundle = ProductBundle::create([
            'business_id' => $business->id,
            'name' => 'Paket Ngopi Nonaktif FR38',
            'slug' => 'paket-ngopi-nonaktif-fr38',
            'bundle_price' => 80000,
            'is_active' => false,
        ]);
        ProductBundleItem::create([
            'product_bundle_id' => $inactiveBundle->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'allocated_price' => 80000,
            'approval_status' => ProductBundleItem::APPROVAL_APPROVED,
        ]);

        // Ditemukan lewat nama paket.
        $this->get(route('catalog.index', ['q' => 'Ngopi']))
            ->assertOk()
            ->assertSee('Paket Ngopi Santai FR38')
            ->assertDontSee('Paket Ngopi Nonaktif FR38');

        // Ditemukan juga lewat nama produk isi paket.
        $this->get(route('catalog.index', ['q' => 'Robusta']))
            ->assertOk()
            ->assertSee('Paket Ngopi Santai FR38');
    }

    // ------------------------------------------------------------------
    // 6. Butir kecil lain
    // ------------------------------------------------------------------

    public function test_catalog_pagination_uses_indonesian_labels(): void
    {
        Product::factory()->count(13)->create();

        $this->get(route('catalog.index'))
            ->assertOk()
            ->assertSee('Menampilkan')
            ->assertSee('Berikutnya')
            ->assertSee('dari')
            ->assertSee('hasil');
    }

    public function test_product_rails_do_not_overlap(): void
    {
        $category = Category::factory()->create();
        $businessOne = BusinessProfile::factory()->create(['category_id' => $category->id]);
        $businessTwo = BusinessProfile::factory()->create(['category_id' => $category->id]);

        $product = Product::factory()->create(['business_id' => $businessOne->id, 'category_id' => $category->id, 'name' => 'Produk Utama FR38']);
        $sameStore = Product::factory()->create(['business_id' => $businessOne->id, 'category_id' => $category->id, 'name' => 'Produk Toko Sama FR38']);
        $similar = Product::factory()->create(['business_id' => $businessTwo->id, 'category_id' => $category->id, 'name' => 'Produk Serupa FR38']);

        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertViewHas('otherProducts', fn ($products): bool => $products->contains('id', $sameStore->id) && ! $products->contains('id', $similar->id))
            ->assertViewHas('related', fn ($products): bool => $products->contains('id', $similar->id) && ! $products->contains('id', $sameStore->id));
    }

    public function test_finance_amount_accepts_integer_rupiah(): void
    {
        $business = BusinessProfile::factory()->create();

        $this->actingAs($business->user)
            ->post(route('umkm.finance.store'), [
                'type' => 'expense',
                'amount' => 30000,
                'description' => 'Beli kemasan',
                'date' => now()->toDateString(),
            ])
            ->assertRedirect(route('umkm.finance.index'));

        $this->assertDatabaseHas('financial_transactions', [
            'business_id' => $business->id,
            'amount' => 30000,
        ]);

        $this->actingAs($business->user)
            ->post(route('umkm.finance.store'), [
                'type' => 'expense',
                'amount' => '30000.5',
                'description' => 'Nominal pecahan',
                'date' => now()->toDateString(),
            ])
            ->assertSessionHasErrors('amount');
    }

    public function test_customer_can_edit_saved_address(): void
    {
        $customer = User::factory()->create();
        $address = UserAddress::factory()->create(['user_id' => $customer->id, 'city' => 'Bogor']);

        $this->actingAs($customer)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Edit')
            ->assertSee('Simpan perubahan');

        $this->actingAs($customer)
            ->patch(route('addresses.update', $address), [
                'label' => 'Kantor',
                'recipient_name' => 'Rully',
                'phone' => '081200000000',
                'address' => 'Jl. Baru No. 1',
                'city' => 'Depok',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('user_addresses', [
            'id' => $address->id,
            'label' => 'Kantor',
            'city' => 'Depok',
        ]);

        $other = User::factory()->create();
        $this->actingAs($other)
            ->patch(route('addresses.update', $address), [
                'label' => 'Bajak',
                'recipient_name' => 'X',
                'phone' => '081200000000',
                'address' => 'Jl. X',
                'city' => 'Bogor',
            ])
            ->assertForbidden();
    }

    public function test_guest_business_profile_shows_follow_and_chat_login_buttons(): void
    {
        $business = BusinessProfile::factory()->create();

        $this->get(route('businesses.show', $business))
            ->assertOk()
            ->assertSee('Ikuti toko')
            ->assertSee('Chat toko')
            ->assertSee('href="'.route('login').'"', false);
    }

    public function test_voucher_validation_messages_are_indonesian(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)
            ->post(route('cart.voucher.apply'), ['voucher_code' => ''])
            ->assertSessionHasErrors(['voucher_code' => 'Isi kode voucher terlebih dahulu.']);
    }

    // ------------------------------------------------------------------
    // 4. Migrasi: backfill rating, cleanup Q3XJ, jaminan varian demo
    // ------------------------------------------------------------------

    public function test_migration_backfills_ratings_cleans_q3xj_and_ensures_demo_variants(): void
    {
        $demoUser = User::factory()->umkm()->create(['email' => 'umkm@ranaya.id']);
        $business = BusinessProfile::factory()->create(['user_id' => $demoUser->id]);
        $customer = User::factory()->create();

        $product = Product::factory()->create([
            'business_id' => $business->id,
            'name' => 'Hampers Kopi Lokal',
            'stock' => 10,
            'rating_avg' => 4.8,
        ]);

        $order = $this->makeCompletedOrder($customer, $business, [$product]);
        $orderB = $this->makeCompletedOrder($customer, $business, [$product]);
        Review::create(['order_id' => $order->id, 'product_id' => $product->id, 'business_id' => $business->id, 'user_id' => $customer->id, 'rating' => 5]);
        Review::create(['order_id' => $orderB->id, 'product_id' => $product->id, 'business_id' => $business->id, 'user_id' => $customer->id, 'rating' => 3]);

        // Bagian lama dengan tarif basi 5% tetapi biaya terpotong Rp0.
        $stalePart = OrderBusiness::query()->where('order_id', $order->id)->firstOrFail();
        $stalePart->update(['platform_fee' => 0, 'platform_fee_percent' => 5]);

        // Pesanan tes UAT3 yang harus dibersihkan (bagian belum batal).
        $q3xj = Order::factory()->create([
            'user_id' => $customer->id,
            'code' => 'RNY-261218-Q3XJ',
            'status' => Order::STATUS_PENDING,
            'total' => 100000,
        ]);
        OrderItem::factory()->create([
            'order_id' => $q3xj->id,
            'business_id' => $business->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'price' => 50000,
            'subtotal' => 100000,
        ]);
        OrderBusiness::factory()->create([
            'order_id' => $q3xj->id,
            'business_id' => $business->id,
            'status' => Order::STATUS_PENDING,
            'payment_status' => OrderBusiness::PAYMENT_UNPAID,
        ]);

        $migration = require database_path('migrations/2026_12_19_000004_fr38_uat_findings_backfill_cleanup.php');
        $migration->up();

        // Backfill: (5+3)/2 = 4,0 — bukan agregat lama 4,8.
        $this->assertSame(4.0, (float) $product->fresh()->rating_avg);

        // Tarif basi 5% pada bagian berbiaya Rp0 dinormalisasi ke 0%.
        $this->assertSame(0.0, (float) $stalePart->fresh()->platform_fee_percent);

        // Q3XJ hilang dan stok kembali (10 + 2).
        $this->assertDatabaseMissing('orders', ['code' => 'RNY-261218-Q3XJ']);
        $this->assertSame(12, (int) $product->fresh()->stock);

        // UMKM demo kini punya produk bervarian aktif (varian seeder demo).
        $this->assertSame(2, ProductVariant::query()->where('product_id', $product->id)->where('is_active', true)->count());
        $this->assertDatabaseHas('product_variants', ['product_id' => $product->id, 'sku' => 'HKL-REG']);

        // Idempotent: menjalankan lagi tidak mengembalikan stok ganda
        // dan tidak menggandakan varian.
        $migration->up();
        $this->assertSame(12, (int) $product->fresh()->stock);
        $this->assertSame(2, ProductVariant::query()->where('product_id', $product->id)->count());
    }

    /**
     * @param  array<int, Product>  $products
     */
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
