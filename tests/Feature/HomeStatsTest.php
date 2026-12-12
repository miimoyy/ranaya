<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\DemandRequest;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeStatsTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_stats_are_read_live_from_the_database(): void
    {
        $approved = BusinessProfile::factory()->create();
        $pending = BusinessProfile::factory()->pending()->create();

        Product::factory()->create([
            'business_id' => $approved->id,
            'status' => Product::STATUS_ACTIVE,
        ]);
        Product::factory()->create([
            'business_id' => $pending->id,
            'status' => Product::STATUS_ACTIVE,
        ]);
        Product::factory()->create([
            'business_id' => $approved->id,
            'status' => Product::STATUS_INACTIVE,
        ]);

        DemandRequest::factory()->create(['status' => DemandRequest::STATUS_OPEN]);
        DemandRequest::factory()->create(['status' => DemandRequest::STATUS_CANCELLED]);

        $this->get(route('home'))
            ->assertOk()
            ->assertViewHas('approvedBusinessCount', 1)
            ->assertViewHas('activeProductCount', 1)
            ->assertViewHas('openDemandCount', 1);

        BusinessProfile::factory()->create();
        Product::factory()->create(['business_id' => $approved->id, 'status' => Product::STATUS_ACTIVE]);
        DemandRequest::factory()->create(['status' => DemandRequest::STATUS_OPEN]);

        $this->get(route('home'))
            ->assertOk()
            ->assertViewHas('approvedBusinessCount', 2)
            ->assertViewHas('activeProductCount', 2)
            ->assertViewHas('openDemandCount', 2);
    }

    public function test_admin_dashboard_uses_the_same_live_product_count(): void
    {
        $admin = User::factory()->admin()->create();
        $approved = BusinessProfile::factory()->create();
        $pending = BusinessProfile::factory()->pending()->create();

        Product::factory()->create(['business_id' => $approved->id, 'status' => Product::STATUS_ACTIVE]);
        Product::factory()->create(['business_id' => $pending->id, 'status' => Product::STATUS_ACTIVE]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('stats', fn (array $stats): bool => $stats['activeProducts'] === 1);
    }
}
