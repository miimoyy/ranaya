<?php

namespace App\Models;

use Database\Factories\OrderBusinessFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderBusiness extends Model
{
    /** @use HasFactory<OrderBusinessFactory> */
    use HasFactory;

    protected $fillable = [
        'order_id',
        'business_id',
        'status',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(BusinessProfile::class, 'business_id');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            Order::STATUS_PROCESSING => 'Diproses',
            Order::STATUS_SHIPPED => 'Dikirim',
            Order::STATUS_COMPLETED => 'Selesai',
            Order::STATUS_CANCELLED => 'Dibatalkan',
            default => 'Menunggu',
        };
    }
}
