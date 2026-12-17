<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\FinancialTransaction;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PdfExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_download_order_receipt(): void
    {
        [$customer, $order] = $this->makeOrder();

        $response = $this->actingAs($customer)->get(route('orders.receipt', $order));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('nota-'.$order->code.'.pdf', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_customer_cannot_download_other_customers_receipt(): void
    {
        [, $order] = $this->makeOrder();
        $other = User::factory()->create();

        $this->actingAs($other)
            ->get(route('orders.receipt', $order))
            ->assertForbidden();
    }

    public function test_umkm_can_download_filtered_transaction_pdf(): void
    {
        [$customer, $order] = $this->makeOrder();
        $business = $order->items->first()->business;

        $response = $this->actingAs($business->user)->get(route('umkm.transactions.pdf', [
            'status' => Order::STATUS_COMPLETED,
            'dari' => now()->subDay()->toDateString(),
            'sampai' => now()->toDateString(),
        ]));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('rekap-transaksi-'.$business->slug.'.pdf', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());

        $this->actingAs($business->user)
            ->get(route('umkm.transactions.pdf', ['dari' => '2026-12-10', 'sampai' => '2026-12-01']))
            ->assertSessionHasErrors('sampai');
    }

    public function test_umkm_can_download_finance_pdf(): void
    {
        [$customer, $order] = $this->makeOrder();
        $business = $order->items->first()->business;
        FinancialTransaction::create([
            'business_id' => $business->id,
            'type' => 'expense',
            'amount' => 75000,
            'description' => 'Beli kemasan kue',
            'date' => now()->toDateString(),
        ]);

        $response = $this->actingAs($business->user)
            ->get(route('umkm.finance.pdf', ['jenis' => 'expense']));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('laporan-keuangan-'.$business->slug.'.pdf', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_admin_can_download_transaction_pdf_with_filters(): void
    {
        [$customer, $order] = $this->makeOrder();
        $admin = User::factory()->admin()->create();
        $business = $order->items->first()->business;

        $response = $this->actingAs($admin)->get(route('admin.transactions.pdf', [
            'business_id' => $business->id,
            'payment_status' => 'paid',
        ]));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_pdf_exports_require_correct_role(): void
    {
        [$customer, $order] = $this->makeOrder();
        $business = $order->items->first()->business;
        $admin = User::factory()->admin()->create();

        $this->actingAs($customer)
            ->get(route('umkm.transactions.pdf'))
            ->assertForbidden();

        $this->actingAs($customer)
            ->get(route('umkm.finance.pdf'))
            ->assertForbidden();

        $this->actingAs($customer)
            ->get(route('admin.transactions.pdf'))
            ->assertForbidden();

        $this->actingAs($business->user)
            ->get(route('admin.transactions.pdf'))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('umkm.transactions.pdf'))
            ->assertForbidden();
    }

    /**
     * @return array{0: User, 1: Order}
     */
    private function makeOrder(): array
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create(['name' => 'Toko Nota']);
        $product = Product::factory()->create(['business_id' => $business->id]);

        $order = Order::create([
            'user_id' => $customer->id,
            'code' => 'RNY-PDF-001',
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_COMPLETED,
            'payment_method' => 'transfer',
            'payment_status' => 'paid',
            'delivery_method' => 'pickup',
            'total' => 100000,
            'deadline' => now()->addDays(2),
            'notes' => 'Tolong dibungkus rapi.',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => 1,
            'price' => 100000,
            'subtotal' => 100000,
        ]);

        OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'status' => Order::STATUS_COMPLETED,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
        ]);

        return [$customer, $order];
    }
}
