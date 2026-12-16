<?php

namespace App\Models;

use Database\Factories\BusinessProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BusinessProfile extends Model
{
    /** @use HasFactory<BusinessProfileFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = [
        'user_id',
        'category_id',
        'name',
        'slug',
        'description',
        'address',
        'city',
        'phone',
        'photo',
        'payment_provider',
        'payment_account_number',
        'payment_account_holder',
        'payment_qris_image',
        'latitude',
        'longitude',
        'status',
        'rejection_reason',
        'suspension_reason',
        'suspended_at',
        'saran_harga_aktif',
        'target_margin',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'saran_harga_aktif' => 'boolean',
            'target_margin' => 'integer',
            'latitude' => 'float',
            'longitude' => 'float',
            'approved_at' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'business_id');
    }

    public function offers(): HasMany
    {
        return $this->hasMany(DemandOffer::class, 'business_id');
    }

    public function orderParts(): HasMany
    {
        return $this->hasMany(OrderBusiness::class, 'business_id');
    }

    public function financialTransactions(): HasMany
    {
        return $this->hasMany(FinancialTransaction::class, 'business_id');
    }

    public function sanctions(): HasMany
    {
        return $this->hasMany(BusinessSanction::class, 'business_id')->latest();
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class, 'business_id')->latest();
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'business_id')->latest();
    }

    public function averageRating(): ?float
    {
        $average = $this->reviews()->avg('rating');

        return $average === null ? null : round((float) $average, 1);
    }

    public function reviewsCount(): int
    {
        return $this->reviews()->count();
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isSuspended(): bool
    {
        return $this->status === self::STATUS_SUSPENDED;
    }

    public function canSell(): bool
    {
        return $this->isApproved();
    }

    public function hasPaymentDetails(): bool
    {
        return filled($this->payment_provider)
            || filled($this->payment_account_number)
            || filled($this->payment_qris_image);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_APPROVED => 'Terverifikasi',
            self::STATUS_REJECTED => 'Ditolak',
            self::STATUS_SUSPENDED => 'Ditangguhkan',
            default => 'Menunggu verifikasi',
        };
    }
}
