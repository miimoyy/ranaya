<?php

namespace Database\Factories;

use App\Models\BusinessProfile;
use App\Models\FinancialTransaction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FinancialTransaction>
 */
class FinancialTransactionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'business_id' => BusinessProfile::factory(),
            'type' => FinancialTransaction::TYPE_EXPENSE,
            'amount' => 50000,
            'description' => fake()->sentence(3),
            'date' => now()->toDateString(),
        ];
    }
}
