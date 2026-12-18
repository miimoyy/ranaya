<?php

namespace Database\Factories;

use App\Models\BusinessProfile;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderItem>
 */
class OrderItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'business_id' => BusinessProfile::factory(),
            'product_id' => Product::factory(),
            'name' => fake()->words(3, true),
            'quantity' => 1,
            'price' => 100000,
            'subtotal' => 100000,
        ];
    }
}
