<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderDispute;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * FR-38 kelompok (a): 0b rute sengketa pesanan. Test 0a unggah bukti
 * transfer ditulis ulang untuk FR-39: unggah bukti dihapus, pesanan lama
 * yang belum lunas dibayar via simulasi gateway.
 */
class Fr38DisputeUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * Pesanan 2 UMKM yang sudah dibayar & selesai (transfer manual).
     *
     * @return array{order: Order, partA: OrderBusiness, partB: OrderBusiness, businessA: BusinessProfile, businessB: BusinessProfile, customer: User}
     */
    private function makePaidTwoBusinessOrder(): array
    {
        $customer = User::factory()->create();
        $businessA = BusinessProfile::factory()->create(['name' => 'Toko Sengketa A']);
        $businessB = BusinessProfile::factory()->create(['name' => 'Toko Sengketa B']);
        $productA = Product::factory()->create(['business_id' => $businessA->id, 'price' => 50000, 'stock' => 5]);
        $productB = Product::factory()->create(['business_id' => $businessB->id, 'price' => 30000, 'stock' => 5]);

        $order = Order::create([
            'user_id' => $customer->id,
            'code' => 'RNY-FR38-0B',
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_COMPLETED,
            'payment_method' => 'transfer',
            'payment_status' => 'paid',
            'delivery_method' => 'pickup',
            'total' => 80000,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'business_id' => $businessA->id,
            'product_id' => $productA->id,
            'name' => $productA->name,
            'quantity' => 1,
            'price' => 50000,
            'subtotal' => 50000,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'business_id' => $businessB->id,
            'product_id' => $productB->id,
            'name' => $productB->name,
            'quantity' => 1,
            'price' => 30000,
            'subtotal' => 30000,
        ]);

        $partA = OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $businessA->id,
            'status' => Order::STATUS_COMPLETED,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
            'shipping_fee' => 0,
        ]);
        $partB = OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $businessB->id,
            'status' => Order::STATUS_COMPLETED,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
            'shipping_fee' => 0,
        ]);

        return [
            'order' => $order,
            'partA' => $partA,
            'partB' => $partB,
            'businessA' => $businessA,
            'businessB' => $businessB,
            'customer' => $customer,
        ];
    }

    /** Segmen HTML daftar pesanan pada halaman index admin untuk filter refund tertentu. */
    private function adminOrdersListSegment(User $admin, string $refundFilter): string
    {
        $html = $this->actingAs($admin)
            ->get(route('admin.orders.index', ['refund' => $refundFilter]))
            ->assertOk()
            ->getContent();

        $start = strpos($html, '<div id="admin-orders-list">');
        $this->assertNotFalse($start, 'Segmen daftar pesanan admin tidak ditemukan.');

        return substr($html, $start);
    }

    public function test_0b_order_complaint_via_report_form_enters_dispute_flow_and_refunds_only_that_part(): void
    {
        ['order' => $order, 'partA' => $partA, 'partB' => $partB, 'businessA' => $businessA, 'businessB' => $businessB, 'customer' => $customer]
            = $this->makePaidTwoBusinessOrder();
        $admin = User::factory()->admin()->create();

        // Pembeli memakai form "Laporkan masalah" pada bagian pesanan (jalur UAT 19 Des).
        $this->actingAs($customer)
            ->post(route('reports.store'), [
                'business_id' => $businessA->id,
                'order_id' => $order->id,
                'reason' => Report::REASON_NOT_AS_DESCRIBED,
                'description' => 'Barang yang diterima tidak sesuai dengan pesanan saya.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        // Masuk alur OrderDispute, BUKAN menu Laporan.
        $this->assertDatabaseCount('reports', 0);
        $dispute = OrderDispute::query()->firstOrFail();
        $this->assertSame($partA->id, $dispute->order_business_id);
        $this->assertSame(OrderDispute::STATUS_OPEN, $dispute->status);
        $this->assertSame('tidak_sesuai', $dispute->reason);
        $this->assertEquals(50000.0, (float) $dispute->refund_amount);

        // Tampil di /admin/sengketa dan statusnya terlihat di detail pesanan admin.
        $this->actingAs($admin)
            ->get(route('admin.disputes.index'))
            ->assertOk()
            ->assertSee($order->code)
            ->assertSee('Setujui Refund');
        $this->actingAs($admin)
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Sengketa &amp; refund bagian ini', false)
            ->assertSee('Produk tidak sesuai pesanan');

        // UMKM pemilik bagian melihat panel komplain; UMKM lain tidak.
        $this->actingAs($businessA->user)
            ->get(route('umkm.orders.show', $order))
            ->assertOk()
            ->assertSee('Komplain customer')
            ->assertSee('Produk tidak sesuai pesanan');
        $this->actingAs($businessB->user)
            ->get(route('umkm.orders.show', $order))
            ->assertOk()
            ->assertDontSee('Barang yang diterima tidak sesuai dengan pesanan saya.');

        // Admin menyetujui refund → hanya bagian A berutang refund.
        $this->actingAs($admin)
            ->patch(route('admin.disputes.refund', $dispute), [
                'admin_note' => 'Bukti cukup, refund disetujui.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $partA->refresh();
        $partB->refresh();
        $order->refresh();
        $this->assertSame(OrderDispute::STATUS_RESOLVED_REFUND, $dispute->fresh()->status);
        $this->assertEquals(50000.0, (float) $partA->refund_due);
        $this->assertSame(Order::REFUND_PENDING, $partA->refund_status);
        $this->assertEquals(0.0, (float) $partB->refund_due);
        $this->assertSame(Order::STATUS_COMPLETED, $partB->status);
        $this->assertSame(Order::REFUND_PENDING, $order->refund_status);

        // Pesanan masuk filter admin "Perlu Refund", belum "Refund Selesai".
        // (Assertion dibatasi segmen daftar pesanan — kode pesanan juga muncul
        // di notifikasi layout admin.)
        $this->assertStringContainsString($order->code, $this->adminOrdersListSegment($admin, 'pending'));
        $this->assertStringNotContainsString($order->code, $this->adminOrdersListSegment($admin, 'refunded'));

        // Panel UMKM menampilkan nominal kewajiban + aksi tandai selesai.
        $this->actingAs($businessA->user)
            ->get(route('umkm.orders.show', $order))
            ->assertOk()
            ->assertSee('Kewajiban Pengembalian Dana Bagian Anda')
            ->assertSee('Tandai Refund Bagian Ini Selesai')
            ->assertSee('Tandai Barang Retur Diterima');

        // UMKM menandai refund selesai → refund_due bagian A 0, bagian B tak berubah.
        $this->actingAs($businessA->user)
            ->patch(route('umkm.orders.refunded', $order), [
                'refund_reference' => 'TRX-FR38-001',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $partA->refresh();
        $partB->refresh();
        $order->refresh();
        $this->assertEquals(0.0, (float) $partA->refund_due);
        $this->assertEquals(50000.0, (float) $partA->refunded_amount);
        $this->assertSame(Order::REFUND_REFUNDED, $partA->refund_status);
        $this->assertEquals(0.0, (float) $partB->refund_due);
        $this->assertEquals(0.0, (float) $partB->refunded_amount);
        $this->assertSame(Order::STATUS_COMPLETED, $partB->status);
        $this->assertSame(Order::REFUND_REFUNDED, $order->refund_status);
        $this->assertEquals(0.0, (float) $order->refund_due);

        // Pesanan keluar dari "Perlu Refund", masuk "Refund Selesai".
        $this->assertStringNotContainsString($order->code, $this->adminOrdersListSegment($admin, 'pending'));
        $this->assertStringContainsString($order->code, $this->adminOrdersListSegment($admin, 'refunded'));
    }

    public function test_0b_non_dispute_report_stays_in_laporan(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();

        // Laporan toko tanpa pesanan tetap laporan umum.
        $this->actingAs($customer)
            ->post(route('reports.store'), [
                'business_id' => $business->id,
                'reason' => Report::REASON_FRAUD,
                'description' => 'Toko ini mencurigakan dan meminta transfer di luar platform.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseCount('reports', 1);
        $this->assertDatabaseCount('order_disputes', 0);
    }

    public function test_0b_admin_can_reject_dispute_without_creating_refund(): void
    {
        ['order' => $order, 'partB' => $partB, 'customer' => $customer] = $this->makePaidTwoBusinessOrder();
        $admin = User::factory()->admin()->create();

        $this->actingAs($customer)
            ->post(route('orders.disputes.store', [$order, $partB]), [
                'reason' => 'kurang_jumlah',
                'description' => 'Jumlah barang yang diterima kurang satu dari pesanan.',
                'resolution_type' => 'refund',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $dispute = OrderDispute::query()->firstOrFail();

        $this->actingAs($admin)
            ->patch(route('admin.disputes.reject', $dispute), [
                'admin_note' => 'Bukti pengiriman menunjukkan jumlah lengkap.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(OrderDispute::STATUS_RESOLVED_REJECTED, $dispute->fresh()->status);
        $this->assertEquals(0.0, (float) $partB->fresh()->refund_due);
        $this->assertSame(Order::STATUS_COMPLETED, $partB->fresh()->status);
    }

    public function test_0a_proof_upload_endpoint_is_gone_and_simulation_pays_the_part(): void
    {
        Storage::fake('local');

        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id, 'price' => 75000, 'stock' => 3]);

        $order = Order::create([
            'user_id' => $customer->id,
            'code' => 'RNY-FR38-0A',
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'transfer',
            'is_sandbox' => false,
            'payment_status' => 'unpaid',
            'delivery_method' => 'pickup',
            'total' => 75000,
            'payment_deadline_at' => now()->addHours(20),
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
        $part = OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'status' => Order::STATUS_PENDING,
            'payment_status' => OrderBusiness::PAYMENT_UNPAID,
            'shipping_fee' => 0,
        ]);

        // FR-39: endpoint unggah bukti lama tidak tersedia lagi.
        $this->actingAs($customer)
            ->post("/pesanan/{$order->id}/bagian/{$part->id}/bukti-transfer", [
                'payment_proof' => UploadedFile::fake()->create('bukti-transfer.pdf', 120, 'application/pdf'),
            ])
            ->assertStatus(405);

        $part->refresh();
        $this->assertSame(OrderBusiness::PAYMENT_UNPAID, $part->payment_status);
        $this->assertNull($part->payment_proof);

        // Jalur pembayaran penggantinya: simulasi gateway melunasi bagian.
        $this->actingAs($customer)
            ->post(route('orders.gateway-simulation.pay', $order), [
                'channel' => 'qris',
                'outcome' => 'success',
            ])
            ->assertRedirect(route('orders.show', $order))
            ->assertSessionHas('success');

        $part->refresh();
        $this->assertSame(OrderBusiness::PAYMENT_PAID, $part->payment_status);
        $this->assertTrue((bool) $part->paid_via_simulation);
        $this->assertNull($part->payment_proof);
    }

    public function test_0a_order_page_has_no_proof_input_and_countdown_is_text_only(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id, 'price' => 75000, 'stock' => 3]);

        $order = Order::create([
            'user_id' => $customer->id,
            'code' => 'RNY-FR38-0A-VIEW',
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'transfer',
            'is_sandbox' => false,
            'payment_status' => 'unpaid',
            'delivery_method' => 'pickup',
            'total' => 75000,
            'payment_deadline_at' => now()->addHours(20),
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
        OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'status' => Order::STATUS_PENDING,
            'payment_status' => OrderBusiness::PAYMENT_UNPAID,
            'shipping_fee' => 0,
        ]);

        $html = $this->actingAs($customer)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->getContent();

        // FR-39: halaman pesanan tidak lagi punya input file bukti di mana
        // pun; bagian pembayaran menawarkan simulasi gateway.
        $this->assertStringNotContainsString('name="payment_proof"', $html);
        $this->assertStringNotContainsString('Unggah bukti', $html);
        $paymentSectionPos = strpos($html, 'id="pembayaran"');
        $this->assertNotFalse($paymentSectionPos);
        $paymentSection = substr($html, $paymentSectionPos);
        $this->assertStringContainsString('Bayar via Simulasi Gateway', $paymentSection);
        $this->assertStringContainsString(route('orders.gateway-simulation', $order), $paymentSection);

        // Region realtime tetap ada dan tidak memuat input pembayaran.
        $panelPos = strpos($html, 'id="live-tracking-panel"');
        $this->assertNotFalse($panelPos);
        $panelSegment = substr($html, $panelPos, $paymentSectionPos - $panelPos);
        $this->assertStringNotContainsString('payment_proof', $panelSegment);

        // Elemen hitung mundur hanya berisi teks — tidak membungkus input
        // apa pun, sehingga update per detik (textContent) aman.
        $this->assertMatchesRegularExpression('/<span data-countdown="[^"]*"[^>]*>[^<]*<\/span>/', $html);

        // Penjaga polling FR-38 tetap ada: snapshot dinormalisasi
        // ('1'/'0' vs 'true'/'false') dan reload dijaga saat form aktif.
        $js = file_get_contents(resource_path('js/app.js'));
        $this->assertStringContainsString('normalizeFlag', $js);
        $this->assertStringContainsString('hasSelectedFile', $js);
    }
}
