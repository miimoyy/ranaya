<?php

namespace App\Models;

use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory, SoftDeletes;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_SHIPPED = 'shipped';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const SOURCE_CATALOG = 'catalog';

    public const SOURCE_DEMAND = 'demand';

    public const PAYMENT_UNPAID = 'unpaid';

    public const PAYMENT_WAITING = 'waiting_verification';

    public const PAYMENT_PARTIAL = 'partial';

    public const PAYMENT_PAID = 'paid';

    public const REFUND_NONE = 'none';

    public const REFUND_PENDING = 'pending';

    public const REFUND_REFUNDED = 'refunded';

    protected $fillable = [
        'user_id',
        'demand_request_id',
        'demand_offer_id',
        'voucher_id',
        'voucher_code',
        'discount_amount',
        'code',
        'source',
        'status',
        'payment_method',
        'is_sandbox',
        'payment_status',
        'payment_deadline_at',
        'payment_proof',
        'sandbox_channel',
        'sandbox_reference',
        'paid_at',
        'delivery_method',
        'shipping_address',
        'total',
        'platform_fee_total',
        'refund_due',
        'refund_status',
        'refunded_at',
        'refunded_by',
        'refund_reference',
        'deadline',
        'notes',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'total' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'platform_fee_total' => 'decimal:2',
            'refund_due' => 'decimal:2',
            'is_sandbox' => 'boolean',
            'deadline' => 'date',
            'payment_deadline_at' => 'datetime',
            'paid_at' => 'datetime',
            'refunded_at' => 'datetime',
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

    public function disputes(): HasMany
    {
        return $this->hasMany(OrderDispute::class);
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    public function refundedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by');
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

    public function isSandbox(): bool
    {
        return (bool) $this->is_sandbox || $this->payment_method === 'sandbox';
    }

    public function paymentLabel(): string
    {
        return match ($this->payment_method) {
            'cod' => 'COD',
            'sandbox' => 'RANAYA Pay (Simulasi Gateway — Demo)',
            default => 'Transfer manual',
        };
    }

    public function deliveryLabel(): string
    {
        return $this->delivery_method === 'pickup' ? 'Ambil sendiri' : 'Diantar UMKM';
    }

    public function isPaid(): bool
    {
        return $this->payment_status === self::PAYMENT_PAID;
    }

    public function isFullyPaid(): bool
    {
        $parts = $this->relationLoaded('orderBusinesses')
            ? $this->orderBusinesses
            : $this->orderBusinesses()->get();

        $activeParts = $parts->reject(fn (OrderBusiness $part): bool => $part->status === self::STATUS_CANCELLED);

        return $activeParts->isNotEmpty()
            && $activeParts->every(fn (OrderBusiness $part): bool => $part->payment_status === OrderBusiness::PAYMENT_PAID);
    }

    public function isPaymentDeadlinePassed(): bool
    {
        return in_array($this->payment_method, ['transfer', 'sandbox'], true)
            && $this->payment_deadline_at !== null
            && $this->payment_deadline_at->isPast();
    }

    public function canBeCancelledByBuyer(): bool
    {
        if (in_array($this->status, [self::STATUS_CANCELLED, self::STATUS_COMPLETED], true)) {
            return false;
        }

        $parts = $this->relationLoaded('orderBusinesses')
            ? $this->orderBusinesses
            : $this->orderBusinesses()->get();

        if ($parts->isEmpty() || ! $parts->every(fn (OrderBusiness $part): bool => $part->status === self::STATUS_PENDING)) {
            return false;
        }

        if ($this->payment_method === 'cod') {
            return true;
        }

        return $parts->every(fn (OrderBusiness $part): bool => in_array($part->payment_status, [
            OrderBusiness::PAYMENT_UNPAID,
            OrderBusiness::PAYMENT_REJECTED,
        ], true));
    }

    public function shippingTotal(): float
    {
        $parts = $this->relationLoaded('orderBusinesses')
            ? $this->orderBusinesses
            : $this->orderBusinesses()->get();

        $activeParts = $parts->reject(fn (OrderBusiness $part): bool => $part->status === self::STATUS_CANCELLED);

        return (float) $activeParts->sum('shipping_fee');
    }

    public function discountForPart(OrderBusiness $part): float
    {
        $totalDiscount = (float) $this->discount_amount;

        if ($totalDiscount <= 0 || $part->status === self::STATUS_CANCELLED) {
            return 0.0;
        }

        $parts = $this->relationLoaded('orderBusinesses')
            ? $this->orderBusinesses
            : $this->orderBusinesses()->get();

        $activeParts = $parts->reject(fn (OrderBusiness $p): bool => $p->status === self::STATUS_CANCELLED)->values();

        if ($activeParts->isEmpty()) {
            return 0.0;
        }

        if ($activeParts->count() === 1) {
            $onlyPart = $activeParts->first();
            if ($onlyPart->id !== $part->id) {
                return 0.0;
            }

            $voucher = $this->relationLoaded('voucher') ? $this->voucher : $this->voucher()->first();
            if ($voucher && ! $voucher->isEligibleForBusiness((int) $part->business_id)) {
                return 0.0;
            }

            return $totalDiscount;
        }

        $voucher = $this->relationLoaded('voucher') ? $this->voucher : $this->voucher()->first();

        if ($voucher?->business_id !== null) {
            return $voucher->business_id === $part->business_id ? $totalDiscount : 0.0;
        }

        $eligibleParts = $voucher?->is_event
            ? $activeParts->filter(fn (OrderBusiness $p): bool => $voucher->isEligibleForBusiness((int) $p->business_id))->values()
            : $activeParts;

        if (! $eligibleParts->contains('id', $part->id)) {
            return 0.0;
        }

        $items = $this->relationLoaded('items') ? $this->items : $this->items()->get();
        $isFreeShipping = $voucher?->type === Voucher::TYPE_FREE_SHIPPING;

        $baseFor = function (OrderBusiness $p) use ($items, $isFreeShipping): float {
            if ($isFreeShipping) {
                return (float) $p->shipping_fee;
            }

            return (float) $items->where('business_id', $p->business_id)->sum('subtotal') + (float) $p->shipping_fee;
        };

        $eligibleGrossTotal = (float) $eligibleParts->sum($baseFor);

        if ($eligibleGrossTotal <= 0) {
            return 0.0;
        }

        // Sisa pembulatan dibebankan ke bagian eligible terakhir (urutan id
        // bagian) agar jumlah diskon per bagian persis sama dengan total
        // diskon pesanan — alokasi yang sama dengan OrderService.
        $eligibleOrdered = $eligibleParts->sortBy('id')->values();
        $allocated = 0.0;
        $allocations = [];

        foreach ($eligibleOrdered as $index => $eligiblePart) {
            if ($index === $eligibleOrdered->count() - 1) {
                $allocations[$eligiblePart->id] = round($totalDiscount - $allocated, 0);
            } else {
                $allocations[$eligiblePart->id] = round($totalDiscount * ($baseFor($eligiblePart) / $eligibleGrossTotal), 0);
                $allocated += $allocations[$eligiblePart->id];
            }
        }

        $lastPart = $eligibleOrdered->last();
        if ($lastPart !== null && $allocations[$lastPart->id] < 0) {
            $excess = round(-$allocations[$lastPart->id], 0);
            $allocations[$lastPart->id] = 0.0;

            $largestId = null;
            foreach ($allocations as $partId => $amount) {
                if ($partId !== $lastPart->id && ($largestId === null || $amount > $allocations[$largestId])) {
                    $largestId = $partId;
                }
            }

            if ($largestId !== null) {
                $allocations[$largestId] = round(max(0.0, $allocations[$largestId] - $excess), 0);
            }
        }

        return (float) ($allocations[$part->id] ?? 0.0);
    }

    public function payableSubtotalForPart(OrderBusiness $part): float
    {
        if ($part->status === self::STATUS_CANCELLED) {
            return 0.0;
        }

        $items = $this->relationLoaded('items') ? $this->items : $this->items()->get();
        $partItems = (float) $items->where('business_id', $part->business_id)->sum('subtotal');
        $partGross = $partItems + (float) $part->shipping_fee;

        return max(0.0, round($partGross - $this->discountForPart($part), 0));
    }

    /**
     * FR-41/FR-41b: total yang ditampilkan di daftar & detail pesanan.
     * Pesanan batal total tersimpannya direkalkulasi menjadi 0 oleh
     * OrderService::recalculateOrderTotal (tidak ada bagian aktif),
     * padahal tampilan harus menunjukkan total pesanan sebenarnya
     * sebelum batal — sama seperti baris bagian dibatalkan di detail
     * dan subtotal bagian di daftar UMKM. Status "Dibatalkan" tetap
     * tampil sebagai label terpisah. Pesanan aktif/sebagian batal
     * memakai total tersimpan (sudah hanya menghitung bagian aktif).
     */
    public function displayTotal(): float
    {
        if ($this->status !== self::STATUS_CANCELLED) {
            return (float) $this->total;
        }

        $items = $this->relationLoaded('items') ? $this->items : $this->items()->get();
        $parts = $this->relationLoaded('orderBusinesses') ? $this->orderBusinesses : $this->orderBusinesses()->get();

        $gross = (float) $items->sum('subtotal') + (float) $parts->sum('shipping_fee');

        return max(0.0, round($gross - (float) $this->discount_amount, 0));
    }

    /**
     * FR-41: item pesanan untuk sebuah produk (harga snapshot saat
     * checkout, termasuk harga varian yang dipilih). Dipakai kartu
     * produk di chat agar harga yang tampil adalah harga yang benar-
     * benar dipesan, bukan harga dasar katalog produk.
     */
    public function orderedItemForProduct(int $productId): ?OrderItem
    {
        $items = $this->relationLoaded('items') ? $this->items : $this->items()->get();

        return $items->firstWhere('product_id', $productId);
    }

    /**
     * FR-40: label nominal chip konteks pesanan di chat. Pesanan batal
     * totalnya direkalkulasi menjadi 0 — tampilkan "Dibatalkan", bukan
     * "Rp 0" yang menyesatkan.
     */
    public function chatChipAmountLabel(): string
    {
        return $this->status === self::STATUS_CANCELLED
            ? 'Dibatalkan'
            : rupiah($this->total);
    }

    public function paymentStatusLabel(): string
    {
        return match ($this->payment_status) {
            self::PAYMENT_PAID => 'Lunas',
            self::PAYMENT_PARTIAL => 'Dibayar sebagian',
            self::PAYMENT_WAITING => 'Menunggu verifikasi',
            default => 'Belum dibayar',
        };
    }

    public function paymentStatusColor(): string
    {
        return match ($this->payment_status) {
            self::PAYMENT_PAID => 'forest',
            self::PAYMENT_PARTIAL => 'amber',
            default => 'amber',
        };
    }

    public function refundStatusLabel(): string
    {
        return match ($this->refund_status) {
            self::REFUND_PENDING => 'Menunggu pengembalian dana',
            self::REFUND_REFUNDED => 'Dana sudah dikembalikan',
            default => 'Tidak ada',
        };
    }

    public function totalInRupiah(): string
    {
        return 'Rp '.number_format((float) $this->total, 0, ',', '.');
    }
}
