<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\UserAddress;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserAddress>
 */
class UserAddressFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'label' => 'Rumah',
            'recipient_name' => fake()->name(),
            'phone' => '081234567890',
            'address' => fake()->streetAddress(),
            'city' => 'Bogor',
            'latitude' => -6.595038,
            'longitude' => 106.816635,
            'is_default' => true,
        ];
    }
}
