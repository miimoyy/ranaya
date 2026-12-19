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

    public const ESCROW_NONE = 'none';

    public const ESCROW_HELD = 'held';

    public const ESCROW_RELEASED = 'released';

    public const ESCROW_REFUNDED = 'refunded';

    public const TRACKING_PACKED = 'packed';

    public const TRACKING_PICKED_UP = 'picked_up';

    public const TRACKING_IN_TRANSIT = 'in_transit';

    public const TRACKING_NEAR_DESTINATION = 'near_destination';

    public const TRACKING_ARRIVED = 'arrived';

    public const TRACKING_STAGES = [
        self::TRACKING_PACKED => 'Pesanan dikemas',
        self::TRACKING_PICKED_UP => 'Kurir mengambil paket',
        self::TRACKING_IN_TRANSIT => 'Dalam perjalanan menuju tujuan',
        self::TRACKING_NEAR_DESTINATION => 'Kurir mendekati lokasi Anda',
        self::TRACKING_ARRIVED => 'Tiba di alamat tujuan',
    ];

    protected $fillable = [
        'order_id',
        'business_id',
        'status',
        'payment_status',
        'paid_via_simulation',
        'payment_proof',
        'payment_provider',
        'payment_account_number',
        'payment_account_holder',
        'payment_qris_image',
        'shipping_fee',
        'courier_name',
        'tracking_number',
        'delivery_notes',
        'shipped_at',
        'tracking_stage',
        'tracking_location',
        'tracking_history',
        'tracking_updated_at',
        'buyer_confirmed_at',
        'auto_complete_at',
        'platform_fee',
        'platform_fee_percent',
        'seller_net_amount',
        'escrow_status',
        'refund_due',
        'refund_status',
        'refunded_amount',
        'refunded_at',
        'refunded_by',
        'refund_reference',
        'expired_at',
    ];

    protected function casts(): array
    {
        return [
            'shipping_fee' => 'integer',
            'paid_via_simulation' => 'boolean',
            'platform_fee' => 'decimal:2',
            'platform_fee_percent' => 'float',
            'seller_net_amount' => 'decimal:2',
            'refund_due' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'refunded_at' => 'datetime',
            'expired_at' => 'datetime',
            'shipped_at' => 'datetime',
            'tracking_history' => 'array',
            'tracking_updated_at' => 'datetime',
            'buyer_confirmed_at' => 'datetime',
            'auto_complete_at' => 'datetime',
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

    /**
     * Apakah bagian ini dibayar via simulasi gateway (bukan dana nyata).
     * Kolom paid_via_simulation adalah sumber kebenaran; fallback untuk data
     * lama: pesanan simulasi tanpa bukti transfer nyata.
     */
    public function isSimulationPaid(): bool
    {
        if ($this->payment_status !== self::PAYMENT_PAID) {
            return false;
        }

        if ((bool) $this->paid_via_simulation) {
            return true;
        }

        $order = $this->relationLoaded('order') ? $this->order : $this->order()->first();

        return (bool) ($order?->isSandbox()) && empty($this->payment_proof);
    }

    public function paymentStatusLabel(): string
    {
        return match ($this->payment_status) {
            self::PAYMENT_WAITING, self::PAYMENT_REJECTED => 'Belum dibayar — bayar via simulasi gateway',
            self::PAYMENT_PAID => 'Sudah dibayar',
            default => 'Belum dibayar',
        };
    }

    /**
     * FR-40: label badge pembayaran per bagian yang sadar metode bayar.
     * Pesanan COD tidak pernah "menunggu pembayaran simulasi" — tunai
     * diterima UMKM saat serah terima, lalu dikonfirmasi UMKM.
     */
    public function paymentBadgeLabel(Order $order): string
    {
        if ($this->status === Order::STATUS_CANCELLED) {
            return 'Dibatalkan';
        }

        if ($order->payment_method === 'cod') {
            if ($this->payment_status === self::PAYMENT_PAID) {
                return 'Tunai diterima UMKM';
            }

            return $this->status === Order::STATUS_COMPLETED
                ? 'COD — menunggu konfirmasi tunai diterima'
                : 'COD — dibayar tunai saat serah terima';
        }

        return $this->payment_status === self::PAYMENT_PAID
            ? 'Sudah dibayar'
            : 'Belum dibayar — menunggu pembayaran simulasi customer';
    }

    public function paymentStatusColor(): string
    {
        return match ($this->payment_status) {
            self::PAYMENT_PAID => 'forest',
            self::PAYMENT_REJECTED => 'red',
            default => 'amber',
        };
    }

    public function trackingStageLabel(?string $stage = null): string
    {
        $key = $stage ?? $this->tracking_stage;

        if (! $key) {
            return match ($this->status) {
                Order::STATUS_COMPLETED => 'Tiba & selesai diterima',
                Order::STATUS_SHIPPED => 'Sedang dalam pengantaran',
                Order::STATUS_PROCESSING => 'Sedang dikemas UMKM',
                Order::STATUS_CANCELLED => 'Dibatalkan',
                default => 'Menunggu konfirmasi toko',
            };
        }

        return self::TRACKING_STAGES[$key] ?? ucfirst(str_replace('_', ' ', $key));
    }

    public function trackingProgressIndex(): int
    {
        if ($this->status === Order::STATUS_COMPLETED) {
            return 4;
        }

        return match ($this->tracking_stage) {
            self::TRACKING_ARRIVED => 4,
            self::TRACKING_NEAR_DESTINATION => 3,
            self::TRACKING_IN_TRANSIT => 2,
            self::TRACKING_PICKED_UP => 1,
            self::TRACKING_PACKED => 0,
            default => $this->status === Order::STATUS_SHIPPED ? 2 : ($this->status === Order::STATUS_PROCESSING ? 0 : -1),
        };
    }

    public function escrowStatusLabel(): string
    {
        return match ($this->escrow_status) {
            self::ESCROW_REFUNDED => 'Dikembalikan (Refund)',
            default => 'Langsung ke UMKM',
        };
    }
}
