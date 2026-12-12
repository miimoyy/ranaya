<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusinessMapTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_map_shows_only_approved_businesses_with_coordinates(): void
    {
        $category = Category::factory()->create(['name' => 'Kategori Peta']);
        $visible = BusinessProfile::factory()->create([
            'name' => 'UMKM Terlihat di Peta',
            'category_id' => $category->id,
            'latitude' => -6.5950,
            'longitude' => 106.7900,
        ]);
        BusinessProfile::factory()->pending()->create([
            'name' => 'UMKM Pending Peta',
            'latitude' => -6.5960,
            'longitude' => 106.7910,
        ]);
        BusinessProfile::factory()->create([
            'name' => 'UMKM Tanpa Lokasi',
            'latitude' => null,
            'longitude' => null,
        ]);
        BusinessProfile::factory()->create([
            'name' => 'UMKM Ditangguhkan Peta',
            'status' => BusinessProfile::STATUS_SUSPENDED,
            'latitude' => -6.5970,
            'longitude' => 106.7920,
        ]);

        $this->get(route('map.index'))
            ->assertOk()
            ->assertSee($visible->name)
            ->assertDontSee('UMKM Pending Peta')
            ->assertDontSee('UMKM Tanpa Lokasi')
            ->assertDontSee('UMKM Ditangguhkan Peta')
            ->assertSee('OpenStreetMap');
    }

    public function test_map_can_filter_by_category(): void
    {
        $category = Category::factory()->create(['name' => 'Kategori Filter Peta']);
        $matching = BusinessProfile::factory()->create([
            'name' => 'UMKM Kategori Peta',
            'category_id' => $category->id,
            'latitude' => -6.5950,
            'longitude' => 106.7900,
        ]);
        $other = BusinessProfile::factory()->create([
            'name' => 'UMKM Kategori Lain',
            'latitude' => -6.5960,
            'longitude' => 106.7910,
        ]);

        $this->get(route('map.index', ['kategori' => $category->slug]))
            ->assertOk()
            ->assertSee($matching->name)
            ->assertDontSee($other->name);
    }

    public function test_umkm_can_save_location_from_settings(): void
    {
        $business = BusinessProfile::factory()->create();

        $this->actingAs($business->user)
            ->patch(route('umkm.settings.update'), [
                'name' => $business->name,
                'category_id' => $business->category_id,
                'description' => $business->description,
                'address' => $business->address,
                'city' => $business->city,
                'phone' => $business->phone,
                'latitude' => -6.5931234,
                'longitude' => 106.7923456,
                'target_margin' => 30,
            ])
            ->assertRedirect();

        $business->refresh();

        $this->assertEquals(-6.5931234, $business->latitude);
        $this->assertEquals(106.7923456, $business->longitude);
    }

    public function test_location_validation_rejects_invalid_coordinates(): void
    {
        $business = BusinessProfile::factory()->create();

        $this->actingAs($business->user)
            ->patch(route('umkm.settings.update'), [
                'name' => $business->name,
                'category_id' => $business->category_id,
                'city' => $business->city,
                'phone' => $business->phone,
                'latitude' => 200,
                'longitude' => -200,
                'target_margin' => 30,
            ])
            ->assertSessionHasErrors(['latitude', 'longitude']);
    }
}
