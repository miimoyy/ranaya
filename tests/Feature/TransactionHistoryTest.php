<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_filter_order_history_by_status_and_payment_method(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id]);

        $completed = $this->makeOrder($customer, $business, $product, [
            'code' => 'RNY-HIST-01',
            'status' => Order::STATUS_COMPLETED,
            'payment_method' => 'transfer',
            'payment_status' => 'paid',
            'payment_proof' => 'payment-proofs/bukti.jpg',
        ]);
        $pending = $this->makeOrder($customer, $business, $product, [
            'code' => 'RNY-HIST-02',
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'cod',
            'payment_status' => 'unpaid',
        ]);

        $this->actingAs($customer)
            ->get(route('orders.index'))
            ->assertOk()
            ->assertSee($completed->code)
            ->assertSee($pending->code)
            // FR-39: label 'Bukti terunggah' sudah tidak ditampilkan;
            // pesanan lama yang lunas tampil sebagai Lunas + Transfer manual.
            ->assertDontSee('Bukti terunggah')
            ->assertSee('Transfer manual')
            ->assertSee('Lunas');

        $this->actingAs($customer)
            ->get(route('orders.index', ['status' => Order::STATUS_COMPLETED]))
            ->assertOk()
            ->assertSee($completed->code)
            ->assertDontSee($pending->code);

        $this->actingAs($customer)
            ->get(route('orders.index', ['metode' => 'cod']))
            ->assertOk()
            ->assertSee($pending->code)
            ->assertDontSee($completed->code);
    }

    public function test_umkm_transaction_history_filters_by_status_and_date(): void
    {
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id]);
        $customer = User::factory()->create();

        $recent = $this->makeOrder($customer, $business, $product, [
            'code' => 'RNY-UMKM-RECENT',
            'status' => Order::STATUS_COMPLETED,
        ]);
        $old = $this->makeOrder($customer, $business, $product, [
            'code' => 'RNY-UMKM-OLD',
            'status' => Order::STATUS_COMPLETED,
        ]);
        $old->forceFill(['created_at' => now()->subDays(20)])->save();

        $this->actingAs($business->user)
            ->get(route('umkm.transactions.index', [
                'status' => Order::STATUS_COMPLETED,
                'dari' => now()->subDays(2)->toDateString(),
                'sampai' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertSee($recent->code)
            ->assertDontSee($old->code)
            ->assertSee('Nilai transaksi');
    }

    public function test_admin_transaction_page_filters_and_shows_summary(): void
    {
        $admin = User::factory()->admin()->create();
        $businessA = BusinessProfile::factory()->create(['name' => 'UMKM Transaksi A']);
        $businessB = BusinessProfile::factory()->create(['name' => 'UMKM Transaksi B']);
        $productA = Product::factory()->create(['business_id' => $businessA->id]);
        $productB = Product::factory()->create(['business_id' => $businessB->id]);
        $customer = User::factory()->create();

        $completed = $this->makeOrder($customer, $businessA, $productA, [
            'code' => 'RNY-ADM-01',
            'status' => Order::STATUS_COMPLETED,
            'payment_status' => 'paid',
            'payment_method' => 'transfer',
            'total' => 250000,
        ]);
        $pending = $this->makeOrder($customer, $businessB, $productB, [
            'code' => 'RNY-ADM-02',
            'status' => Order::STATUS_PENDING,
            'payment_status' => 'unpaid',
            'payment_method' => 'cod',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.transactions.index'))
            ->assertOk()
            ->assertSee($completed->code)
            ->assertSee($pending->code)
            ->assertSee('Omzet selesai');

        $this->actingAs($admin)
            ->get(route('admin.transactions.index', ['business_id' => $businessA->id]))
            ->assertOk()
            ->assertSee($completed->code)
            ->assertDontSee($pending->code);

        $this->actingAs($admin)
            ->get(route('admin.transactions.index', ['payment_status' => 'unpaid', 'payment_method' => 'cod']))
            ->assertOk()
            ->assertSee($pending->code)
            ->assertDontSee($completed->code);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeOrder(User $customer, BusinessProfile $business, Product $product, array $overrides = []): Order
    {
        $order = Order::create([
            'user_id' => $customer->id,
            'code' => 'RNY-TRX-'.fake()->unique()->numerify('####'),
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'transfer',
            'payment_status' => 'unpaid',
            'delivery_method' => 'pickup',
            'total' => 100000,
            ...$overrides,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => 1,
            'price' => $order->total,
            'subtotal' => $order->total,
        ]);

        OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'status' => $order->status,
        ]);

        return $order;
    }
}
