<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_loads(): void
    {
        $this->get('/')->assertOk()->assertSee('RANAYA');
    }

    public function test_catalog_only_lists_active_products_from_approved_businesses(): void
    {
        $visible = Product::factory()->create(['name' => 'Hampers Terlihat']);
        $inactive = Product::factory()->create([
            'name' => 'Hampers Nonaktif',
            'status' => Product::STATUS_INACTIVE,
        ]);
        Product::factory()->create([
            'name' => 'Hampers Usaha Pending',
            'business_id' => BusinessProfile::factory()->pending(),
        ]);

        $this->get(route('catalog.index'))
            ->assertOk()
            ->assertSee($visible->name)
            ->assertDontSee($inactive->name)
            ->assertDontSee('Hampers Usaha Pending');
    }

    public function test_catalog_can_be_filtered_by_search_and_category(): void
    {
        $category = Category::factory()->create(['name' => 'Hampers']);
        $matching = Product::factory()->create(['name' => 'Hampers Kopi', 'category_id' => $category->id]);
        $other = Product::factory()->create(['name' => 'Kue Lapis']);

        $this->get(route('catalog.index', ['q' => 'Kopi']))
            ->assertOk()
            ->assertSee($matching->name)
            ->assertDontSee($other->name);

        $this->get(route('catalog.index', ['kategori' => $category->slug]))
            ->assertOk()
            ->assertSee($matching->name)
            ->assertDontSee($other->name);
    }

    public function test_product_detail_is_visible_and_inactive_product_returns_404(): void
    {
        $product = Product::factory()->create(['stock' => 10]);

        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSee($product->name);

        $inactive = Product::factory()->create(['status' => Product::STATUS_INACTIVE]);

        $this->get(route('products.show', $inactive))->assertNotFound();
    }
}
