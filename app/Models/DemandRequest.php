<?php

namespace App\Models;

use Database\Factories\DemandRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DemandRequest extends Model
{
    /** @use HasFactory<DemandRequestFactory> */
    use HasFactory;

    public const STATUS_OPEN = 'open';

    public const STATUS_SELECTED = 'selected';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'user_id',
        'category_id',
        'title',
        'description',
        'items',
        'quantity',
        'max_budget',
        'deadline',
        'city',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'max_budget' => 'decimal:2',
            'deadline' => 'date',
            'quantity' => 'integer',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(DemandOffer::class);
    }

    public function acceptedOffer(): HasOne
    {
        return $this->hasOne(DemandOffer::class)->where('status', DemandOffer::STATUS_ACCEPTED);
    }

    public function order(): HasOne
    {
        return $this->hasOne(Order::class);
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN && ! $this->isPastDeadline();
    }

    public function isPastDeadline(): bool
    {
        return $this->deadline !== null && $this->deadline->lt(today());
    }

    public static function closeExpired(): int
    {
        return static::query()
            ->where('status', self::STATUS_OPEN)
            ->whereDate('deadline', '<', today()->toDateString())
            ->update(['status' => self::STATUS_CANCELLED]);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_SELECTED => 'Penawaran dipilih',
            self::STATUS_COMPLETED => 'Selesai',
            self::STATUS_CANCELLED => 'Dibatalkan',
            default => 'Terbuka',
        };
    }
}
