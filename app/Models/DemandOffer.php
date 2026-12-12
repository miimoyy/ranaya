<?php

namespace App\Models;

use Database\Factories\DemandOfferFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DemandOffer extends Model
{
    /** @use HasFactory<DemandOfferFactory> */
    use HasFactory;

    public const STATUS_OFFERED = 'offered';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'demand_request_id',
        'business_id',
        'price',
        'estimated_days',
        'notes',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'estimated_days' => 'integer',
        ];
    }

    public function demandRequest(): BelongsTo
    {
        return $this->belongsTo(DemandRequest::class);
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(BusinessProfile::class, 'business_id');
    }

    public function priceInRupiah(): string
    {
        return 'Rp '.number_format((float) $this->price, 0, ',', '.');
    }
}
