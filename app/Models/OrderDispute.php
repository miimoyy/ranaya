<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\QueryException;

class OrderDispute extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_SELLER_RESPONDED = 'seller_responded';

    public const STATUS_RESOLVED_REFUND = 'resolved_refund';

    public const STATUS_RESOLVED_REJECTED = 'resolved_rejected';

    public const STATUS_CLOSED = 'closed';

    public const REFUND_METHOD_BANK = 'bank_transfer';

    public const REFUND_METHOD_EWALLET = 'ewallet';

    protected $fillable = [
        'order_id',
        'order_business_id',
        'user_id',
        'business_id',
        'reason',
        'description',
        'evidence_path',
        'resolution_type',
        'refund_amount',
        'refund_method',
        'refund_provider',
        'refund_account_number',
        'refund_account_holder',
        'status',
        'open_lock_key',
        'seller_response',
        'admin_note',
        'resolved_by',
        'resolved_at',
        'return_received_at',
        'return_received_by',
    ];

    protected function casts(): array
    {
        return [
            'refund_amount' => 'decimal:2',
            'resolved_at' => 'datetime',
            'return_received_at' => 'datetime',
        ];
    }

    /**
     * Apakah QueryException ini pelanggaran unik kunci sengketa terbuka
     * (open_lock_key) — satu-satunya QueryException yang boleh dipetakan
     * menjadi pesan "komplain masih aktif". Error database lain (FK, tabel
     * hilang, dsb.) harus diteruskan sebagai error, bukan ditelan.
     */
    public static function isOpenLockUniqueViolation(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());

        if ($sqlState !== '23000') {
            return false;
        }

        // Pesan driver (errorInfo[2]), bukan pesan penuh QueryException yang
        // menyertakan SQL INSERT-nya sendiri (SQL itu menyebut open_lock_key
        // juga pada error integritas lain, mis. pelanggaran FK).
        $driverMessage = (string) ($e->errorInfo[2] ?? $e->getMessage());

        return str_contains($driverMessage, 'open_lock_key');
    }

    /**
     * @return array<string, string>
     */
    public static function reasonLabels(): array
    {
        return [
            'barang_rusak' => 'Barang rusak / cacat',
            'tidak_sesuai' => 'Produk tidak sesuai pesanan',
            'kurang_jumlah' => 'Jumlah barang kurang',
            'belum_diterima' => 'Pesanan belum diterima',
            'lainnya' => 'Kendala lainnya',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function orderBusiness(): BelongsTo
    {
        return $this->belongsTo(OrderBusiness::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(BusinessProfile::class, 'business_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::STATUS_OPEN, self::STATUS_SELLER_RESPONDED], true);
    }

    public function reasonLabel(): string
    {
        return self::reasonLabels()[$this->reason] ?? $this->reason;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_SELLER_RESPONDED => 'Ditanggapi UMKM',
            self::STATUS_RESOLVED_REFUND => 'Disetujui (Refund)',
            self::STATUS_RESOLVED_REJECTED => 'Ditolak admin',
            self::STATUS_CLOSED => 'Ditutup',
            default => 'Menunggu tinjauan',
        };
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            self::STATUS_RESOLVED_REFUND, self::STATUS_CLOSED => 'forest',
            self::STATUS_RESOLVED_REJECTED => 'red',
            default => 'amber',
        };
    }

    public function refundMethodLabel(): string
    {
        return match ($this->refund_method) {
            self::REFUND_METHOD_EWALLET => 'E-Wallet',
            self::REFUND_METHOD_BANK => 'Transfer Bank',
            default => 'Pengembalian Manual',
        };
    }

    public function hasRefundDestination(): bool
    {
        return filled($this->refund_provider) && filled($this->refund_account_number);
    }
}
