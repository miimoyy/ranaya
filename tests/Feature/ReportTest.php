<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\BusinessSanction;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_report_a_business(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();

        $this->actingAs($customer)
            ->post(route('reports.store'), [
                'business_id' => $business->id,
                'reason' => Report::REASON_FRAUD,
                'description' => 'Pesanan tidak pernah dikirim setelah pembayaran.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('reports', [
            'user_id' => $customer->id,
            'business_id' => $business->id,
            'reason' => Report::REASON_FRAUD,
            'status' => Report::STATUS_NEW,
        ]);
    }

    public function test_only_one_open_report_per_customer_and_business(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        Report::create([
            'user_id' => $customer->id,
            'business_id' => $business->id,
            'reason' => Report::REASON_OTHER,
            'description' => 'Laporan pertama.',
            'status' => Report::STATUS_PROCESSING,
        ]);

        $this->actingAs($customer)
            ->post(route('reports.store'), [
                'business_id' => $business->id,
                'reason' => Report::REASON_OTHER,
                'description' => 'Laporan kedua.',
            ])
            ->assertSessionHasErrors('description');

        $this->assertDatabaseCount('reports', 1);
    }

    public function test_order_report_must_belong_to_customer_and_business(): void
    {
        $customer = User::factory()->create();
        $other = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id]);
        $order = Order::create([
            'user_id' => $other->id,
            'code' => 'RNY-REPORT-01',
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_COMPLETED,
            'payment_method' => 'transfer',
            'payment_status' => 'paid',
            'delivery_method' => 'pickup',
            'total' => 100000,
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
        ]);

        $this->actingAs($customer)
            ->post(route('reports.store'), [
                'business_id' => $business->id,
                'order_id' => $order->id,
                'reason' => Report::REASON_NOT_AS_DESCRIBED,
                'description' => 'Produk tidak sesuai.',
            ])
            ->assertSessionHasErrors('order_id');

        $this->assertDatabaseCount('reports', 0);
    }

    public function test_admin_can_filter_and_view_reports(): void
    {
        $admin = User::factory()->admin()->create();
        $business = BusinessProfile::factory()->create(['name' => 'Toko Laporan']);
        $customer = User::factory()->create(['name' => 'Pelapor Setia']);
        Report::create([
            'user_id' => $customer->id,
            'business_id' => $business->id,
            'reason' => Report::REASON_UNTRUSTWORTHY,
            'description' => 'Tidak amanah dalam mengerjakan pesanan.',
            'status' => Report::STATUS_NEW,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.reports.index', ['status' => 'baru', 'reason' => Report::REASON_UNTRUSTWORTHY]))
            ->assertOk()
            ->assertSee('Toko Laporan')
            ->assertSee('Pelapor Setia');

        $report = Report::firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.reports.show', $report))
            ->assertOk()
            ->assertSee('Tidak amanah dalam mengerjakan pesanan.');
    }

    public function test_admin_actions_require_note(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->makeReport();

        $this->actingAs($admin)
            ->patch(route('admin.reports.process', $report), [])
            ->assertSessionHasErrors('admin_note');

        $this->assertSame(Report::STATUS_NEW, $report->fresh()->status);
    }

    public function test_admin_can_process_and_reject_report(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->makeReport();

        $this->actingAs($admin)
            ->patch(route('admin.reports.process', $report), ['admin_note' => 'Sedang dikonfirmasi.'])
            ->assertRedirect();

        $this->assertSame(Report::STATUS_PROCESSING, $report->fresh()->status);
        $this->assertSame($admin->id, $report->fresh()->resolved_by);

        $this->actingAs($admin)
            ->patch(route('admin.reports.reject', $report), ['admin_note' => 'Bukti tidak cukup.'])
            ->assertRedirect();

        $this->assertSame(Report::STATUS_REJECTED, $report->fresh()->status);
        $this->assertSame('Bukti tidak cukup.', $report->fresh()->admin_note);
    }

    public function test_admin_can_warn_business_from_report(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->makeReport();

        $this->actingAs($admin)
            ->patch(route('admin.reports.warn', $report), ['admin_note' => 'Peringatan pertama.'])
            ->assertRedirect();

        $this->assertSame(Report::STATUS_ACTIONED, $report->fresh()->status);
        $this->assertDatabaseHas('business_sanctions', [
            'business_id' => $report->business_id,
            'admin_id' => $admin->id,
            'report_id' => $report->id,
            'type' => BusinessSanction::TYPE_WARNING,
            'reason' => 'Peringatan pertama.',
        ]);
    }

    public function test_admin_can_suspend_business_from_report(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->makeReport();

        $this->actingAs($admin)
            ->patch(route('admin.reports.suspend', $report), ['admin_note' => 'Pelanggaran berat.'])
            ->assertRedirect();

        $this->assertSame(Report::STATUS_ACTIONED, $report->fresh()->status);
        $this->assertSame(BusinessProfile::STATUS_SUSPENDED, $report->business->fresh()->status);
        $this->assertSame('Pelanggaran berat.', $report->business->fresh()->suspension_reason);
        $this->assertDatabaseHas('business_sanctions', [
            'business_id' => $report->business_id,
            'report_id' => $report->id,
            'type' => BusinessSanction::TYPE_SUSPEND,
        ]);
    }

    public function test_non_customer_cannot_submit_report(): void
    {
        $business = BusinessProfile::factory()->create();

        $this->actingAs($business->user)
            ->post(route('reports.store'), [
                'business_id' => $business->id,
                'reason' => Report::REASON_OTHER,
                'description' => 'Coba lapor.',
            ])
            ->assertForbidden();
    }

    private function makeReport(): Report
    {
        return Report::create([
            'user_id' => User::factory()->create()->id,
            'business_id' => BusinessProfile::factory()->create()->id,
            'reason' => Report::REASON_FRAUD,
            'description' => 'Laporan uji.',
            'status' => Report::STATUS_NEW,
        ]);
    }
}
