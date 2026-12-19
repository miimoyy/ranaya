<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * FR-39: pembayaran prabayar hanya via simulasi gateway. Transfer manual,
 * unggah bukti, dan konfirmasi/penolakan bukti oleh UMKM sudah dihapus;
 * pesanan transfer lama yang belum lunas dibayar via simulasi gateway.
 */
class PaymentFlowTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Pesanan transfer lama (dibuat langsung di DB seperti data pra-FR-39).
     *
     * @param  array<int, BusinessProfile>  $businesses
     * @param  array<string, mixed>  $overrides
     * @return array{0: User, 1: Order, 2: array<int, OrderBusiness>}
     */
    private function makeOrder(array $businesses, array $overrides = []): array
    {
        $customer = User::factory()->create();

        $order = Order::create([
            'user_id' => $customer->id,
            'code' => 'RNY-PAY-'.fake()->unique()->numerify('####'),
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'transfer',
            'is_sandbox' => false,
            'payment_status' => 'unpaid',
            'payment_deadline_at' => now()->addHours(24),
            'delivery_method' => 'pickup',
            'total' => 100000 * count($businesses),
            ...$overrides,
        ]);

        $parts = [];

        foreach ($businesses as $business) {
            OrderItem::create([
                'order_id' => $order->id,
                'business_id' => $business->id,
                'product_id' => Product::factory()->create(['business_id' => $business->id])->id,
                'name' => 'Produk '.$business->name,
                'quantity' => 1,
                'price' => 100000,
                'subtotal' => 100000,
            ]);

            $parts[] = OrderBusiness::create([
                'order_id' => $order->id,
                'business_id' => $business->id,
                'status' => Order::STATUS_PENDING,
            ]);
        }

        return [$customer, $order, $parts];
    }

    private function legacyProofUploadUrl(Order $order, OrderBusiness $part): string
    {
        return "/pesanan/{$order->id}/bagian/{$part->id}/bukti-transfer";
    }

    public function test_customer_order_page_offers_gateway_simulation_without_manual_transfer_details(): void
    {
        $business = BusinessProfile::factory()->create([
            'payment_provider' => 'BCA',
            'payment_account_number' => '1234567890',
            'payment_account_holder' => 'Rina Kartika',
        ]);
        [$customer, $order] = $this->makeOrder([$business]);

        $this->actingAs($customer)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Bayar via Simulasi Gateway')
            ->assertSee('Transfer manual tidak lagi tersedia')
            ->assertSee(route('orders.gateway-simulation', $order), false)
            ->assertDontSee('Unggah bukti transfer')
            ->assertDontSee('1234567890')
            ->assertDontSee('Rina Kartika')
            ->assertDontSee('name="payment_proof"', false);
    }

    public function test_proof_upload_endpoint_no_longer_exists_and_part_stays_unpaid(): void
    {
        Storage::fake('local');

        $business = BusinessProfile::factory()->create();
        [$customer, $order, [$part]] = $this->makeOrder([$business]);

        $this->assertFalse(Route::has('orders.proof'));
        $this->assertTrue(Route::has('orders.proof.show'));

        $this->actingAs($customer)
            ->post($this->legacyProofUploadUrl($order, $part), [
                'payment_proof' => UploadedFile::fake()->image('bukti.jpg'),
            ])
            ->assertStatus(405);

        $part->refresh();
        $this->assertSame(OrderBusiness::PAYMENT_UNPAID, $part->payment_status);
        $this->assertNull($part->payment_proof);
        $this->assertSame('unpaid', $order->fresh()->payment_status);
    }

    public function test_gateway_simulation_payment_marks_part_paid_and_opens_processing_gate(): void
    {
        $business = BusinessProfile::factory()->create();
        [$customer, $order, [$part]] = $this->makeOrder([$business]);

        // Pagar FR-39: UMKM belum bisa memproses sebelum pembayaran lunas.
        $this->actingAs($business->user)
            ->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_PROCESSING])
            ->assertSessionHasErrors('status');
        $this->assertSame(Order::STATUS_PENDING, $part->fresh()->status);

        $this->actingAs($customer)
            ->post(route('orders.gateway-simulation.pay', $order), [
                'channel' => 'qris',
                'outcome' => 'success',
            ])
            ->assertRedirect(route('orders.show', $order));

        $part->refresh();
        $this->assertSame(OrderBusiness::PAYMENT_PAID, $part->payment_status);
        $this->assertTrue((bool) $part->paid_via_simulation);
        $this->assertTrue($part->isSimulationPaid());
        $this->assertSame('paid', $order->fresh()->payment_status);

        // Setelah lunas via simulasi, UMKM dapat memproses bagiannya.
        $this->actingAs($business->user)
            ->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_PROCESSING])
            ->assertRedirect();
        $this->assertSame(Order::STATUS_PROCESSING, $part->fresh()->status);
    }

    public function test_rejected_legacy_part_can_be_paid_via_gateway_simulation(): void
    {
        $business = BusinessProfile::factory()->create();
        [$customer, $order, [$part]] = $this->makeOrder([$business]);

        // Keadaan lama: bukti pernah ditolak UMKM sebelum FR-39.
        $part->update(['payment_status' => OrderBusiness::PAYMENT_REJECTED]);

        $this->assertFalse(Route::has('umkm.orders.payment.reject'));
        $this->assertFalse(Route::has('umkm.orders.payment.confirm'));

        $this->actingAs($customer)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Bayar via Simulasi Gateway');

        $this->actingAs($customer)
            ->post(route('orders.gateway-simulation.pay', $order), [
                'channel' => 'va_bca',
                'outcome' => 'success',
            ])
            ->assertRedirect(route('orders.show', $order));

        $part->refresh();
        $this->assertSame(OrderBusiness::PAYMENT_PAID, $part->payment_status);
        $this->assertTrue((bool) $part->paid_via_simulation);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame('sandbox', $order->fresh()->payment_method);
    }

    public function test_umkm_cannot_view_another_business_proof_in_the_same_order(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('payment-proofs/bukti-a.jpg', 'bukti');

        $businessA = BusinessProfile::factory()->create();
        $businessB = BusinessProfile::factory()->create();
        [$customer, $order, [$partA]] = $this->makeOrder([$businessA, $businessB]);

        $partA->update([
            'payment_status' => OrderBusiness::PAYMENT_PAID,
            'payment_proof' => 'payment-proofs/bukti-a.jpg',
            'paid_via_simulation' => false,
        ]);

        // showProof read-only tetap berlaku untuk bukti lama.
        $this->actingAs($businessB->user)
            ->get(route('orders.proof.show', [$order, $partA]))
            ->assertForbidden();

        $this->actingAs($businessA->user)
            ->get(route('orders.proof.show', [$order, $partA]))
            ->assertOk();

        $this->actingAs($customer)
            ->get(route('orders.proof.show', [$order, $partA]))
            ->assertOk();
    }

    public function test_other_umkm_cannot_pay_or_confirm_another_business_part(): void
    {
        $business = BusinessProfile::factory()->create();
        $other = BusinessProfile::factory()->create();
        [, $order, [$part]] = $this->makeOrder([$business]);

        // Endpoint konfirmasi UMKM sudah tidak ada; pembayaran simulasi
        // hanya boleh dilakukan pembeli pemilik pesanan.
        $this->assertFalse(Route::has('umkm.orders.payment.confirm'));

        $this->actingAs($other->user)
            ->post(route('orders.gateway-simulation.pay', $order), [
                'channel' => 'qris',
                'outcome' => 'success',
            ])
            ->assertForbidden();

        $this->actingAs($business->user)
            ->post(route('orders.gateway-simulation.pay', $order), [
                'channel' => 'qris',
                'outcome' => 'success',
            ])
            ->assertForbidden();

        $this->assertSame(OrderBusiness::PAYMENT_UNPAID, $part->fresh()->payment_status);
    }

    public function test_multi_business_order_becomes_paid_only_when_every_part_is_paid(): void
    {
        $businessA = BusinessProfile::factory()->create();
        $businessB = BusinessProfile::factory()->create();
        [$customer, $order, [$partA, $partB]] = $this->makeOrder([$businessA, $businessB]);

        // Bagian A lunas nyata di era transfer manual (bukti terisi).
        $partA->update([
            'payment_status' => OrderBusiness::PAYMENT_PAID,
            'payment_proof' => 'payment-proofs/bukti-a.jpg',
            'paid_via_simulation' => false,
        ]);
        app(OrderService::class)->syncPaymentStatus($order->fresh('orderBusinesses'));

        $this->assertSame('partial', $order->fresh()->payment_status);
        $this->assertNotSame('paid', $order->fresh()->payment_status);

        // Pembeli melunasi sisa bagian via simulasi gateway.
        $this->actingAs($customer)
            ->post(route('orders.gateway-simulation.pay', $order), [
                'channel' => 'qris',
                'outcome' => 'success',
            ])
            ->assertRedirect(route('orders.show', $order));

        $this->assertSame('paid', $order->fresh()->payment_status);

        // Bagian A tidak berubah menjadi simulasi; bagian B tercatat simulasi.
        $partA->refresh();
        $partB->refresh();
        $this->assertFalse((bool) $partA->paid_via_simulation);
        $this->assertSame('payment-proofs/bukti-a.jpg', $partA->payment_proof);
        $this->assertFalse($partA->isSimulationPaid());
        $this->assertTrue((bool) $partB->paid_via_simulation);
        $this->assertTrue($partB->isSimulationPaid());
    }

    public function test_cod_part_is_paid_only_after_cash_received_confirmation(): void
    {
        $business = BusinessProfile::factory()->create();
        [, $order, [$part]] = $this->makeOrder([$business], ['payment_method' => 'cod', 'payment_deadline_at' => null]);

        foreach ([Order::STATUS_PROCESSING, Order::STATUS_SHIPPED, Order::STATUS_COMPLETED] as $status) {
            $this->actingAs($business->user)
                ->patch(route('umkm.orders.status', $order), ['status' => $status])
                ->assertRedirect();
        }

        $this->assertSame(OrderBusiness::PAYMENT_UNPAID, $part->fresh()->payment_status);
        $this->assertSame('unpaid', $order->fresh()->payment_status);

        $this->actingAs($business->user)
            ->patch(route('umkm.orders.payment.cod', $order))
            ->assertRedirect();

        $this->assertSame(OrderBusiness::PAYMENT_PAID, $part->fresh()->payment_status);
        $this->assertSame('paid', $order->fresh()->payment_status);
    }
}
