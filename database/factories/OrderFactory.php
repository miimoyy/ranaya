<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'code' => 'RNY-'.now()->format('ymd').'-'.Str::upper(Str::random(4)),
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'transfer',
            'payment_status' => Order::PAYMENT_UNPAID,
            'delivery_method' => 'pickup',
            'total' => 100000,
        ];
    }
}
