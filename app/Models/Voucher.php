<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Voucher extends Model
{
    use HasFactory;

    public const TYPE_FIXED = 'fixed';

    public const TYPE_PERCENT = 'percent';

    public const TYPE_FREE_SHIPPING = 'free_shipping';

    protected $fillable = [
        'business_id',
        'is_event',
        'code',
        'name',
        'event_title',
        'event_tagline',
        'event_badge',
        'type',
        'value',
        'min_order',
        'max_discount',
        'usage_limit',
        'per_user_limit',
        'used_count',
        'starts_at',
        'ends_at',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_event' => 'boolean',
            'value' => 'decimal:2',
            'min_order' => 'decimal:2',
            'max_discount' => 'decimal:2',
            'usage_limit' => 'integer',
            'per_user_limit' => 'integer',
            'used_count' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(BusinessProfile::class, 'business_id');
    }

    public function participatingBusinesses(): BelongsToMany
    {
        return $this->belongsToMany(BusinessProfile::class, 'event_voucher_participants', 'voucher_id', 'business_id')
            ->withTimestamps();
    }

    public function isEligibleForBusiness(int $businessId): bool
    {
        if ($this->business_id !== null) {
            return $this->business_id === $businessId;
        }

        if (! $this->is_event) {
            return true;
        }

        $participantIds = $this->participatingBusinesses()->pluck('business_profiles.id')->all();

        if ($participantIds === []) {
            return false;
        }

        return in_array($businessId, $participantIds, true);
    }

    public function hasReachedUserLimit(int $userId): bool
    {
        if ($this->per_user_limit === null) {
            return false;
        }

        $usedByUser = Order::query()
            ->where('user_id', $userId)
            ->where('voucher_id', $this->id)
            ->where('status', '!=', Order::STATUS_CANCELLED)
            ->count();

        return $usedByUser >= $this->per_user_limit;
    }

    public function isAvailable(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->starts_at !== null && $this->starts_at->isFuture()) {
            return false;
        }

        if ($this->ends_at !== null && $this->ends_at->isPast()) {
            return false;
        }

        if ($this->usage_limit !== null && $this->used_count >= $this->usage_limit) {
            return false;
        }

        return true;
    }

    public function isValidForSubtotal(float $subtotal): bool
    {
        return $this->isAvailable() && $subtotal >= (float) $this->min_order;
    }

    public function calculateDiscount(float $subtotal, float $shippingTotal = 0.0): float
    {
        if (! $this->isValidForSubtotal($subtotal)) {
            return 0.0;
        }

        return $this->discountAmountFor($subtotal, $shippingTotal);
    }

    public function discountAmountFor(float $subtotal, float $shippingTotal = 0.0): float
    {
        if ($this->type === self::TYPE_FREE_SHIPPING) {
            if ($shippingTotal <= 0) {
                return 0.0;
            }

            $cap = (float) $this->value > 0 ? (float) $this->value : $shippingTotal;

            return round(min($cap, $shippingTotal), 0);
        }

        if ($this->type === self::TYPE_PERCENT) {
            $discount = $subtotal * ((float) $this->value / 100);

            if ($this->max_discount !== null) {
                $discount = min($discount, (float) $this->max_discount);
            }

            return round(min($discount, $subtotal), 0);
        }

        return round(min((float) $this->value, $subtotal), 0);
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            self::TYPE_FREE_SHIPPING => 'Gratis Ongkir',
            self::TYPE_PERCENT => 'Diskon Persentase',
            default => 'Potongan Nominal',
        };
    }

    public function benefitLabel(): string
    {
        return match ($this->type) {
            self::TYPE_FREE_SHIPPING => (float) $this->value > 0
                ? 'Gratis Ongkir s.d. '.rupiah($this->value)
                : 'Gratis Ongkir Penuh',
            self::TYPE_PERCENT => 'Diskon '.(int) $this->value.'%'
                .($this->max_discount ? ' maks. '.rupiah($this->max_discount) : ''),
            default => 'Potongan '.rupiah($this->value),
        };
    }
}
