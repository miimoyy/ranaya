<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\UserAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * FR-41 (bug 3–6 dari UAT lanjutan):
 * - Bug 3: daftar pesanan pembeli & admin menampilkan "Rp 0" untuk
 *   pesanan batal karena total tersimpan direkalkulasi menjadi 0;
 *   daftar harus menampilkan total pesanan sebenarnya.
 * - Bug 4: dialog konfirmasi menampilkan entitas mentah "&amp;"
 *   karena nama di-escape dua kali (atribut komponen polos berisi
 *   echo + echo lagi di dalam komponen).
 * - Bug 5: kartu produk di chat menampilkan harga dasar katalog,
 *   bukan harga varian yang dipesan (snapshot order item).
 * - Bug 6: definisi pendapatan "lunas & tidak dibatalkan" tidak
 *   menyebut pengecualian simulasi.
 */
class Fr41CancelledTotalChatPriceFinanceTextTest extends TestCase
{
    use RefreshDatabase;

    // ------------------------------------------------------------------
    // Bug 3 — total pesanan batal di daftar
    // ------------------------------------------------------------------

    private function makeCancelledOrder(User $customer, BusinessProfile $business): Order
    {
        // Bentuk data sesudah pembatalan penuh: total tersimpan 0 hasil
        // recalculateOrderTotal, item & ongkir bagian tetap tercatat.
        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'status' => Order::STATUS_CANCELLED,
            'total' => 0,
            'discount_amount' => 0,
        ]);

        $product = Product::factory()->create(['business_id' => $business->id, 'price' => 60000]);

        OrderItem::factory()->create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => 1,
            'price' => 60000,
            'subtotal' => 60000,
        ]);

        OrderBusiness::factory()->create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'status' => Order::STATUS_CANCELLED,
            'payment_status' => OrderBusiness::PAYMENT_UNPAID,
            'shipping_fee' => 15000,
        ]);

        return $order;
    }

    public function test_display_total_returns_original_total_for_cancelled_order(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();

        $cancelled = $this->makeCancelledOrder($customer, $business);
        // 60.000 produk + 15.000 ongkir = total sebenarnya sebelum batal.
        $this->assertSame(75000.0, $cancelled->fresh(['items', 'orderBusinesses'])->displayTotal());

        // Pesanan aktif memakai total tersimpan apa adanya.
        $active = Order::factory()->create(['user_id' => $customer->id, 'total' => 50000]);
        $this->assertSame(50000.0, $active->displayTotal());

        // Sebagian batal: total tersimpan sudah hanya bagian aktif.
        $partial = Order::factory()->create([
            'user_id' => $customer->id,
            'status' => Order::STATUS_PROCESSING,
            'total' => 50000,
        ]);
        OrderItem::factory()->create([
            'order_id' => $partial->id,
            'business_id' => $business->id,
            'quantity' => 1,
            'price' => 30000,
            'subtotal' => 30000,
        ]);
        OrderBusiness::factory()->create([
            'order_id' => $partial->id,
            'business_id' => $business->id,
            'status' => Order::STATUS_CANCELLED,
            'shipping_fee' => 10000,
        ]);
        $this->assertSame(50000.0, $partial->fresh(['items', 'orderBusinesses'])->displayTotal());
    }

    public function test_buyer_order_list_shows_original_total_for_cancelled_order(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $this->makeCancelledOrder($customer, $business);

        $this->actingAs($customer)
            ->get(route('orders.index'))
            ->assertOk()
            ->assertSee('Rp 75.000')
            ->assertSee('Dibatalkan')
            ->assertDontSee('Rp 0');
    }

    public function test_admin_order_list_shows_original_total_for_cancelled_order(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $this->makeCancelledOrder($customer, $business);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('Rp 75.000')
            ->assertSee('Dibatalkan')
            ->assertDontSee('Rp 0');
    }

    // FR-41b — header & ringkasan detail pesanan batal memakai
    // displayTotal() yang sama dengan daftar (bukan total tersimpan Rp 0).

    public function test_buyer_order_detail_shows_original_total_for_cancelled_order(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $order = $this->makeCancelledOrder($customer, $business);

        $this->actingAs($customer)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Total sebelum dibatalkan')
            ->assertSee('Rp 75.000')
            ->assertSee('Rp 60.000')
            ->assertSee('Rp 15.000')
            ->assertSee('tidak ditagihkan');
    }

    public function test_admin_order_detail_shows_original_total_for_cancelled_order(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $order = $this->makeCancelledOrder($customer, $business);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Total sebelum dibatalkan')
            ->assertSee('Rp 75.000')
            ->assertSee('Rp 60.000')
            ->assertSee('Rp 15.000');
    }

    public function test_umkm_order_detail_shows_original_part_total_for_cancelled_part(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $order = $this->makeCancelledOrder($customer, $business);

        $this->actingAs($business->user)
            ->get(route('umkm.orders.show', $order))
            ->assertOk()
            ->assertSee('Total bagian sebelum dibatalkan')
            ->assertSee('Rp 75.000')
            ->assertSee('tidak ada pendapatan dari bagian ini');
    }

    public function test_admin_dashboard_transactions_and_user_detail_show_original_total_for_cancelled_order(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $this->makeCancelledOrder($customer, $business);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Rp 75.000');

        $this->actingAs($admin)
            ->get(route('admin.transactions.index'))
            ->assertOk()
            ->assertSee('Rp 75.000');

        $this->actingAs($admin)
            ->get(route('admin.users.show', $customer))
            ->assertOk()
            ->assertSee('Rp 75.000');
    }

    // ------------------------------------------------------------------
    // Bug 4 — escape ganda di dialog konfirmasi
    // ------------------------------------------------------------------

    public function test_confirm_receipt_dialog_does_not_double_escape_business_name(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create(['name' => 'Kopi & Kue Cipaku']);
        $product = Product::factory()->create(['business_id' => $business->id, 'price' => 60000]);

        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'status' => Order::STATUS_SHIPPED,
            'payment_status' => Order::PAYMENT_PAID,
            'delivery_method' => 'delivery',
            'shipping_address' => 'Jl. Uji No. 1, Bogor',
            'total' => 75000,
        ]);
        OrderItem::factory()->create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => 1,
            'price' => 60000,
            'subtotal' => 60000,
        ]);
        OrderBusiness::factory()->create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'status' => Order::STATUS_SHIPPED,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
            'shipping_fee' => 15000,
        ]);

        $this->actingAs($customer)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('bagian dari Kopi & Kue Cipaku akan ditandai selesai')
            ->assertDontSee('&amp;amp;', false);
    }

    public function test_delete_category_and_address_dialogs_do_not_double_escape_names(): void
    {
        Category::factory()->create(['name' => 'Minuman & Makanan', 'slug' => 'minuman-makanan-fr41']);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.categories.index'))
            ->assertOk()
            ->assertSee('Hapus kategori Minuman & Makanan?')
            ->assertDontSee('&amp;amp;', false);

        $customer = User::factory()->create();
        UserAddress::factory()->create(['user_id' => $customer->id, 'label' => 'Rumah & Kantor']);

        $this->actingAs($customer)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Hapus alamat Rumah & Kantor?')
            ->assertDontSee('&amp;amp;', false);
    }

    // ------------------------------------------------------------------
    // Bug 5 — harga varian yang dipesan di chat
    // ------------------------------------------------------------------

    private function makeVariantOrderScenario(): array
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create(['name' => 'Kopi Cipaku']);
        $product = Product::factory()->create([
            'business_id' => $business->id,
            'name' => 'Kopi Robusta Cipaku',
            'price' => 60000,
        ]);
        $variant = ProductVariant::factory()->create([
            'product_id' => $product->id,
            'name' => 'Dark',
            'price' => 70000,
        ]);

        // Total pesanan 85.000 (varian 70.000 + ongkir 15.000) agar chip
        // pesanan berbeda dari harga kartu produk.
        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'status' => Order::STATUS_PROCESSING,
            'payment_status' => Order::PAYMENT_PAID,
            'total' => 85000,
        ]);
        OrderItem::factory()->create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'name' => $product->name,
            'variant_name' => 'Dark',
            'quantity' => 1,
            'price' => 70000,
            'subtotal' => 70000,
        ]);
        OrderBusiness::factory()->create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'status' => Order::STATUS_PROCESSING,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
            'shipping_fee' => 15000,
        ]);

        $conversation = Conversation::create([
            'user_id' => $customer->id,
            'business_id' => $business->id,
            'order_id' => $order->id,
            'last_message_at' => now(),
        ]);

        return [$customer, $business, $product, $order, $conversation];
    }

    public function test_chat_message_product_card_shows_ordered_variant_price(): void
    {
        [$customer, $business, $product, $order, $conversation] = $this->makeVariantOrderScenario();

        $conversation->messages()->create([
            'sender_id' => $customer->id,
            'product_id' => $product->id,
            'order_id' => $order->id,
            'body' => 'Halo, menanyakan pesanan varian Dark.',
        ]);

        $this->actingAs($customer)
            ->get(route('chat.show', $conversation))
            ->assertOk()
            ->assertSee('Rp 70.000')
            ->assertSee('Dark')
            ->assertSee('Rp 85.000')
            ->assertDontSee('Rp 60.000');

        // UMKM melihat harga yang sama.
        $this->actingAs($business->user)
            ->get(route('chat.show', $conversation))
            ->assertOk()
            ->assertSee('Rp 70.000')
            ->assertDontSee('Rp 60.000');
    }

    public function test_chat_context_product_card_shows_ordered_variant_price(): void
    {
        [$customer, , $product, $order, $conversation] = $this->makeVariantOrderScenario();

        $this->actingAs($customer)
            ->get(route('chat.show', [$conversation, 'product_id' => $product->id, 'order_id' => $order->id]))
            ->assertOk()
            ->assertSee('Rp 70.000')
            ->assertDontSee('Rp 60.000');
    }

    public function test_chat_product_card_without_order_keeps_catalog_price(): void
    {
        [$customer, , $product, , $conversation] = $this->makeVariantOrderScenario();

        $conversation->messages()->create([
            'sender_id' => $customer->id,
            'product_id' => $product->id,
            'body' => 'Halo, apakah produk ini tersedia?',
        ]);

        $this->actingAs($customer)
            ->get(route('chat.show', $conversation))
            ->assertOk()
            ->assertSee('Rp 60.000');
    }

    // ------------------------------------------------------------------
    // Bug 6 — keterangan simulasi pada definisi pendapatan
    // ------------------------------------------------------------------

    public function test_revenue_definition_mentions_simulation_exclusion_on_umkm_pages(): void
    {
        $business = BusinessProfile::factory()->create();

        $this->actingAs($business->user)
            ->get(route('umkm.finance.index'))
            ->assertOk()
            ->assertSee('pembayaran simulasi tidak masuk pendapatan nyata');

        $this->actingAs($business->user)
            ->get(route('umkm.dashboard'))
            ->assertOk()
            ->assertSee('pembayaran simulasi tidak masuk pendapatan nyata');

        $this->actingAs($business->user)
            ->get(route('umkm.transactions.index'))
            ->assertOk()
            ->assertSee('pembayaran simulasi tidak masuk pendapatan nyata');
    }

    public function test_revenue_definition_mentions_simulation_exclusion_on_pdfs(): void
    {
        $business = BusinessProfile::factory()->create();

        $financeHtml = view('pdf.umkm-finance', [
            'business' => $business,
            'type' => '',
            'summary' => ['revenue' => 0, 'other_income' => 0, 'expense' => 0, 'profit' => 0],
            'transactions' => collect(),
        ])->render();
        $this->assertStringContainsString('pembayaran simulasi tidak masuk pendapatan nyata', $financeHtml);

        $transactionsHtml = view('pdf.umkm-transactions', [
            'business' => $business,
            'from' => null,
            'to' => null,
            'status' => null,
            'summary' => ['count' => 0, 'gross' => 0, 'net' => 0, 'paid' => 0],
            'orders' => collect(),
        ])->render();
        $this->assertStringContainsString('pembayaran simulasi tidak masuk pendapatan nyata', $transactionsHtml);
    }
}
