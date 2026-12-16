<?php

namespace App\Models;

use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_SHIPPED = 'shipped';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const SOURCE_CATALOG = 'catalog';

    public const SOURCE_DEMAND = 'demand';

    protected $fillable = [
        'user_id',
        'demand_request_id',
        'demand_offer_id',
        'code',
        'source',
        'status',
        'payment_method',
        'payment_status',
        'payment_proof',
        'delivery_method',
        'shipping_address',
        'total',
        'deadline',
        'notes',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'total' => 'decimal:2',
            'deadline' => 'date',
            'completed_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function orderBusinesses(): HasMany
    {
        return $this->hasMany(OrderBusiness::class);
    }

    public function demandRequest(): BelongsTo
    {
        return $this->belongsTo(DemandRequest::class);
    }

    public function demandOffer(): BelongsTo
    {
        return $this->belongsTo(DemandOffer::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PROCESSING => 'Diproses',
            self::STATUS_SHIPPED => 'Dikirim',
            self::STATUS_COMPLETED => 'Selesai',
            self::STATUS_CANCELLED => 'Dibatalkan',
            default => 'Menunggu',
        };
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            self::STATUS_PROCESSING => 'amber',
            self::STATUS_SHIPPED => 'sage',
            self::STATUS_COMPLETED => 'forest',
            self::STATUS_CANCELLED => 'red',
            default => 'neutral',
        };
    }

    public function paymentLabel(): string
    {
        return $this->payment_method === 'cod' ? 'COD' : 'Transfer manual';
    }

    public function deliveryLabel(): string
    {
        return $this->delivery_method === 'pickup' ? 'Ambil sendiri' : 'Diantar UMKM';
    }

    public function isPaid(): bool
    {
        return $this->payment_status === 'paid';
    }

    public function paymentStatusLabel(): string
    {
        return match ($this->payment_status) {
            'paid' => 'Lunas',
            'waiting_verification' => 'Menunggu verifikasi',
            default => 'Belum dibayar',
        };
    }

    public function paymentStatusColor(): string
    {
        return match ($this->payment_status) {
            'paid' => 'forest',
            default => 'amber',
        };
    }

    public function totalInRupiah(): string
    {
        return 'Rp '.number_format((float) $this->total, 0, ',', '.');
    }
}
