<?php

namespace Database\Factories;

use App\Models\Voucher;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Voucher>
 */
class VoucherFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => 'RNY'.Str::upper(Str::random(5)),
            'name' => 'Promo RANAYA',
            'type' => Voucher::TYPE_FIXED,
            'value' => 10000,
            'min_order' => 50000,
            'is_active' => true,
        ];
    }
}
