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

    public const PAYMENT_UNPAID = 'unpaid';

    public const PAYMENT_WAITING = 'waiting_verification';

    public const PAYMENT_PAID = 'paid';

    public const PAYMENT_REJECTED = 'rejected';

    protected $fillable = [
        'order_id',
        'business_id',
        'status',
        'payment_status',
        'payment_proof',
        'shipping_fee',
    ];

    protected function casts(): array
    {
        return [
            'shipping_fee' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(BusinessProfile::class, 'business_id');
    }

    public function productSubtotal(): float
    {
        return (float) OrderItem::query()
            ->where('order_id', $this->order_id)
            ->where('business_id', $this->business_id)
            ->sum('subtotal');
    }

    public function subtotal(): float
    {
        return $this->productSubtotal() + (float) $this->shipping_fee;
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

    public function paymentStatusLabel(): string
    {
        return match ($this->payment_status) {
            self::PAYMENT_WAITING => 'Menunggu verifikasi UMKM',
            self::PAYMENT_PAID => 'Sudah dibayar',
            self::PAYMENT_REJECTED => 'Bukti ditolak — unggah ulang',
            default => 'Belum dibayar',
        };
    }

    public function paymentStatusColor(): string
    {
        return match ($this->payment_status) {
            self::PAYMENT_PAID => 'forest',
            self::PAYMENT_REJECTED => 'red',
            default => 'amber',
        };
    }
}
