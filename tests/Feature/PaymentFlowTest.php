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
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentFlowTest extends TestCase
{
    use RefreshDatabase;

    /**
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
            'payment_status' => 'unpaid',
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

    public function test_customer_order_page_shows_each_business_payment_destination(): void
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
            ->assertSee('BCA')
            ->assertSee('1234567890')
            ->assertSee('Rina Kartika')
            ->assertSee('Unggah bukti transfer');
    }

    public function test_uploading_proof_puts_part_in_waiting_verification_not_paid(): void
    {
        Storage::fake('local');

        $business = BusinessProfile::factory()->create();
        [$customer, $order, [$part]] = $this->makeOrder([$business]);

        $this->actingAs($customer)
            ->post(route('orders.proof', [$order, $part]), [
                'payment_proof' => UploadedFile::fake()->image('bukti.jpg'),
            ])
            ->assertRedirect();

        $part->refresh();
        $order->refresh();

        $this->assertSame(OrderBusiness::PAYMENT_WAITING, $part->payment_status);
        $this->assertNotSame(OrderBusiness::PAYMENT_PAID, $part->payment_status);
        $this->assertNotNull($part->payment_proof);
        $this->assertSame('waiting_verification', $order->payment_status);
    }

    public function test_umkm_can_confirm_their_part_payment(): void
    {
        $business = BusinessProfile::factory()->create();
        [$customer, $order, [$part]] = $this->makeOrder([$business]);

        $part->update([
            'payment_status' => OrderBusiness::PAYMENT_WAITING,
            'payment_proof' => 'payment-proofs/bukti.jpg',
        ]);

        $this->actingAs($business->user)
            ->patch(route('umkm.orders.payment.confirm', $order))
            ->assertRedirect();

        $this->assertSame(OrderBusiness::PAYMENT_PAID, $part->fresh()->payment_status);
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_umkm_can_reject_proof_and_customer_can_upload_again(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('payment-proofs/bukti.jpg', 'bukti');

        $business = BusinessProfile::factory()->create();
        [$customer, $order, [$part]] = $this->makeOrder([$business]);

        $part->update([
            'payment_status' => OrderBusiness::PAYMENT_WAITING,
            'payment_proof' => 'payment-proofs/bukti.jpg',
        ]);

        $this->actingAs($business->user)
            ->patch(route('umkm.orders.payment.reject', $order))
            ->assertRedirect();

        $part->refresh();

        $this->assertSame(OrderBusiness::PAYMENT_REJECTED, $part->payment_status);
        $this->assertNull($part->payment_proof);
        Storage::disk('local')->assertMissing('payment-proofs/bukti.jpg');
        $this->assertSame('unpaid', $order->fresh()->payment_status);

        $this->actingAs($customer)
            ->post(route('orders.proof', [$order, $part]), [
                'payment_proof' => UploadedFile::fake()->image('bukti-baru.jpg'),
            ])
            ->assertRedirect();

        $this->assertSame(OrderBusiness::PAYMENT_WAITING, $part->fresh()->payment_status);
    }

    public function test_umkm_cannot_view_another_business_proof_in_the_same_order(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('payment-proofs/bukti-a.jpg', 'bukti');

        $businessA = BusinessProfile::factory()->create();
        $businessB = BusinessProfile::factory()->create();
        [, $order, [$partA]] = $this->makeOrder([$businessA, $businessB]);

        $partA->update([
            'payment_status' => OrderBusiness::PAYMENT_WAITING,
            'payment_proof' => 'payment-proofs/bukti-a.jpg',
        ]);

        $this->actingAs($businessB->user)
            ->get(route('orders.proof.show', [$order, $partA]))
            ->assertForbidden();
    }

    public function test_umkm_cannot_confirm_another_business_part(): void
    {
        $business = BusinessProfile::factory()->create();
        $other = BusinessProfile::factory()->create();
        [, $order, [$part]] = $this->makeOrder([$business]);

        $part->update(['payment_status' => OrderBusiness::PAYMENT_WAITING]);

        $this->actingAs($other->user)
            ->patch(route('umkm.orders.payment.confirm', $order))
            ->assertForbidden();
    }

    public function test_multi_business_order_is_paid_only_after_all_parts_are_confirmed(): void
    {
        $businessA = BusinessProfile::factory()->create();
        $businessB = BusinessProfile::factory()->create();
        [, $order, $parts] = $this->makeOrder([$businessA, $businessB]);

        foreach ($parts as $part) {
            $part->update(['payment_status' => OrderBusiness::PAYMENT_WAITING]);
        }

        app(OrderService::class)->syncPaymentStatus($order->fresh('orderBusinesses'));

        $this->actingAs($businessA->user)
            ->patch(route('umkm.orders.payment.confirm', $order))
            ->assertRedirect();

        $this->assertSame('partial', $order->fresh()->payment_status);
        $this->assertNotSame('paid', $order->fresh()->payment_status);

        $this->actingAs($businessB->user)
            ->patch(route('umkm.orders.payment.confirm', $order))
            ->assertRedirect();

        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_cod_part_is_paid_only_after_cash_received_confirmation(): void
    {
        $business = BusinessProfile::factory()->create();
        [, $order, [$part]] = $this->makeOrder([$business], ['payment_method' => 'cod']);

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
