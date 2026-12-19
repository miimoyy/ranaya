<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderDispute;
use App\Models\Product;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * FR-39 bagian C: refund/sengketa pesanan simulasi gateway.
 *
 * Pesanan yang dibayar via simulasi gateway (is_sandbox / payment_method
 * 'sandbox') diselesaikan sebagai refund simulasi — status selesai tanpa
 * refund_due uang nyata dan tanpa kewajiban transfer. COD yang belum
 * dibayar tetap batal biasa; COD yang sudah lunas tunai tetap memakai
 * jalur pengembalian dana nyata seperti sebelumnya.
 */
class Fr39SimulationRefundTest extends TestCase
{
    use RefreshDatabase;

    private function makeSimulationPaidOrder(User $customer, BusinessProfile $business, Product $product): Order
    {
        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 1]);
        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'sandbox',
            'delivery_method' => 'pickup',
        ])->assertRedirect();

        $order = Order::query()->latest('id')->firstOrFail();
        $this->assertTrue($order->isSandbox());

        $this->actingAs($customer)->post(route('orders.sandbox.simulate', $order), [
            'channel' => 'qris',
            'outcome' => 'success',
        ])->assertRedirect();

        $this->actingAs($business->user)->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_PROCESSING]);
        $this->actingAs($business->user)->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_SHIPPED]);

        return $order->fresh();
    }

    public function test_simulation_refund_request_needs_no_bank_destination_and_resolves_without_real_money(): void
    {
        Notification::fake();

        $customer = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id, 'price' => 50000, 'stock' => 5]);

        $order = $this->makeSimulationPaidOrder($customer, $business, $product);
        $part = $order->orderBusinesses()->firstOrFail();
        $this->assertSame(OrderBusiness::PAYMENT_PAID, $part->payment_status);
        $this->assertSame(4, $product->fresh()->stock);

        // Bagian simulasi lunas tampil sebagai layak diajukan refund simulasi.
        $this->actingAs($customer)
            ->get(route('refunds.index'))
            ->assertOk()
            ->assertSee($order->code)
            ->assertSee('Simulasi Gateway')
            ->assertSee('RANAYA Pay (Simulasi Gateway — Demo)');

        // Pengajuan refund simulasi tanpa rekening/e-wallet tujuan.
        $this->actingAs($customer)
            ->post(route('refunds.store'), [
                'order_business_id' => $part->id,
                'reason' => 'tidak_sesuai',
                'description' => 'Barang yang diterima tidak sesuai dengan pesanan saya.',
            ])
            ->assertRedirect(route('refunds.index'))
            ->assertSessionHasNoErrors();

        $dispute = OrderDispute::query()->latest('id')->firstOrFail();
        $this->assertNull($dispute->refund_method);
        $this->assertNull($dispute->refund_provider);
        $this->assertNull($dispute->refund_account_number);
        $this->assertEquals(50000.0, (float) $dispute->refund_amount);

        // Admin melihat penyelesaian refund simulasi, bukan tujuan transfer.
        $this->actingAs($admin)
            ->get(route('admin.disputes.index'))
            ->assertOk()
            ->assertSee('Setujui Refund Simulasi')
            ->assertSee('Refund simulasi — tidak ada dana yang ditransfer');

        $this->actingAs($admin)
            ->patch(route('admin.disputes.refund', $dispute), [
                'admin_note' => 'Bukti customer valid, refund simulasi disetujui.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Sengketa diselesaikan dengan refund simulasi — tidak ada dana yang ditransfer.');

        $dispute->refresh();
        $part->refresh();
        $order->refresh();

        $this->assertSame(OrderDispute::STATUS_RESOLVED_REFUND, $dispute->status);
        $this->assertSame(Order::STATUS_CANCELLED, $part->status);
        $this->assertSame(OrderBusiness::ESCROW_REFUNDED, $part->escrow_status);
        // Tidak ada kewajiban uang nyata.
        $this->assertEquals(0.0, (float) $part->refund_due);
        $this->assertEquals(0.0, (float) $order->refund_due);
        $this->assertSame(Order::REFUND_NONE, $order->refund_status);
        // Restock belum terjadi: barang belum ditandai kembali (aturan FR-37/38).
        $this->assertSame(4, $product->fresh()->stock);

        // Notifikasi ke customer & UMKM memakai bahasa refund simulasi.
        Notification::assertSentTo($customer, SystemNotification::class, fn (SystemNotification $n): bool => str_contains($n->message, 'Refund simulasi — tidak ada dana yang ditransfer'));
        Notification::assertSentTo($business->user, SystemNotification::class, fn (SystemNotification $n): bool => str_contains($n->message, 'tidak perlu mentransfer apa pun'));

        // UMKM menandai barang kembali -> stok dikembalikan.
        $this->actingAs($business->user)
            ->post(route('umkm.orders.disputes.return-received', [$order, $dispute]))
            ->assertRedirect();
        $this->assertSame(5, $product->fresh()->stock);

        // Halaman refund pembeli: selesai-simulasi, tanpa instruksi transfer.
        $this->actingAs($customer)
            ->get(route('refunds.index'))
            ->assertOk()
            ->assertSee('Refund Simulasi Selesai')
            ->assertSee('tidak ada dana yang ditransfer')
            ->assertDontSee('Menunggu Transfer');

        $this->actingAs($customer)
            ->get(route('refunds.index', ['status' => 'refunded']))
            ->assertOk()
            ->assertSee($order->code);

        $this->actingAs($customer)
            ->get(route('refunds.index', ['status' => 'pending_payout']))
            ->assertOk()
            ->assertDontSee($order->code);
    }

    public function test_dispute_form_discards_bank_destination_for_simulation_orders(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id, 'price' => 40000, 'stock' => 3]);

        $order = $this->makeSimulationPaidOrder($customer, $business, $product);
        $part = $order->orderBusinesses()->firstOrFail();

        $this->actingAs($customer)->post(route('orders.disputes.store', [$order, $part]), [
            'reason' => 'barang_rusak',
            'resolution_type' => 'refund',
            'description' => 'Barang tiba dalam keadaan rusak parah.',
            'refund_method' => 'bank_transfer',
            'refund_provider' => 'BCA',
            'refund_account_number' => '8810123456',
            'refund_account_holder' => $customer->name,
        ])->assertRedirect();

        $dispute = OrderDispute::query()->latest('id')->firstOrFail();
        $this->assertNull($dispute->refund_method);
        $this->assertNull($dispute->refund_provider);
        $this->assertNull($dispute->refund_account_number);
        $this->assertNull($dispute->refund_account_holder);
        $this->assertEquals(40000.0, (float) $dispute->refund_amount);
    }

    public function test_unpaid_simulation_dispute_is_plain_cancellation_with_restock(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id, 'price' => 30000, 'stock' => 5]);

        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 1]);
        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'sandbox',
            'delivery_method' => 'pickup',
        ])->assertRedirect();

        $order = Order::query()->latest('id')->firstOrFail();
        $part = $order->orderBusinesses()->firstOrFail();
        // Bagian belum dibayar tetapi sudah terlanjur dikirim (jalur sengketa).
        $part->update(['status' => Order::STATUS_SHIPPED]);
        $this->assertSame(4, $product->fresh()->stock);

        $this->actingAs($customer)->post(route('orders.disputes.store', [$order, $part]), [
            'reason' => 'belum_diterima',
            'resolution_type' => 'refund',
            'description' => 'Paket tidak kunjung sampai ke alamat saya.',
        ])->assertRedirect();

        $dispute = OrderDispute::query()->latest('id')->firstOrFail();
        $this->assertNull($dispute->refund_amount);

        $this->actingAs($admin)
            ->patch(route('admin.disputes.refund', $dispute), [
                'admin_note' => 'Pembayaran simulasi belum diterima, bagian dibatalkan.',
            ])
            ->assertRedirect();

        $this->assertSame(OrderDispute::STATUS_CLOSED, $dispute->fresh()->status);
        $this->assertSame(Order::STATUS_CANCELLED, $part->fresh()->status);
        $this->assertEquals(0.0, (float) $part->fresh()->refund_due);
        // Belum dibayar -> batal biasa dengan restock langsung.
        $this->assertSame(5, $product->fresh()->stock);
    }

    public function test_simulation_cancellation_shows_as_completed_simulation_refund(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id, 'price' => 60000, 'stock' => 5]);

        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 1]);
        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'sandbox',
            'delivery_method' => 'pickup',
        ])->assertRedirect();

        $order = Order::query()->latest('id')->firstOrFail();
        $this->actingAs($customer)->post(route('orders.sandbox.simulate', $order), [
            'channel' => 'qris',
            'outcome' => 'success',
        ])->assertRedirect();
        $this->actingAs($business->user)->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_PROCESSING]);

        // UMKM membatalkan bagian yang sudah dibayar via simulasi.
        $this->actingAs($business->user)->patch(route('umkm.orders.status', $order), [
            'status' => Order::STATUS_CANCELLED,
        ])->assertRedirect();

        $part = $order->orderBusinesses()->firstOrFail();
        $this->assertSame(OrderBusiness::ESCROW_REFUNDED, $part->fresh()->escrow_status);
        $this->assertEquals(0.0, (float) $part->fresh()->refund_due);

        $this->actingAs($customer)
            ->get(route('refunds.index'))
            ->assertOk()
            ->assertSee($order->code)
            ->assertSee('Refund Simulasi Selesai')
            ->assertSee('tidak ada dana yang ditransfer')
            ->assertViewHas('stats', fn (array $stats): bool => $stats['simulation_refunded_count'] === 1
                && (float) $stats['pending_payout_rp'] === 0.0);
    }

    public function test_unpaid_cod_dispute_is_plain_cancellation_without_refund_due(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id, 'price' => 35000, 'stock' => 5]);

        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 1]);
        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'cod',
            'delivery_method' => 'pickup',
        ])->assertRedirect();

        $order = Order::query()->latest('id')->firstOrFail();
        $this->actingAs($business->user)->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_PROCESSING]);
        $this->actingAs($business->user)->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_SHIPPED]);
        $this->assertSame(4, $product->fresh()->stock);

        $part = $order->orderBusinesses()->firstOrFail();
        $this->actingAs($customer)->post(route('orders.disputes.store', [$order, $part]), [
            'reason' => 'tidak_sesuai',
            'resolution_type' => 'refund',
            'description' => 'Barang COD yang dikirim tidak sesuai pesanan.',
        ])->assertRedirect();

        $dispute = OrderDispute::query()->latest('id')->firstOrFail();

        $this->actingAs($admin)
            ->patch(route('admin.disputes.refund', $dispute), [
                'admin_note' => 'COD belum dibayar, bagian pesanan dibatalkan.',
            ])
            ->assertRedirect();

        $this->assertSame(OrderDispute::STATUS_CLOSED, $dispute->fresh()->status);
        $this->assertSame(Order::STATUS_CANCELLED, $part->fresh()->status);
        $this->assertEquals(0.0, (float) $part->fresh()->refund_due);
        $this->assertEquals(0.0, (float) $order->fresh()->refund_due);
        $this->assertSame(5, $product->fresh()->stock);
    }

    public function test_paid_cod_refund_still_requires_destination_and_creates_real_refund_due(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id, 'price' => 45000, 'stock' => 5]);

        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 1]);
        $this->actingAs($customer)->post(route('checkout.store'), [
            'payment_method' => 'cod',
            'delivery_method' => 'pickup',
        ])->assertRedirect();

        $order = Order::query()->latest('id')->firstOrFail();
        $part = $order->orderBusinesses()->firstOrFail();
        // COD selesai dan tunai sudah diterima UMKM.
        $part->update(['payment_status' => OrderBusiness::PAYMENT_PAID, 'status' => Order::STATUS_COMPLETED]);
        $order->update(['payment_status' => Order::PAYMENT_PAID, 'status' => Order::STATUS_COMPLETED]);

        // Dana nyata: tujuan pengembalian tetap wajib.
        $this->actingAs($customer)
            ->post(route('refunds.store'), [
                'order_business_id' => $part->id,
                'reason' => 'barang_rusak',
                'description' => 'Barang COD rusak saat diterima di rumah.',
            ])
            ->assertSessionHasErrors(['refund_method', 'refund_provider', 'refund_account_number', 'refund_account_holder']);

        $this->actingAs($customer)
            ->post(route('refunds.store'), [
                'order_business_id' => $part->id,
                'reason' => 'barang_rusak',
                'description' => 'Barang COD rusak saat diterima di rumah.',
                'refund_method' => 'ewallet',
                'refund_provider' => 'DANA',
                'refund_account_number' => '081234567890',
                'refund_account_holder' => $customer->name,
            ])
            ->assertRedirect(route('refunds.index'))
            ->assertSessionHasNoErrors();

        $dispute = OrderDispute::query()->latest('id')->firstOrFail();
        $this->assertSame('DANA', $dispute->refund_provider);

        $this->actingAs($admin)
            ->patch(route('admin.disputes.refund', $dispute), [
                'admin_note' => 'Refund tunai COD disetujui.',
            ])
            ->assertRedirect();

        $this->assertSame(OrderDispute::STATUS_RESOLVED_REFUND, $dispute->fresh()->status);
        $this->assertEquals(45000.0, (float) $part->fresh()->refund_due);
        $this->assertSame(Order::REFUND_PENDING, $part->fresh()->refund_status);

        $this->actingAs($customer)
            ->get(route('refunds.index'))
            ->assertOk()
            ->assertSee('Disetujui — Menunggu Pencairan');
    }
}
