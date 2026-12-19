<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\DemandOffer;
use App\Models\DemandRequest;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderDispute;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\ProductBundleItem;
use App\Models\User;
use App\Models\Voucher;
use App\Models\Wishlist;
use App\Services\CartService;
use App\Services\CmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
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
            ->assertSee('RANAYA Pay (Simulasi Gateway — Demo)')
            ->assertSee('Simulasi gateway — bukan dana asli')
            ->assertDontSee('RANAYA Pay (Sandbox)');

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

    public function test_customer_buy_now_catalog_promo_po_and_bundle_holiday_guards(): void
    {
        $customer = User::factory()->create();
        $openBusiness = BusinessProfile::factory()->create(['is_on_holiday' => false]);
        $holidayBusiness = BusinessProfile::factory()->create(['is_on_holiday' => true]);

        $promoPoProduct = Product::factory()->create([
            'business_id' => $openBusiness->id,
            'name' => 'Paket Promo Preorder',
            'price' => 45000,
            'compare_at_price' => 60000,
            'is_preorder' => true,
            'preorder_days' => 5,
            'stock' => 10,
        ]);

        $regularProduct = Product::factory()->create([
            'business_id' => $holidayBusiness->id,
            'name' => 'Produk Toko Libur',
            'price' => 30000,
            'stock' => 10,
        ]);

        $this->get(route('catalog.index', ['promo' => 1, 'po' => 1]))
            ->assertOk()
            ->assertSee('Paket Promo Preorder')
            ->assertDontSee('Produk Toko Libur');

        $this->actingAs($customer)
            ->post(route('cart.store', $promoPoProduct), [
                'quantity' => 1,
                'buy_now' => 1,
            ])
            ->assertRedirect(route('checkout.index'));

        $holidayBundle = ProductBundle::create([
            'business_id' => $holidayBusiness->id,
            'name' => 'Paket Libur',
            'slug' => 'paket-libur',
            'bundle_price' => 50000,
            'is_active' => true,
        ]);
        ProductBundleItem::create([
            'product_bundle_id' => $holidayBundle->id,
            'product_id' => $regularProduct->id,
            'quantity' => 1,
        ]);

        $this->actingAs($customer)
            ->post(route('bundles.cart', $holidayBundle))
            ->assertSessionHas('error');
    }

    public function test_customer_map_demands_and_notifications_filters(): void
    {
        $customer = User::factory()->create();
        $category = Category::factory()->create();

        BusinessProfile::factory()->create([
            'name' => 'Kopi Puncak Bogor',
            'city' => 'Bogor',
            'category_id' => $category->id,
            'latitude' => -6.6001,
            'longitude' => 106.8001,
        ]);

        DemandRequest::factory()->create([
            'user_id' => $customer->id,
            'category_id' => $category->id,
            'title' => 'Snack Terbuka',
            'status' => DemandRequest::STATUS_OPEN,
        ]);
        DemandRequest::factory()->create([
            'user_id' => $customer->id,
            'category_id' => $category->id,
            'title' => 'Snack Batal',
            'status' => DemandRequest::STATUS_CANCELLED,
        ]);

        $this->get(route('map.index', ['q' => 'Puncak']))
            ->assertOk()
            ->assertSee('Kopi Puncak Bogor');

        $this->actingAs($customer)
            ->get(route('demands.index', ['status' => 'open']))
            ->assertOk()
            ->assertSee('Snack Terbuka')
            ->assertDontSee('Snack Batal');

        $this->actingAs($customer)
            ->get(route('notifications.index', ['filter' => 'unread']))
            ->assertOk();
    }

    public function test_direct_product_reviews_store_in_reviews_table_and_render_on_pdp(): void
    {
        $customer = User::factory()->create(['name' => 'Siti Pembeli']);
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id, 'stock' => 5]);

        $order = Order::create([
            'user_id' => $customer->id,
            'code' => 'RNY-P-REV-1',
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_COMPLETED,
            'payment_method' => 'sandbox',
            'payment_status' => Order::PAYMENT_PAID,
            'delivery_method' => 'pickup',
            'total' => $product->price,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => 1,
            'price' => $product->price,
            'subtotal' => $product->price,
        ]);
        OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'status' => Order::STATUS_COMPLETED,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
        ]);

        $this->actingAs($customer)
            ->post(route('products.reviews.store', $product), [
                'rating' => 5,
                'comment' => 'Rasa mantap dan kemasan sangat aman.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('reviews', [
            'order_id' => $order->id,
            'product_id' => $product->id,
            'business_id' => $business->id,
            'rating' => 5,
            'comment' => 'Rasa mantap dan kemasan sangat aman.',
        ]);

        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSee('Rating &amp; Komentar Pembeli', false)
            ->assertSee('Rasa mantap dan kemasan sangat aman.');
    }

    public function test_adding_same_product_twice_merges_quantity_and_cart_has_no_voucher_sidebar(): void
    {
        $customer = User::factory()->create();
        $product = Product::factory()->create(['name' => 'Lapis Talas Bogor', 'stock' => 10, 'price' => 35000]);

        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 1])->assertRedirect();
        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 2])->assertRedirect();

        $items = app(CartService::class)->items();
        $this->assertCount(1, $items);
        $this->assertSame(3, $items->first()['quantity']);

        $this->actingAs($customer)
            ->get(route('cart.index'))
            ->assertOk()
            ->assertSee('Checkout Produk Ini')
            ->assertDontSee('Ringkasan Simpanan')
            ->assertDontSee('Voucher promo');

        $this->actingAs($customer)
            ->get(route('checkout.index'))
            ->assertOk()
            ->assertSee('Voucher &amp; Gratis Ongkir', false)
            ->assertSee('Lapis Talas Bogor');
    }

    public function test_cart_checkout_item_focuses_single_product_and_multi_item_demand_stores_items(): void
    {
        $customer = User::factory()->create();
        $category = Category::factory()->create();
        $productA = Product::factory()->create(['name' => 'Produk Pertama', 'stock' => 5, 'price' => 30000]);
        $productB = Product::factory()->create(['name' => 'Produk Kedua', 'stock' => 5, 'price' => 45000]);

        $this->actingAs($customer)->post(route('cart.store', $productA), ['quantity' => 1]);
        $this->actingAs($customer)->post(route('cart.store', $productB), ['quantity' => 1]);

        $this->actingAs($customer)
            ->post(route('cart.checkout-item'), ['cart_key' => (string) $productB->id])
            ->assertRedirect(route('checkout.index'));

        $this->actingAs($customer)
            ->get(route('checkout.index'))
            ->assertOk()
            ->assertSee('Produk Kedua')
            ->assertDontSee('Produk Pertama');

        $this->actingAs($customer)
            ->post(route('demands.store'), [
                'title' => 'Hampers Acara Tahunan',
                'category_id' => $category->id,
                'max_budget' => 10000000,
                'deadline' => now()->addDays(7)->toDateString(),
                'city' => 'Bogor',
                'items' => [
                    ['name' => 'Kopi Bogor 250g', 'quantity' => 40, 'unit' => 'pack', 'notes' => 'Biji sangrai'],
                    ['name' => 'Lapis Talas Mini', 'quantity' => 60, 'unit' => 'box', 'notes' => 'Keju'],
                ],
            ])
            ->assertRedirect();

        $demand = DemandRequest::query()->where('title', 'Hampers Acara Tahunan')->firstOrFail();
        $this->assertSame(100, $demand->quantity);
        $this->assertCount(2, $demand->items);

        $this->actingAs($customer)
            ->get(route('demands.show', $demand))
            ->assertOk()
            ->assertSee('Kopi Bogor 250g')
            ->assertSee('Lapis Talas Mini');
    }

    public function test_realtime_filter_attributes_present_on_customer_pages_except_home(): void
    {
        $customer = User::factory()->create();

        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('data-realtime-filter', false);

        $this->get(route('catalog.index'))
            ->assertOk()
            ->assertSee('data-realtime-filter', false);

        $this->get(route('map.index'))
            ->assertOk()
            ->assertSee('data-realtime-filter', false);

        $this->actingAs($customer)
            ->get(route('orders.index'))
            ->assertOk()
            ->assertSee('data-realtime-filter', false);

        $this->actingAs($customer)
            ->get(route('demands.index'))
            ->assertOk()
            ->assertSee('data-realtime-filter', false);
    }

    public function test_partial_cart_quantity_checkout_and_free_shipping_voucher(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create(['is_on_holiday' => false]);
        $product = Product::factory()->create([
            'business_id' => $business->id,
            'name' => 'Teh Herbal Bogor',
            'price' => 30000,
            'stock' => 20,
        ]);

        // Add same product 3 times to accumulate qty=3 on a single cart row
        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 1]);
        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 1]);
        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 1]);

        // Create a Free Shipping voucher via UMKM endpoint
        $this->actingAs($business->user)
            ->post(route('umkm.vouchers.store'), [
                'code' => 'ONGKIRGRATIS',
                'name' => 'Gratis Ongkir Min 25rb',
                'type' => 'free_shipping',
                'value' => 0,
                'min_order' => 25000,
            ])
            ->assertRedirect();

        // Checkout only 1 of the 3 saved items
        $this->actingAs($customer)
            ->post(route('cart.checkout-item'), [
                'cart_key' => (string) $product->id,
                'checkout_qty' => 1,
            ])
            ->assertRedirect(route('checkout.index'));

        $this->actingAs($customer)
            ->get(route('checkout.index'))
            ->assertOk()
            ->assertSee('ONGKIRGRATIS')
            ->assertSee('Gratis Ongkir')
            ->assertSee('Sisa 2 tetap di keranjang');

        $this->actingAs($customer)
            ->post(route('cart.voucher.apply'), ['voucher_code' => 'ONGKIRGRATIS'])
            ->assertSessionHasNoErrors();

        $this->actingAs($customer)
            ->post(route('checkout.store'), [
                'payment_method' => 'sandbox',
                'delivery_method' => 'delivery',
                'shipping_address' => 'Jl. Pajajaran No. 12, Bogor',
            ])
            ->assertRedirect();

        $order = Order::query()->latest('id')->firstOrFail();
        $this->assertSame('ONGKIRGRATIS', $order->voucher_code);
        $this->assertGreaterThan(0, (float) $order->discount_amount);
        $this->assertEquals(30000.0, (float) $order->total);

        // Order show left part total and right summary card total must match (both Rp 30.000)
        $expectedUnformattedMismatch = rupiah(30000 + (float) $order->discount_amount);
        $this->actingAs($customer)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertDontSee($expectedUnformattedMismatch);

        // Cart should still keep remaining qty = 2 with only ONE qty input on the cart page
        $this->actingAs($customer)
            ->get(route('cart.index'))
            ->assertOk()
            ->assertSee('Teh Herbal Bogor')
            ->assertDontSee('name="checkout_qty" class="input', false);

        $this->assertSame(2, app(CartService::class)->count());
    }

    public function test_gateway_simulation_page_chat_product_context_and_realtime_tracking(): void
    {
        $customer = User::factory()->create();
        $category = Category::factory()->create();
        $business = BusinessProfile::factory()->create([
            'category_id' => $category->id,
            'payment_qris_image' => 'qris/umkm-test-qris.png',
        ]);
        $product = Product::factory()->create([
            'business_id' => $business->id,
            'category_id' => $category->id,
            'name' => 'Keripik Talas Premium',
            'price' => 25000,
            'stock' => 15,
        ]);

        // Chat started from product detail should attach product preview & inline reply card
        $chatResponse = $this->actingAs($customer)
            ->post(route('chat.start', $business), ['product_id' => $product->id]);
        $chatResponse->assertRedirect();
        $redirectUrl = $chatResponse->headers->get('Location');

        $this->actingAs($customer)
            ->get($redirectUrl)
            ->assertOk()
            ->assertSee('Membalas / Menanyakan Produk')
            ->assertSee('Keripik Talas Premium');

        $conversation = Conversation::query()->firstOrFail();
        $this->actingAs($customer)
            ->post(route('chat.store', $conversation), [
                'body' => 'Halo, stok masih ada?',
                'product_id' => $product->id,
            ])
            ->assertRedirect(route('chat.show', $conversation));

        $this->actingAs($customer)
            ->get(route('chat.show', $conversation))
            ->assertOk()
            ->assertSee('Produk ditanyakan')
            ->assertSee('Keripik Talas Premium');

        // Create delivery sandbox order & check the FR-39 gateway simulation
        // page (per-UMKM breakdown, pay/cancel actions, no store QRIS image)
        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 1]);
        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'sandbox',
            'delivery_method' => 'delivery',
            'shipping_address' => 'Jl. Surya Kencana No. 88, Bogor',
        ])->assertRedirect();

        $order = Order::query()->latest('id')->firstOrFail();

        $this->actingAs($customer)
            ->get(route('orders.gateway-simulation', $order))
            ->assertOk()
            ->assertSee('RANAYA Pay (Simulasi Gateway — Demo)')
            ->assertSee('Simulasi Payment Gateway')
            ->assertSee('Rincian tagihan per UMKM')
            ->assertSee($business->name)
            ->assertSee('QRIS (Simulasi)')
            ->assertSee('Bayar (Simulasi)')
            ->assertSee('Batalkan')
            ->assertDontSee('QRIS Demo @techcomfest')
            ->assertDontSee('umkm-test-qris.png');

        $this->actingAs($customer)
            ->post(route('orders.sandbox.simulate', $order), [
                'channel' => 'qris',
                'outcome' => 'failed',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->actingAs($customer)
            ->post(route('orders.sandbox.simulate', $order), [
                'channel' => 'qris',
                'outcome' => 'success',
            ])
            ->assertRedirect(route('orders.show', $order));

        $this->actingAs($business->user)
            ->patch(route('umkm.orders.status', $order), ['status' => 'processing'])
            ->assertRedirect();

        // UMKM updates live delivery tracking location
        $this->actingAs($business->user)
            ->patch(route('umkm.orders.tracking', $order), [
                'tracking_stage' => 'near_destination',
                'tracking_location' => 'Simpang Tugu Kujang, Bogor',
                'delivery_notes' => 'Kurir tiba sekitar 10 menit lagi',
            ])
            ->assertRedirect();

        $this->actingAs($customer)
            ->getJson(route('orders.payment-status', $order))
            ->assertOk()
            ->assertJsonPath('parts.0.tracking_stage', 'near_destination')
            ->assertJsonPath('parts.0.tracking_location', 'Simpang Tugu Kujang, Bogor');

        $this->actingAs($customer)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Status &amp; Pelacakan Pesanan', false)
            ->assertDontSee('Pelacakan Pengantaran Realtime ·')
            ->assertSee('Simpang Tugu Kujang, Bogor')
            ->assertSee('Kurir mendekati lokasi Anda');
    }

    public function test_demand_create_displays_real_database_savings_stats(): void
    {
        $customer = User::factory()->create();
        $category = Category::factory()->create();
        $business = BusinessProfile::factory()->create(['category_id' => $category->id]);

        $demand = DemandRequest::factory()->create([
            'user_id' => $customer->id,
            'category_id' => $category->id,
            'max_budget' => 1000000,
        ]);

        DemandOffer::create([
            'demand_request_id' => $demand->id,
            'business_id' => $business->id,
            'price' => 800000,
            'estimated_days' => 3,
            'status' => DemandOffer::STATUS_ACCEPTED,
        ]);

        $this->actingAs($customer)
            ->get(route('demands.create'))
            ->assertOk()
            ->assertSee('Data Nyata Penawaran di RANAYA')
            ->assertSee('Rata-rata lebih hemat Rp 200.000')
            ->assertSee('20,0% di bawah budget maksimal');
    }

    public function test_customer_refund_center_end_to_end_with_admin_approval_and_payout(): void
    {
        $customer = User::factory()->create(['name' => 'Rina Pembeli']);
        $admin = User::factory()->admin()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create([
            'business_id' => $business->id,
            'name' => 'Kopi Organik Gunung Salak',
            'price' => 75000,
            'stock' => 10,
        ]);

        // 1. FR-39: refund uang nyata memakai pesanan transfer lama yang
        // dibangun langsung di DB (lunas nyata, bukti terisi, bukan
        // simulasi) — checkout baru selalu menjadi simulasi gateway.
        $order = Order::create([
            'user_id' => $customer->id,
            'code' => 'RNY-REFUND-LEGACY',
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'transfer',
            'is_sandbox' => false,
            'payment_status' => Order::PAYMENT_PAID,
            'paid_at' => now()->subHour(),
            'delivery_method' => 'pickup',
            'total' => 75000,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => 1,
            'price' => 75000,
            'subtotal' => 75000,
        ]);
        $product->decrement('stock');
        $part = OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'status' => Order::STATUS_PENDING,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
            'payment_proof' => 'payment-proofs/bukti.jpg',
            'paid_via_simulation' => false,
        ]);
        $this->assertFalse($part->isSimulationPaid());

        $this->actingAs($business->user)->patch(route('umkm.orders.status', $order), [
            'status' => Order::STATUS_PROCESSING,
        ])->assertRedirect();

        // 2. Customer visits Pusat Refund and sees eligible paid order even while processing
        $this->actingAs($customer)
            ->get(route('refunds.index'))
            ->assertOk()
            ->assertSee('Pusat Refund &amp; Komplain', false)
            ->assertSee($order->code)
            ->assertSee('Kopi Organik Gunung Salak');

        // 3. Customer submits refund request with bank destination
        $this->actingAs($customer)
            ->post(route('refunds.store'), [
                'order_business_id' => $part->id,
                'reason' => 'tidak_sesuai',
                'description' => 'Pesanan terlalu lama diproses dan varian tidak sesuai kesepakatan.',
                'refund_method' => 'bank_transfer',
                'refund_provider' => 'BCA',
                'refund_account_number' => '8810998877',
                'refund_account_holder' => 'Rina Pembeli',
            ])
            ->assertRedirect(route('refunds.index'));

        $dispute = OrderDispute::query()->latest('id')->firstOrFail();
        $this->assertSame('BCA', $dispute->refund_provider);
        $this->assertSame('8810998877', $dispute->refund_account_number);
        $this->assertEquals(75000.0, (float) $dispute->refund_amount);

        // Admin sees destination account on Disputes page and approves refund
        $this->actingAs($admin)
            ->get(route('admin.disputes.index'))
            ->assertOk()
            ->assertSee('8810998877')
            ->assertSee('BCA');

        $this->actingAs($admin)
            ->patch(route('admin.disputes.refund', $dispute), [
                'admin_note' => 'Refund disetujui sesuai bukti pengajuan customer.',
            ])
            ->assertRedirect();

        // Admin marks refund transferred to customer
        $this->actingAs($admin)
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('8810998877');

        $this->actingAs($admin)
            ->patch(route('admin.orders.refunded', $order))
            ->assertRedirect();

        // Customer sees completed payout on Pusat Refund
        $this->actingAs($customer)
            ->get(route('refunds.index'))
            ->assertOk()
            ->assertSee('Dana Ditransfer')
            ->assertSee('Rp 75.000');
    }

    public function test_admin_permissions_platform_vouchers_bundle_guard_and_umkm_direct_refund(): void
    {
        // 1. Admin permission enforcement: verification-only admin cannot access finance or settings
        $verifierAdmin = User::factory()->admin()->create([
            'admin_permissions' => ['verification'],
        ]);
        $superAdmin = User::factory()->admin()->create([
            'admin_permissions' => ['super'],
        ]);

        $this->actingAs($verifierAdmin)->get(route('admin.businesses.index'))->assertOk();
        $this->actingAs($verifierAdmin)->get(route('admin.settings.edit'))->assertForbidden();
        $this->actingAs($verifierAdmin)->get(route('admin.vouchers.index'))->assertForbidden();
        $this->actingAs($verifierAdmin)->get(route('admin.orders.index'))->assertForbidden();

        // 2. Super Admin can manage platform-wide vouchers
        $this->actingAs($superAdmin)
            ->post(route('admin.vouchers.store'), [
                'code' => 'RANAYAPLAT10',
                'name' => 'Promo Platform 10%',
                'type' => 'percent',
                'value' => 10,
                'max_discount' => 25000,
                'min_order' => 20000,
            ])
            ->assertRedirect();

        $platformVoucher = Voucher::query()->where('code', 'RANAYAPLAT10')->firstOrFail();
        $this->assertNull($platformVoucher->business_id);

        // 3. UMKM Bundle collaboration enforces partner selection for external products
        $businessA = BusinessProfile::factory()->create();
        $businessB = BusinessProfile::factory()->create();
        $productA = Product::factory()->create(['business_id' => $businessA->id, 'stock' => 10]);
        $productB = Product::factory()->create(['business_id' => $businessB->id, 'stock' => 10]);

        $this->actingAs($businessA->user)
            ->post(route('umkm.bundles.store'), [
                'name' => 'Paket Tanpa Izin',
                'bundle_price' => 50000,
                'product_ids' => [$productA->id, $productB->id],
            ])
            ->assertSessionHasErrors('product_ids');

        // 4. UMKM Voucher update & delete
        $this->actingAs($businessA->user)
            ->post(route('umkm.vouchers.store'), [
                'code' => 'TOKO15',
                'name' => 'Diskon Awal',
                'type' => 'fixed',
                'value' => 15000,
                'min_order' => 30000,
            ])
            ->assertRedirect();

        $shopVoucher = Voucher::query()->where('code', 'TOKO15')->firstOrFail();
        $this->actingAs($businessA->user)
            ->patch(route('umkm.vouchers.update', $shopVoucher), [
                'name' => 'Diskon Revisi',
                'value' => 12000,
                'min_order' => 25000,
            ])
            ->assertRedirect();
        $this->assertSame('Diskon Revisi', $shopVoucher->fresh()->name);

        // 5. UMKM can mark direct refund transferred + damaged item dispute does NOT restock damaged goods
        // FR-39: jalur refund uang nyata memakai pesanan transfer lama di DB.
        $customer = User::factory()->create();
        $order = Order::create([
            'user_id' => $customer->id,
            'code' => 'RNY-DIRECT-REFUND-LEGACY',
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'transfer',
            'is_sandbox' => false,
            'payment_status' => Order::PAYMENT_PAID,
            'paid_at' => now()->subHour(),
            'delivery_method' => 'pickup',
            'total' => (float) $productB->price,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'business_id' => $businessB->id,
            'product_id' => $productB->id,
            'name' => $productB->name,
            'quantity' => 1,
            'price' => (float) $productB->price,
            'subtotal' => (float) $productB->price,
        ]);
        $productB->decrement('stock'); // 10 -> 9 seperti saat checkout
        $partB = OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $businessB->id,
            'status' => Order::STATUS_PENDING,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
            'payment_proof' => 'payment-proofs/bukti-b.jpg',
            'paid_via_simulation' => false,
        ]);
        $this->assertFalse($partB->isSimulationPaid());

        $this->actingAs($businessB->user)->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_PROCESSING]);

        $this->actingAs($customer)->post(route('refunds.store'), [
            'order_business_id' => $partB->id,
            'reason' => 'barang_rusak',
            'description' => 'Produk rusak saat pengemasan sebelum diambil.',
            'refund_method' => 'bank_transfer',
            'refund_provider' => 'BCA',
            'refund_account_number' => '7778889990',
            'refund_account_holder' => $customer->name,
        ])->assertRedirect();

        $dispute = OrderDispute::query()->latest('id')->firstOrFail();
        $this->actingAs($superAdmin)->patch(route('admin.disputes.refund', $dispute), [
            'admin_note' => 'Setuju refund karena barang cacat.',
        ])->assertRedirect();

        // Stock of damaged item must stay 9 (not restocked to 10!)
        $this->assertSame(9, $productB->fresh()->stock);

        // UMKM transfers refund directly to customer and marks completed
        $this->actingAs($businessB->user)
            ->patch(route('umkm.orders.refunded', $order), [
                'refund_reference' => 'TRF-BCA-001',
            ])
            ->assertRedirect();

        $order->refresh();
        $this->assertSame(Order::REFUND_REFUNDED, $order->refund_status);
        $this->assertSame('TRF-BCA-001', $order->refund_reference);
    }

    public function test_admin_annual_event_umkm_opt_in_cms_and_realtime_filters_without_audit_logs(): void
    {
        $this->assertFalse(Schema::hasTable('audit_logs'));
        $this->assertFalse(Route::has('admin.audit-logs.index'));

        $superAdmin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'admin_permissions' => ['super'],
        ]);

        $business = BusinessProfile::factory()->create(['status' => BusinessProfile::STATUS_APPROVED]);
        $otherBusiness = BusinessProfile::factory()->create(['status' => BusinessProfile::STATUS_APPROVED]);

        $product = Product::factory()->create([
            'business_id' => $business->id,
            'price' => 100000,
            'stock' => 10,
        ]);
        $otherProduct = Product::factory()->create([
            'business_id' => $otherBusiness->id,
            'price' => 100000,
            'stock' => 10,
        ]);

        // 1. Admin creates Big Annual Event (not visible/usable for stores until UMKM opts in)
        $this->actingAs($superAdmin)
            ->post(route('admin.vouchers.store'), [
                'code' => 'BOGOR2026',
                'event_title' => 'Festival UMKM Bogor 2026',
                'event_badge' => 'Event Tahunan',
                'event_tagline' => 'Diskon akbar produk lokal pilihan Bogor.',
                'type' => 'fixed',
                'value' => 20000,
                'min_order' => 50000,
            ])
            ->assertRedirect();

        $event = Voucher::query()->where('code', 'BOGOR2026')->firstOrFail();
        $this->assertTrue($event->is_event);
        $this->assertSame(0, $event->participatingBusinesses()->count());

        // 2. UMKM opts in via umkm.events.toggle
        $this->actingAs($business->user)
            ->post(route('umkm.events.toggle', $event))
            ->assertRedirect();

        $this->assertTrue($event->fresh()->isEligibleForBusiness($business->id));
        $this->assertFalse($event->fresh()->isEligibleForBusiness($otherBusiness->id));

        // 3. Customer sees active event on Home & Catalog and voucher validates participation
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Festival UMKM Bogor 2026')
            ->assertSee('BOGOR2026');

        $this->get(route('catalog.index'))
            ->assertOk()
            ->assertSee('Festival UMKM Bogor 2026')
            ->assertSee('BOGOR2026');

        $customer = User::factory()->create();
        $this->actingAs($customer)->post(route('cart.store', $otherProduct), ['quantity' => 1]);
        $this->actingAs($customer)
            ->post(route('cart.voucher.apply'), ['voucher_code' => 'BOGOR2026'])
            ->assertSessionHasErrors('voucher_code');
        $this->actingAs($customer)
            ->post(route('checkout.store'), [
                'payment_method' => 'sandbox',
                'delivery_method' => 'pickup',
            ])
            ->assertRedirect();
        $nonParticipatingOrder = Order::query()->latest('id')->firstOrFail();
        $this->assertSame(0.0, (float) $nonParticipatingOrder->discount_amount);

        // Participating store DOES receive the annual event discount
        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 1]);
        $this->actingAs($customer)
            ->post(route('cart.voucher.apply'), ['voucher_code' => 'BOGOR2026'])
            ->assertRedirect();
        $this->actingAs($customer)
            ->post(route('checkout.store'), [
                'payment_method' => 'sandbox',
                'delivery_method' => 'pickup',
            ])
            ->assertRedirect();
        $participatingOrder = Order::query()->latest('id')->firstOrFail();
        $this->assertSame(20000.0, (float) $participatingOrder->discount_amount);

        // 4. Admin CMS update (including logo & favicon) & reset integrates cleanly with Home, Auth & Dashboard
        Storage::fake('public');

        $this->actingAs($superAdmin)
            ->get(route('admin.cms.edit'))
            ->assertOk()
            ->assertSee('Content Management System')
            ->assertSee('Identitas Brand (Logo &amp; Favicon)', false)
            ->assertSee('updatePreview')
            ->assertDontSee('Live Storefront Preview');

        $fakeLogo = UploadedFile::fake()->image('ranaya-logo.png', 200, 200);
        $fakeFavicon = UploadedFile::fake()->image('ranaya-favicon.png', 64, 64);

        $this->actingAs($superAdmin)
            ->patch(route('admin.cms.update'), [
                'site_logo' => $fakeLogo,
                'site_favicon' => $fakeFavicon,
                'announcement_enabled' => '1',
                'announcement_badge' => 'Pesta Rakyat',
                'announcement_text' => 'Promo Festival Bogor sepanjang bulan ini.',
                'announcement_link_text' => 'Cek Promo',
                'announcement_link_url' => '/katalog',
                'hero_eyebrow' => 'Karya Asli Bogor 2026',
                'hero_title' => 'Karya Lokal,',
                'hero_highlight' => 'mendunia.',
                'hero_subtitle' => 'Platform belanja langsung ke pengrajin Bogor.',
                'hero_primary_cta_text' => 'Belanja Sekarang',
                'hero_primary_cta_url' => '/katalog',
                'hero_secondary_cta_text' => 'Ajukan Kebutuhan',
                'hero_secondary_cta_url' => '/permintaan/baru',
                'hero_card_eyebrow' => 'Permintaan Khusus',
                'hero_card_title' => 'Pesan Partai Besar',
                'hero_card_desc' => 'Hubungkan kebutuhan Anda ke UMKM pilihan.',
                'hero_step_1_label' => '1. Tulis',
                'hero_step_1_value' => 'Rincian jelas',
                'hero_step_2_label' => '2. Pilih',
                'hero_step_2_value' => 'Tawaran terbaik',
                'hero_step_3_label' => '3. Selesai',
                'hero_step_3_value' => 'Langsung kirim',
                'hero_floating_title' => 'Langsung ke UMKM',
                'hero_floating_desc' => 'Tanpa perantara penahanan saldo.',
                'event_section_enabled' => '1',
                'event_section_title' => 'Sorotan Festival Bogor',
                'event_section_subtitle' => 'Klaim kode event resmi di toko berpartisipasi.',
                'pillar_1_title' => 'Asli Bogor',
                'pillar_1_desc' => 'Produk lokal terkurasi.',
                'pillar_2_title' => 'Transparan',
                'pillar_2_desc' => 'Pembayaran langsung ke toko.',
                'pillar_3_title' => 'Terlindung',
                'pillar_3_desc' => 'Komplain ditangani moderator.',
                'footer_tagline' => 'Marketplace kebanggaan warga Bogor.',
                'footer_city' => 'Kota Bogor',
                'footer_email' => 'cs@ranaya.id',
                'footer_whatsapp' => '0811-2233-4455',
                'footer_instagram' => '@ranayabogor',
                'footer_copyright' => '© 2026 RANAYA Bogor',
            ])
            ->assertRedirect(route('admin.cms.edit'));

        $cmsState = app(CmsService::class)->all();
        $this->assertNotEmpty($cmsState['site_logo_path']);
        $this->assertNotEmpty($cmsState['site_favicon_path']);
        $logoUrl = Storage::url($cmsState['site_logo_path']);
        $faviconUrl = Storage::url($cmsState['site_favicon_path']);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Promo Festival Bogor sepanjang bulan ini.')
            ->assertSee('Karya Asli Bogor 2026')
            ->assertSee('cs@ranaya.id')
            ->assertSee($logoUrl, false)
            ->assertSee($faviconUrl, false);

        auth()->logout();
        $this->get(route('login'))
            ->assertOk()
            ->assertSee($logoUrl, false)
            ->assertSee($faviconUrl, false);

        $this->actingAs($superAdmin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Content Management System')
            ->assertSee('dash-hero', false)
            ->assertSee($logoUrl, false)
            ->assertSee($faviconUrl, false);

        $this->actingAs($business->user)
            ->get(route('umkm.dashboard'))
            ->assertOk()
            ->assertSee('dash-hero', false);

        $this->actingAs($superAdmin)
            ->post(route('admin.cms.reset'))
            ->assertRedirect(route('admin.cms.edit'));

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('UMKM Lokal Bogor · Kurasi &amp; Demand Matching', false);

        // 5. All Admin & UMKM filter forms expose realtime attributes
        foreach ([
            route('admin.businesses.index'),
            route('admin.orders.index'),
            route('admin.products.index'),
            route('admin.demands.index'),
            route('admin.disputes.index'),
            route('admin.reports.index'),
            route('admin.reviews.index'),
            route('admin.transactions.index'),
            route('admin.users.index'),
        ] as $adminFilterRoute) {
            $this->actingAs($superAdmin)
                ->get($adminFilterRoute)
                ->assertOk()
                ->assertSee('data-realtime-filter', false);
        }

        foreach ([
            route('umkm.orders.index'),
            route('umkm.products.index'),
            route('umkm.transactions.index'),
        ] as $umkmFilterRoute) {
            $this->actingAs($business->user)
                ->get($umkmFilterRoute)
                ->assertOk()
                ->assertSee('data-realtime-filter', false);
        }
    }
}
