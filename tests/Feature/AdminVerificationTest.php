<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_approve_pending_business(): void
    {
        $admin = User::factory()->admin()->create();
        $business = BusinessProfile::factory()->pending()->create();

        $this->actingAs($admin)
            ->patch(route('admin.businesses.approve', $business))
            ->assertRedirect();

        $business->refresh();

        $this->assertSame(BusinessProfile::STATUS_APPROVED, $business->status);
        $this->assertNotNull($business->approved_at);
    }

    public function test_admin_can_reject_business_with_reason(): void
    {
        $admin = User::factory()->admin()->create();
        $business = BusinessProfile::factory()->pending()->create();

        $this->actingAs($admin)
            ->patch(route('admin.businesses.reject', $business), [
                'rejection_reason' => 'Foto produk belum ada.',
            ])
            ->assertRedirect();

        $business->refresh();

        $this->assertSame(BusinessProfile::STATUS_REJECTED, $business->status);
        $this->assertSame('Foto produk belum ada.', $business->rejection_reason);
    }

    public function test_non_admin_cannot_access_admin_area(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.dashboard'))
            ->assertForbidden();

        $this->actingAs(User::factory()->umkm()->create())
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }

    public function test_admin_can_toggle_product_visibility(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create();

        $this->actingAs($admin)
            ->patch(route('admin.products.toggle', $product))
            ->assertRedirect();

        $this->assertSame(Product::STATUS_INACTIVE, $product->fresh()->status);
    }
}
