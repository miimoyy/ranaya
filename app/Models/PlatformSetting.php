<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class PlatformSetting extends Model
{
    protected $fillable = [
        'key',
        'value',
    ];

    public static function getValue(string $key, mixed $default = null): mixed
    {
        $all = Cache::remember('platform_settings.all', 300, function (): array {
            return static::query()->pluck('value', 'key')->all();
        });

        return $all[$key] ?? $default;
    }

    public static function setValue(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value === null ? null : (string) $value],
        );

        Cache::forget('platform_settings.all');
    }

    public static function platformFeePercent(): float
    {
        return (float) static::getValue('platform_fee_percent', 0);
    }

    public static function shippingBaseFee(): int
    {
        return (int) static::getValue('shipping_base_fee', 8000);
    }

    public static function shippingPerKmFee(): int
    {
        return (int) static::getValue('shipping_per_km_fee', 2000);
    }
}
