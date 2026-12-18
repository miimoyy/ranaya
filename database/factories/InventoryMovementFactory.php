<?php

namespace Database\Factories;

use App\Models\BusinessProfile;
use App\Models\InventoryMovement;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InventoryMovement>
 */
class InventoryMovementFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'business_id' => BusinessProfile::factory(),
            'type' => InventoryMovement::TYPE_IN,
            'quantity' => 5,
            'note' => 'Stok awal',
        ];
    }
}
