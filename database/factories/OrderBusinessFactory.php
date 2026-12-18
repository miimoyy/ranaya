<?php

namespace Database\Factories;

use App\Models\BusinessProfile;
use App\Models\Order;
use App\Models\OrderBusiness;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderBusiness>
 */
class OrderBusinessFactory extends Factory
{
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'business_id' => BusinessProfile::factory(),
            'status' => Order::STATUS_PENDING,
            'payment_status' => OrderBusiness::PAYMENT_UNPAID,
            'shipping_fee' => 0,
        ];
    }
}
