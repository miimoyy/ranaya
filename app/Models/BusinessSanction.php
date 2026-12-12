<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessSanction extends Model
{
    public const TYPE_WARNING = 'warning';

    public const TYPE_SUSPEND = 'suspend';

    public const TYPE_UNSUSPEND = 'unsuspend';

    protected $fillable = [
        'business_id',
        'admin_id',
        'report_id',
        'type',
        'reason',
    ];

    public function business(): BelongsTo
    {
        return $this->belongsTo(BusinessProfile::class, 'business_id');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            self::TYPE_SUSPEND => 'Penangguhan',
            self::TYPE_UNSUSPEND => 'Pemulihan',
            default => 'Peringatan',
        };
    }
}
