<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductBundle extends Model
{
    protected $fillable = [
        'business_id',
        'partner_business_id',
        'name',
        'slug',
        'description',
        'bundle_price',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'bundle_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(BusinessProfile::class, 'business_id');
    }

    public function partnerBusiness(): BelongsTo
    {
        return $this->belongsTo(BusinessProfile::class, 'partner_business_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProductBundleItem::class);
    }

    public function normalPrice(): float
    {
        return (float) $this->items->sum(fn (ProductBundleItem $item): float => (float) ($item->product?->price ?? 0) * $item->quantity);
    }

    public function hasAllItemsApproved(): bool
    {
        $this->loadMissing('items.product');

        if ($this->items->isEmpty()) {
            return false;
        }

        return $this->items->every(
            fn (ProductBundleItem $item): bool => $item->product !== null
                && $item->product->isActive()
                && $item->approval_status === ProductBundleItem::APPROVAL_APPROVED,
        );
    }
}
