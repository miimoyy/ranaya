<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_umkm_home_links_to_its_own_demand_board(): void
    {
        $umkm = User::factory()->umkm()->create();
        BusinessProfile::factory()->create(['user_id' => $umkm->id]);

        $this->actingAs($umkm)
            ->get(route('home'))
            ->assertOk()
            ->assertSee(route('umkm.demands.index'), false)
            ->assertDontSee(route('demands.create'), false)
            ->assertDontSee(route('admin.dashboard'), false);
    }

    public function test_customer_home_avoids_umkm_and_admin_dashboard_links(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)
            ->get(route('home'))
            ->assertOk()
            ->assertSee(route('demands.create'), false)
            ->assertDontSee(route('umkm.dashboard'), false)
            ->assertDontSee(route('umkm.finance.index'), false)
            ->assertDontSee(route('admin.dashboard'), false);
    }

    public function test_admin_home_links_to_admin_demand_monitor(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('home'))
            ->assertOk()
            ->assertSee(route('admin.demands.index'), false)
            ->assertDontSee(route('demands.create'), false)
            ->assertDontSee(route('umkm.dashboard'), false);
    }

    public function test_catalog_does_not_offer_customer_action_to_umkm(): void
    {
        $umkm = User::factory()->umkm()->create();
        $business = BusinessProfile::factory()->create(['user_id' => $umkm->id]);
        $product = Product::factory()->create([
            'business_id' => $business->id,
            'category_id' => Category::factory()->create()->id,
        ]);

        $this->actingAs($umkm)
            ->get(route('products.show', $product))
            ->assertOk()
            ->assertDontSee(route('demands.create'), false)
            ->assertDontSee(route('cart.store', $product), false)
            ->assertDontSee(route('login'), false)
            ->assertSee(route('umkm.demands.index'), false);
    }

    public function test_role_mismatch_shows_branded_forbidden_page(): void
    {
        $umkm = User::factory()->umkm()->create();
        BusinessProfile::factory()->create(['user_id' => $umkm->id]);

        $this->actingAs($umkm)
            ->get(route('demands.create'))
            ->assertForbidden()
            ->assertSee('Akses dibatasi');
    }
}
