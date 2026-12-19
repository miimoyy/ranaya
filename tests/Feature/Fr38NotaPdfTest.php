<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Fr38NotaPdfTest extends TestCase
{
    use RefreshDatabase;

    public function test_nota_dua_umkm_dengan_voucher_toko_rekonsiliasi(): void
    {
        $customer = User::factory()->create();
        $tokoA = BusinessProfile::factory()->create(['name' => 'Toko A']);
        $tokoB = BusinessProfile::factory()->create(['name' => 'Toko B']);
        $voucher = Voucher::factory()->create([
            'business_id' => $tokoA->id,
            'code' => 'TOKO20',
            'type' => Voucher::TYPE_FIXED,
            'value' => 20000,
        ]);

        // A: produk 100.000 + ongkir 10.000 - diskon 20.000 = 90.000
        // B: produk 50.000 + ongkir 8.000 = 58.000; total pesanan 148.000
        $order = $this->makeOrder($customer, [
            ['business' => $tokoA, 'price' => 100000, 'shipping_fee' => 10000, 'status' => Order::STATUS_COMPLETED],
            ['business' => $tokoB, 'price' => 50000, 'shipping_fee' => 8000, 'status' => Order::STATUS_COMPLETED],
        ], discount: 20000, total: 148000, voucher: $voucher);

        $order->load(['items.business', 'orderBusinesses.business', 'demandRequest', 'customer', 'voucher']);
        $partA = $order->orderBusinesses->firstWhere('business_id', $tokoA->id);
        $partB = $order->orderBusinesses->firstWhere('business_id', $tokoB->id);

        $this->assertSame(20000.0, $order->discountForPart($partA));
        $this->assertSame(0.0, $order->discountForPart($partB));
        $this->assertSame(90000.0, $order->payableSubtotalForPart($partA));
        $this->assertSame(58000.0, $order->payableSubtotalForPart($partB));
        $this->assertSame(
            (float) $order->total,
            $order->payableSubtotalForPart($partA) + $order->payableSubtotalForPart($partB)
        );

        $html = view('pdf.order-receipt', ['order' => $order])->render();

        // Baris diskon hanya di bagian A dan di blok total akhir.
        $this->assertSame(2, substr_count($html, 'Diskon voucher'));
        $this->assertStringContainsString('−Rp 20.000', $html);
        $this->assertStringContainsString('Rp 90.000', $html);
        $this->assertStringContainsString('Rp 58.000', $html);
        // Blok total akhir: subtotal aktif 150.000, ongkir aktif 18.000, total 148.000.
        $this->assertStringContainsString('Rp 150.000', $html);
        $this->assertStringContainsString('Rp 18.000', $html);
        $this->assertStringContainsString('Rp 148.000', $html);
    }

    public function test_nota_bagian_cancelled_tidak_ikut_total(): void
    {
        $customer = User::factory()->create();
        $tokoA = BusinessProfile::factory()->create(['name' => 'Toko A']);
        $tokoB = BusinessProfile::factory()->create(['name' => 'Toko B']);

        // A aktif: 100.000 + 10.000 = 110.000. B dibatalkan: 50.000 + 8.000 tidak dihitung.
        $order = $this->makeOrder($customer, [
            ['business' => $tokoA, 'price' => 100000, 'shipping_fee' => 10000, 'status' => Order::STATUS_COMPLETED],
            ['business' => $tokoB, 'price' => 50000, 'shipping_fee' => 8000, 'status' => Order::STATUS_CANCELLED],
        ], total: 110000);

        $order->load(['items.business', 'orderBusinesses.business', 'demandRequest', 'customer', 'voucher']);
        $partA = $order->orderBusinesses->firstWhere('business_id', $tokoA->id);
        $partB = $order->orderBusinesses->firstWhere('business_id', $tokoB->id);

        $this->assertSame(110000.0, $order->payableSubtotalForPart($partA));
        $this->assertSame(0.0, $order->payableSubtotalForPart($partB));
        $this->assertSame(10000.0, $order->shippingTotal());

        $html = view('pdf.order-receipt', ['order' => $order])->render();

        $this->assertStringContainsString('Dibatalkan', $html);
        $this->assertStringContainsString('Bagian dibatalkan — tidak dihitung dalam total pesanan.', $html);
        $this->assertStringContainsString('<s>Rp 58.000</s> Rp 0', $html);
        // Blok total akhir hanya bagian aktif.
        $this->assertStringContainsString('1 item', $html);
        $this->assertStringContainsString('Rp 110.000', $html);
        $this->assertStringNotContainsString('Rp 168.000', $html);
        $this->assertStringNotContainsString('Diskon voucher', $html);
    }

    public function test_nota_tanpa_voucher_tetap_sama_seperti_sebelumnya(): void
    {
        $customer = User::factory()->create();
        $toko = BusinessProfile::factory()->create(['name' => 'Toko Tunggal']);

        $order = $this->makeOrder($customer, [
            ['business' => $toko, 'price' => 100000, 'shipping_fee' => 0, 'status' => Order::STATUS_COMPLETED],
        ], total: 100000, deliveryMethod: 'pickup');

        $order->load(['items.business', 'orderBusinesses.business', 'demandRequest', 'customer', 'voucher']);
        $part = $order->orderBusinesses->first();

        // Tanpa voucher, total per bagian = subtotal lama (produk + ongkir).
        $this->assertSame($part->subtotal(), $order->payableSubtotalForPart($part));
        $this->assertSame(0.0, $order->discountForPart($part));

        $html = view('pdf.order-receipt', ['order' => $order])->render();

        $this->assertStringNotContainsString('Diskon voucher', $html);
        $this->assertStringContainsString('Gratis', $html);
        $this->assertStringContainsString('Rp 100.000', $html);
        $this->assertStringContainsString('1 item', $html);
    }

    public function test_rekap_transaksi_umkm_memakai_total_bayar_per_bagian(): void
    {
        $customer = User::factory()->create();
        $tokoA = BusinessProfile::factory()->create(['name' => 'Toko A']);
        $tokoB = BusinessProfile::factory()->create(['name' => 'Toko B']);
        $voucher = Voucher::factory()->create([
            'business_id' => $tokoA->id,
            'code' => 'TOKO20',
            'type' => Voucher::TYPE_FIXED,
            'value' => 20000,
        ]);

        $orderVoucher = $this->makeOrder($customer, [
            ['business' => $tokoA, 'price' => 100000, 'shipping_fee' => 10000, 'status' => Order::STATUS_COMPLETED],
            ['business' => $tokoB, 'price' => 50000, 'shipping_fee' => 8000, 'status' => Order::STATUS_COMPLETED],
        ], discount: 20000, total: 148000, voucher: $voucher);

        $orderCancelled = $this->makeOrder($customer, [
            ['business' => $tokoB, 'price' => 50000, 'shipping_fee' => 8000, 'status' => Order::STATUS_CANCELLED],
        ], total: 0);

        $htmlA = $this->renderTransactions($tokoA, [$orderVoucher]);
        // Nilai baris = payable (90.000), bukan gross 110.000.
        $this->assertStringContainsString('Rp 90.000', $htmlA);

        $htmlB = $this->renderTransactions($tokoB, [$orderCancelled]);
        $this->assertStringContainsString('Dibatalkan', $htmlB);
        $this->assertStringContainsString('Rp 0', $htmlB);
        $this->assertStringNotContainsString('Rp 58.000', $htmlB);
    }

    /**
     * @param  array<int, array{business: BusinessProfile, price: int, shipping_fee: int, status: string}>  $parts
     */
    private function makeOrder(
        User $customer,
        array $parts,
        float $discount = 0,
        float $total = 0,
        ?Voucher $voucher = null,
        string $deliveryMethod = 'delivery',
    ): Order {
        $order = Order::create([
            'user_id' => $customer->id,
            'code' => 'RNY-FR38-'.strtoupper(uniqid()),
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_COMPLETED,
            'payment_method' => 'transfer',
            'payment_status' => 'paid',
            'delivery_method' => $deliveryMethod,
            'voucher_id' => $voucher?->id,
            'voucher_code' => $voucher?->code,
            'discount_amount' => $discount,
            'total' => $total,
            'deadline' => now()->addDays(2),
        ]);

        foreach ($parts as $spec) {
            $business = $spec['business'];
            $product = Product::factory()->create(['business_id' => $business->id]);

            OrderItem::create([
                'order_id' => $order->id,
                'business_id' => $business->id,
                'product_id' => $product->id,
                'name' => $product->name,
                'quantity' => 1,
                'price' => $spec['price'],
                'subtotal' => $spec['price'],
            ]);

            OrderBusiness::create([
                'order_id' => $order->id,
                'business_id' => $business->id,
                'status' => $spec['status'],
                'payment_status' => OrderBusiness::PAYMENT_PAID,
                'shipping_fee' => $spec['shipping_fee'],
            ]);
        }

        return $order;
    }

    /**
     * @param  array<int, Order>  $orders
     */
    private function renderTransactions(BusinessProfile $business, array $orders): string
    {
        $collection = collect($orders)->each(
            fn (Order $order) => $order->load(['customer', 'items', 'orderBusinesses', 'voucher'])
        );

        return view('pdf.umkm-transactions', [
            'business' => $business,
            'orders' => $collection,
            'status' => '',
            'from' => null,
            'to' => null,
            'summary' => ['count' => $collection->count(), 'gross' => 0, 'paid' => 0],
        ])->render();
    }
}
