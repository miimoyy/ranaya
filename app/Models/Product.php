<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, SoftDeletes;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    protected $fillable = [
        'business_id',
        'category_id',
        'name',
        'description',
        'cost_price',
        'price',
        'compare_at_price',
        'stock',
        'status',
        'is_preorder',
        'preorder_days',
        'moderation_reason',
        'rating_avg',
        'sold_count',
    ];

    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:2',
            'price' => 'decimal:2',
            'compare_at_price' => 'decimal:2',
            'stock' => 'integer',
            'is_preorder' => 'boolean',
            'preorder_days' => 'integer',
            'rating_avg' => 'float',
            'sold_count' => 'integer',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(BusinessProfile::class, 'business_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    public function primaryImage(): HasOne
    {
        return $this->hasOne(ProductImage::class)->orderBy('sort_order');
    }

    public function inventoryMovements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function activeVariants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->where('is_active', true);
    }

    public function wishlists(): HasMany
    {
        return $this->hasMany(Wishlist::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class)->latest();
    }

    /**
     * Sinkronkan rating_avg produk hanya dari ulasan produk ini sendiri.
     * Produk tanpa ulasan produk mendapat 0 (ditampilkan "Belum ada ulasan"),
     * bukan rating toko.
     */
    public function syncCachedRating(): void
    {
        $avg = Review::query()->where('product_id', $this->id)->avg('rating');

        $this->update([
            'rating_avg' => $avg === null ? 0 : round((float) $avg, 2),
        ]);
    }

    /**
     * Rating produk dari ulasan produk ini sendiri, dihitung langsung dari
     * tabel reviews (sumber yang sama dengan halaman produk) agar kartu
     * katalog/homepage tidak menampilkan cache rating_avg yang basi.
     * Memakai atribut withAvg bila sudah dimuat query.
     */
    public function averageRating(): ?float
    {
        if (isset($this->attributes['reviews_avg_rating'])) {
            $avg = $this->attributes['reviews_avg_rating'];

            return $avg === null ? null : round((float) $avg, 2);
        }

        $avg = $this->reviews()->avg('rating');

        return $avg === null ? null : round((float) $avg, 2);
    }

    /**
     * Jumlah ulasan produk ini (memakai atribut withCount bila sudah dimuat).
     */
    public function productReviewsCount(): int
    {
        if (isset($this->attributes['reviews_count'])) {
            return (int) $this->attributes['reviews_count'];
        }

        return $this->reviews()->count();
    }

    public function totalStock(): int
    {
        $activeVariants = $this->relationLoaded('variants')
            ? $this->variants->where('is_active', true)
            : $this->activeVariants()->get();

        if ($activeVariants->isNotEmpty()) {
            return (int) $activeVariants->sum('stock');
        }

        return (int) $this->stock;
    }

    public function discountPercent(): ?int
    {
        if ($this->compare_at_price === null || (float) $this->compare_at_price <= (float) $this->price) {
            return null;
        }

        return (int) round((((float) $this->compare_at_price - (float) $this->price) / (float) $this->compare_at_price) * 100);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isLowStock(): bool
    {
        return $this->stock <= 5;
    }

    public function priceInRupiah(): string
    {
        return 'Rp '.number_format((float) $this->price, 0, ',', '.');
    }
}
