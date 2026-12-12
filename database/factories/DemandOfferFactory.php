<?php

namespace Database\Factories;

use App\Models\BusinessProfile;
use App\Models\DemandOffer;
use App\Models\DemandRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DemandOffer>
 */
class DemandOfferFactory extends Factory
{
    public function definition(): array
    {
        return [
            'demand_request_id' => DemandRequest::factory(),
            'business_id' => BusinessProfile::factory(),
            'price' => fake()->numberBetween(1, 15) * 1000000,
            'estimated_days' => fake()->numberBetween(3, 14),
            'notes' => fake()->sentence(),
            'status' => DemandOffer::STATUS_OFFERED,
        ];
    }
}
