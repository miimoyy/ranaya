<?php

namespace Database\Factories;

use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        $price = fake()->numberBetween(20, 200) * 1000;

        return [
            'business_id' => BusinessProfile::factory(),
            'category_id' => Category::factory(),
            'name' => fake()->unique()->words(3, true),
            'description' => fake()->paragraph(),
            'cost_price' => (int) ($price * 0.7),
            'price' => $price,
            'stock' => fake()->numberBetween(5, 50),
            'status' => Product::STATUS_ACTIVE,
        ];
    }
}
