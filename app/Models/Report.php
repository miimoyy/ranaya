<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Report extends Model
{
    public const REASON_FRAUD = 'penipuan';

    public const REASON_NOT_AS_DESCRIBED = 'produk_tidak_sesuai';

    public const REASON_UNTRUSTWORTHY = 'tidak_amanah';

    public const REASON_POOR_QUALITY = 'kualitas_buruk';

    public const REASON_OTHER = 'lain_lain';

    public const STATUS_NEW = 'baru';

    public const STATUS_PROCESSING = 'diproses';

    public const STATUS_ACTIONED = 'ditindak';

    public const STATUS_REJECTED = 'ditolak';

    protected $fillable = [
        'user_id',
        'business_id',
        'order_id',
        'reason',
        'description',
        'status',
        'admin_note',
        'resolved_by',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(BusinessProfile::class, 'business_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_NEW, self::STATUS_PROCESSING]);
    }

    public static function reasonLabels(): array
    {
        return [
            self::REASON_FRAUD => 'Penipuan',
            self::REASON_NOT_AS_DESCRIBED => 'Produk tidak sesuai',
            self::REASON_UNTRUSTWORTHY => 'Tidak amanah',
            self::REASON_POOR_QUALITY => 'Kualitas buruk',
            self::REASON_OTHER => 'Lainnya',
        ];
    }

    public static function statusLabels(): array
    {
        return [
            self::STATUS_NEW => 'Baru',
            self::STATUS_PROCESSING => 'Diproses',
            self::STATUS_ACTIONED => 'Ditindak',
            self::STATUS_REJECTED => 'Ditolak',
        ];
    }

    public function reasonLabel(): string
    {
        return self::reasonLabels()[$this->reason] ?? ucfirst($this->reason);
    }

    public function statusLabel(): string
    {
        return self::statusLabels()[$this->status] ?? ucfirst($this->status);
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            self::STATUS_PROCESSING => 'amber',
            self::STATUS_ACTIONED => 'forest',
            self::STATUS_REJECTED => 'red',
            default => 'neutral',
        };
    }

    public function isClosed(): bool
    {
        return in_array($this->status, [self::STATUS_ACTIONED, self::STATUS_REJECTED], true);
    }
}
