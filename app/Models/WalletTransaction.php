<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletTransaction extends Model
{
    public const TYPE_ESCROW_HOLD = 'escrow_hold';

    public const TYPE_ESCROW_RELEASE = 'escrow_release';

    public const TYPE_PLATFORM_FEE = 'platform_fee';

    public const TYPE_WITHDRAW = 'withdraw';

    public const TYPE_REFUND_REVERSAL = 'refund_reversal';

    protected $fillable = [
        'business_id',
        'order_id',
        'type',
        'amount',
        'balance_after',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'balance_after' => 'decimal:2',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(BusinessProfile::class, 'business_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            self::TYPE_ESCROW_HOLD => 'Dana masuk escrow',
            self::TYPE_ESCROW_RELEASE => 'Dana dilepas ke saldo',
            self::TYPE_PLATFORM_FEE => 'Biaya platform',
            self::TYPE_WITHDRAW => 'Penarikan dana',
            self::TYPE_REFUND_REVERSAL => 'Pengembalian dana (refund)',
            default => $this->type,
        };
    }
}
