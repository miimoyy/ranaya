<?php

namespace App\Models;

use Database\Factories\BusinessProfileFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class BusinessProfile extends Model
{
    /** @use HasFactory<BusinessProfileFactory> */
    use HasFactory, SoftDeletes;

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
        'is_on_holiday',
        'holiday_note',
        'pending_profile_changes',
        'rating_avg',
        'reviews_count',
        'completed_orders_count',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'saran_harga_aktif' => 'boolean',
            'is_on_holiday' => 'boolean',
            'pending_profile_changes' => 'array',
            'target_margin' => 'integer',
            'rating_avg' => 'float',
            'reviews_count' => 'integer',
            'completed_orders_count' => 'integer',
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

    public function followers(): HasMany
    {
        return $this->hasMany(BusinessFollow::class, 'business_id');
    }

    public function vouchers(): HasMany
    {
        return $this->hasMany(Voucher::class, 'business_id')->latest();
    }

    public function bundles(): HasMany
    {
        return $this->hasMany(ProductBundle::class, 'business_id')->latest();
    }

    /**
     * SATU-SATUNYA sumber ulasan toko untuk semua permukaan (halaman produk,
     * profil publik, /peta, kartu homepage, filter katalog, halaman ulasan
     * UMKM): ulasan yang memang milik toko ini.
     *
     * Ulasan produk mengikuti pemilik produk SAAT INI, bukan
     * reviews.business_id. Alasannya: migrasi 2026_12_19_000002 memindah
     * produk aktif dari toko legacy (mis. "Kopi Cipaku") ke toko demo aktif
     * ("Kopi & Kue Cipaku") tanpa memindah reviews.business_id, sehingga
     * ulasan 5★ atas produk itu terhitung di halaman produk tetapi hilang
     * dari profil/peta/homepage. Ulasan tanpa produk (ulasan toko murni)
     * mengikuti business_id-nya. Dengan definisi ini setiap ulasan terhitung
     * tepat untuk satu toko.
     */
    public function storeReviewsQuery(): Builder
    {
        return Review::query()
            ->where(function ($query): void {
                $query->where(function ($productReviews): void {
                    $productReviews
                        ->whereNotNull('product_id')
                        ->whereIn('product_id', Product::withTrashed()
                            ->where('business_id', $this->id)
                            ->select('id'));
                })->orWhere(function ($storeReviews): void {
                    $storeReviews
                        ->whereNull('product_id')
                        ->where('business_id', $this->id);
                });
            });
    }

    /**
     * Subquery SQL rata-rata rating toko dengan definisi yang sama seperti
     * storeReviewsQuery(), berkorelasi ke business_profiles.id, untuk
     * filter katalog yang bekerja per baris toko.
     */
    public static function storeRatingAvgSubquery(): string
    {
        return '(SELECT AVG(r.rating) FROM reviews r WHERE '
            .'(r.product_id IS NOT NULL AND r.product_id IN (SELECT p.id FROM products p WHERE p.business_id = business_profiles.id)) '
            .'OR (r.product_id IS NULL AND r.business_id = business_profiles.id))';
    }

    public function averageRating(): ?float
    {
        $average = $this->storeReviewsQuery()->avg('rating');

        return $average === null ? null : round((float) $average, 1);
    }

    public function reviewsCount(): int
    {
        return $this->storeReviewsQuery()->count();
    }

    public function syncCachedMetrics(): void
    {
        $avg = $this->storeReviewsQuery()->avg('rating');
        $count = $this->storeReviewsQuery()->count();
        $completed = $this->orderParts()->where('status', Order::STATUS_COMPLETED)->count();

        $this->update([
            'rating_avg' => $avg === null ? 0 : round((float) $avg, 2),
            'reviews_count' => $count,
            'completed_orders_count' => $completed,
        ]);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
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
