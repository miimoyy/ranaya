<?php

namespace Database\Factories;

use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BusinessProfile>
 */
class BusinessProfileFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'user_id' => User::factory()->umkm(),
            'category_id' => Category::factory(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numerify('###'),
            'description' => fake()->sentence(12),
            'address' => fake()->streetAddress(),
            'city' => 'Bogor',
            'phone' => '0812'.fake()->numerify('########'),
            'status' => BusinessProfile::STATUS_APPROVED,
            'saran_harga_aktif' => true,
            'target_margin' => 30,
            'approved_at' => now(),
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => BusinessProfile::STATUS_PENDING,
            'approved_at' => null,
        ]);
    }
}
