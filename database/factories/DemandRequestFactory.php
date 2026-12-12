<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\DemandRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DemandRequest>
 */
class DemandRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'category_id' => Category::factory(),
            'title' => 'Permintaan '.fake()->words(4, true),
            'description' => fake()->paragraph(),
            'quantity' => fake()->numberBetween(10, 200),
            'max_budget' => fake()->numberBetween(1, 20) * 1000000,
            'deadline' => now()->addDays(14),
            'city' => 'Bogor',
            'status' => DemandRequest::STATUS_OPEN,
        ];
    }
}
