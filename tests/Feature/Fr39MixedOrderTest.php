<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderDispute;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * FR-39 bagian D: pesanan transfer lama campuran (mixed order).
 *
 * Satu pesanan lama berisi dua bagian UMKM: bagian A sudah lunas nyata
 * di era transfer manual (bukti terisi, paid_via_simulation=false) dan
 * bagian B belum lunas. Pembayaran simulasi gateway hanya melunasi
 * bagian B dan menandainya paid_via_simulation=true; bagian A tidak
 * berubah. Sengketa bagian A menghasilkan refund_due uang nyata,
 * sedangkan sengketa bagian B selesai sebagai refund simulasi tanpa
 * refund_due.
 */
class Fr39MixedOrderTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{customer: User, order: Order, partA: OrderBusiness, partB: OrderBusiness, businessA: BusinessProfile, businessB: BusinessProfile, productA: Product, productB: Product}
     */
    private function makeMixedOrder(): array
    {
        $customer = User::factory()->create();
        $businessA = BusinessProfile::factory()->create(['name' => 'Toko Campuran A']);
        $businessB = BusinessProfile::factory()->create(['name' => 'Toko Campuran B']);
        $productA = Product::factory()->create(['business_id' => $businessA->id, 'price' => 50000, 'stock' => 5]);
        $productB = Product::factory()->create(['business_id' => $businessB->id, 'price' => 30000, 'stock' => 5]);

        $order = Order::create([
            'user_id' => $customer->id,
            'code' => 'RNY-FR39-MIXED',
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'transfer',
            'is_sandbox' => false,
            'payment_status' => Order::PAYMENT_PARTIAL,
            'payment_deadline_at' => now()->addHours(24),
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
            $product->decrement('stock'); // stok berkurang seperti saat checkout
        }

        // Bagian A: lunas nyata via transfer manual (bukti terisi).
        $partA = OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $businessA->id,
            'status' => Order::STATUS_PENDING,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
            'payment_proof' => 'payment-proofs/bukti-a.jpg',
            'paid_via_simulation' => false,
        ]);

        // Bagian B: belum lunas.
        $partB = OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $businessB->id,
            'status' => Order::STATUS_PENDING,
            'payment_status' => OrderBusiness::PAYMENT_UNPAID,
            'paid_via_simulation' => false,
        ]);

        return [
            'customer' => $customer,
            'order' => $order,
            'partA' => $partA,
            'partB' => $partB,
            'businessA' => $businessA,
            'businessB' => $businessB,
            'productA' => $productA,
            'productB' => $productB,
        ];
    }

    private function payUnpaidPartViaSimulation(User $customer, Order $order): void
    {
        $this->actingAs($customer)
            ->post(route('orders.gateway-simulation.pay', $order), [
                'channel' => 'qris',
                'outcome' => 'success',
            ])
            ->assertRedirect(route('orders.show', $order));
    }

    private function shipBothParts(Order $order, BusinessProfile $businessA, BusinessProfile $businessB): void
    {
        foreach ([$businessA, $businessB] as $business) {
            $this->actingAs($business->user)
                ->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_PROCESSING])
                ->assertRedirect();
            $this->actingAs($business->user)
                ->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_SHIPPED])
                ->assertRedirect();
        }
    }

    public function test_simulation_pays_only_the_unpaid_part_and_keeps_the_real_paid_part_untouched(): void
    {
        ['customer' => $customer, 'order' => $order, 'partA' => $partA, 'partB' => $partB,
            'businessA' => $businessA, 'businessB' => $businessB] = $this->makeMixedOrder();

        $this->assertFalse($partA->isSimulationPaid());
        $this->assertFalse($partB->isSimulationPaid());

        // Halaman simulasi: rincian per UMKM, A sudah dibayar, B belum;
        // total yang ditagih hanya bagian B.
        $this->actingAs($customer)
            ->get(route('orders.gateway-simulation', $order))
            ->assertOk()
            ->assertSee('Pesanan lama ini dibuat dengan transfer manual')
            ->assertSee('Toko Campuran A')
            ->assertSee('Toko Campuran B')
            ->assertSee('Sudah dibayar')
            ->assertSee('Belum dibayar')
            ->assertSee('Total seluruh bagian Rp 80.000')
            ->assertViewHas('totalDue', 30000.0)
            ->assertViewHas('totalPayable', 80000.0);

        $this->payUnpaidPartViaSimulation($customer, $order);

        $order->refresh();
        $partA->refresh();
        $partB->refresh();

        // Bagian B lunas via simulasi dan ditandai per bagian.
        $this->assertSame(OrderBusiness::PAYMENT_PAID, $partB->payment_status);
        $this->assertTrue((bool) $partB->paid_via_simulation);
        $this->assertTrue($partB->isSimulationPaid());

        // Bagian A tidak berubah: tetap lunas nyata dengan bukti lamanya,
        // meskipun metode pesanan kini tercatat simulasi gateway.
        $this->assertSame(OrderBusiness::PAYMENT_PAID, $partA->payment_status);
        $this->assertFalse((bool) $partA->paid_via_simulation);
        $this->assertSame('payment-proofs/bukti-a.jpg', $partA->payment_proof);
        $this->assertFalse($partA->isSimulationPaid());

        $this->assertSame('sandbox', $order->payment_method);
        $this->assertTrue((bool) $order->is_sandbox);
        $this->assertSame(Order::PAYMENT_PAID, $order->payment_status);

        // Hanya UMKM B yang dinotifikasi pembayaran simulasi.
        $notificationB = $businessB->user->notifications()->first();
        $this->assertNotNull($notificationB);
        $this->assertStringContainsString('simulasi gateway', $notificationB->data['title']);

        $simulationNotificationsA = $businessA->user->notifications()
            ->get()
            ->filter(fn ($n): bool => str_contains((string) ($n->data['title'] ?? ''), 'simulasi gateway'));
        $this->assertCount(0, $simulationNotificationsA);
    }

    public function test_mixed_order_disputes_split_real_refund_due_and_simulation_refund_per_part(): void
    {
        ['customer' => $customer, 'order' => $order, 'partA' => $partA, 'partB' => $partB,
            'businessA' => $businessA, 'businessB' => $businessB] = $this->makeMixedOrder();
        $admin = User::factory()->admin()->create();

        $this->payUnpaidPartViaSimulation($customer, $order);
        $this->shipBothParts($order, $businessA, $businessB);

        // --- Sengketa bagian A (lunas nyata): tujuan refund wajib diisi,
        // persetujuan admin melahirkan refund_due uang nyata.
        $this->actingAs($customer)
            ->post(route('refunds.store'), [
                'order_business_id' => $partA->id,
                'reason' => 'tidak_sesuai',
                'description' => 'Barang dari toko A tidak sesuai dengan pesanan.',
            ])
            ->assertSessionHasErrors(['refund_method', 'refund_provider', 'refund_account_number', 'refund_account_holder']);

        $this->actingAs($customer)
            ->post(route('refunds.store'), [
                'order_business_id' => $partA->id,
                'reason' => 'tidak_sesuai',
                'description' => 'Barang dari toko A tidak sesuai dengan pesanan.',
                'refund_method' => 'bank_transfer',
                'refund_provider' => 'BCA',
                'refund_account_number' => '8810998877',
                'refund_account_holder' => $customer->name,
            ])
            ->assertRedirect(route('refunds.index'))
            ->assertSessionHasNoErrors();

        $disputeA = OrderDispute::query()->where('order_business_id', $partA->id)->firstOrFail();
        $this->assertSame('BCA', $disputeA->refund_provider);
        $this->assertEquals(50000.0, (float) $disputeA->refund_amount);

        $this->actingAs($admin)
            ->patch(route('admin.disputes.refund', $disputeA), [
                'admin_note' => 'Refund nyata bagian A disetujui.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Sengketa diselesaikan dengan pengembalian dana (refund).');

        $partA->refresh();
        $this->assertSame(OrderDispute::STATUS_RESOLVED_REFUND, $disputeA->fresh()->status);
        $this->assertSame(Order::STATUS_CANCELLED, $partA->status);
        $this->assertEquals(50000.0, (float) $partA->refund_due);
        $this->assertSame(Order::REFUND_PENDING, $partA->refund_status);
        $this->assertEquals(50000.0, (float) $order->fresh()->refund_due);
        $this->assertSame(Order::REFUND_PENDING, $order->fresh()->refund_status);

        // --- Sengketa bagian B (simulasi): tanpa tujuan refund, selesai
        // sebagai refund simulasi tanpa refund_due.
        $this->actingAs($customer)
            ->post(route('refunds.store'), [
                'order_business_id' => $partB->id,
                'reason' => 'barang_rusak',
                'description' => 'Barang dari toko B tiba dalam keadaan rusak.',
            ])
            ->assertRedirect(route('refunds.index'))
            ->assertSessionHasNoErrors();

        $disputeB = OrderDispute::query()->where('order_business_id', $partB->id)->firstOrFail();
        $this->assertNull($disputeB->refund_method);
        $this->assertNull($disputeB->refund_provider);
        $this->assertNull($disputeB->refund_account_number);
        $this->assertEquals(30000.0, (float) $disputeB->refund_amount);

        $this->actingAs($admin)
            ->patch(route('admin.disputes.refund', $disputeB), [
                'admin_note' => 'Refund simulasi bagian B disetujui.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Sengketa diselesaikan dengan refund simulasi — tidak ada dana yang ditransfer.');

        $partB->refresh();
        $this->assertSame(OrderDispute::STATUS_RESOLVED_REFUND, $disputeB->fresh()->status);
        $this->assertSame(Order::STATUS_CANCELLED, $partB->status);
        $this->assertSame(OrderBusiness::ESCROW_REFUNDED, $partB->escrow_status);
        $this->assertEquals(0.0, (float) $partB->refund_due);

        // Kewajiban uang nyata pesanan hanya berasal dari bagian A.
        $this->assertEquals(50000.0, (float) $order->fresh()->refund_due);
        $this->assertSame(Order::REFUND_PENDING, $order->fresh()->refund_status);

        // UMKM B tidak punya kewajiban transfer apa pun; UMKM A yang
        // menyelesaikan refund nyatanya.
        $this->actingAs($businessB->user)
            ->patch(route('umkm.orders.refunded', $order), ['refund_reference' => 'SIM-B'])
            ->assertForbidden();

        $this->actingAs($businessA->user)
            ->patch(route('umkm.orders.refunded', $order), ['refund_reference' => 'TRF-A-001'])
            ->assertRedirect();

        $partA->refresh();
        $this->assertEquals(0.0, (float) $partA->refund_due);
        $this->assertEquals(50000.0, (float) $partA->refunded_amount);
        $this->assertSame(Order::REFUND_REFUNDED, $partA->refund_status);
        $this->assertSame(Order::REFUND_REFUNDED, $order->fresh()->refund_status);

        // Statistik Pusat Refund: uang nyata dan simulasi terhitung terpisah.
        $this->actingAs($customer)
            ->get(route('refunds.index'))
            ->assertOk()
            ->assertViewHas('stats', fn (array $stats): bool => (float) $stats['total_refunded_rp'] === 50000.0
                && (float) $stats['pending_payout_rp'] === 0.0
                && $stats['simulation_refunded_count'] === 1);
    }

    public function test_legacy_proof_upload_endpoint_returns_method_not_allowed_and_proof_stays_read_only(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('payment-proofs/bukti-a.jpg', 'bukti');

        ['customer' => $customer, 'order' => $order, 'partA' => $partA, 'partB' => $partB] = $this->makeMixedOrder();

        // Route unggah/konfirmasi/penolakan bukti sudah dihapus; route
        // lihat bukti (read-only) tetap ada.
        $this->assertFalse(Route::has('orders.proof'));
        $this->assertFalse(Route::has('umkm.orders.payment.confirm'));
        $this->assertFalse(Route::has('umkm.orders.payment.reject'));
        $this->assertTrue(Route::has('orders.proof.show'));

        // POST ke URL unggah lama ditolak 405 untuk kedua bagian.
        foreach ([$partA, $partB] as $part) {
            $this->actingAs($customer)
                ->post("/pesanan/{$order->id}/bagian/{$part->id}/bukti-transfer", [
                    'payment_proof' => UploadedFile::fake()->image('bukti-baru.jpg'),
                ])
                ->assertStatus(405);
        }

        $this->assertSame('payment-proofs/bukti-a.jpg', $partA->fresh()->payment_proof);
        $this->assertNull($partB->fresh()->payment_proof);
        $this->assertSame(OrderBusiness::PAYMENT_UNPAID, $partB->fresh()->payment_status);

        // Bukti lama bagian A tetap bisa dilihat read-only oleh pemilik.
        $this->actingAs($customer)
            ->get(route('orders.proof.show', [$order, $partA]))
            ->assertOk();
    }
}
