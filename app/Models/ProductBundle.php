<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ProductBundle extends Model
{
    protected $fillable = [
        'business_id',
        'partner_business_id',
        'name',
        'slug',
        'description',
        'bundle_price',
        'is_active',
        'expected_item_count',
    ];

    protected function casts(): array
    {
        return [
            'bundle_price' => 'decimal:2',
            'is_active' => 'boolean',
            'expected_item_count' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(BusinessProfile::class, 'business_id');
    }

    public function partnerBusiness(): BelongsTo
    {
        return $this->belongsTo(BusinessProfile::class, 'partner_business_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProductBundleItem::class);
    }

    public function normalPrice(): float
    {
        return (float) $this->items->sum(fn (ProductBundleItem $item): float => (float) ($item->product?->price ?? 0) * $item->quantity);
    }

    public function hasAllItemsApproved(): bool
    {
        return $this->activationBlockReason() === null;
    }

    /**
     * Bundel benar-benar tampil & bisa dibeli di katalog publik: berstatus
     * aktif DAN layak jual (semua item disetujui mitra, produk tersedia &
     * aktif, komposisi utuh). Satu-satunya sumber kebenaran status publik
     * untuk halaman pemilik maupun mitra (FR-41).
     */
    public function isPubliclyVisible(): bool
    {
        return $this->is_active && $this->activationBlockReason() === null;
    }

    /** Label badge status publik, sama di sisi pemilik dan mitra. */
    public function publicStatusLabel(): string
    {
        if ($this->isPubliclyVisible()) {
            return 'Aktif · tampil di katalog publik';
        }

        if ($this->is_active) {
            return 'Aktif · belum bisa dijual';
        }

        return 'Nonaktif · belum tampil publik';
    }

    /**
     * Penjelasan status publik yang konsisten dengan isPubliclyVisible().
     * Ajakan aktivasi hanya muncul bila bundel memang belum aktif tetapi
     * sudah layak jual; mitra diarahkan ke pemilik karena hanya pemilik
     * yang dapat mengaktifkan bundel.
     */
    public function publicStatusDetail(bool $viewerIsOwner): string
    {
        if ($this->isPubliclyVisible()) {
            return 'Paket ini aktif dan tampil di katalog publik.';
        }

        $blockReason = $this->activationBlockReason();

        if ($blockReason !== null) {
            $reason = Str::ucfirst(Str::after($blockReason, 'Paket belum bisa diaktifkan: '));

            return $this->is_active
                ? 'Paket berstatus aktif, tetapi belum tampil publik: '.$reason
                : 'Paket belum tampil publik: '.$reason;
        }

        return $viewerIsOwner
            ? 'Paket siap dijual, tetapi belum tampil publik. Aktifkan sekarang agar paket tampil di katalog publik.'
            : 'Paket siap dijual, tetapi belum tampil publik. Pemilik paket perlu mengaktifkannya agar tampil di katalog publik.';
    }

    /**
     * Bundel sudah pernah dipesan pembeli.
     *
     * order_items tidak memiliki FK ke bundel (pesanan bundel dipecah menjadi
     * baris produk penyusunnya), jadi jejak produksi yang dapat diandalkan
     * adalah inventory_movements: OrderService menulis catatan
     * "Pesanan {kode} (paket {nama bundel})" untuk setiap baris bundel
     * terjual, berpasangan dengan baris order_items pada pesanan yang sama.
     * Bundel yang sudah pernah dipesan tidak boleh dihapus agar riwayat
     * pesanan tetap utuh — pemilik diarahkan menonaktifkannya.
     */
    public function hasBeenOrdered(): bool
    {
        $this->loadMissing('items');

        $productIds = $this->items->pluck('product_id')->unique()->values()->all();

        if ($productIds === []) {
            return false;
        }

        // FR-42: pencocokan catatan memakai INSTR dengan binding, bukan
        // LIKE ... ESCAPE '\'. Klausa ESCAPE '\' adalah sintaks tidak
        // valid di MariaDB/MySQL (1064) sehingga /umkm/paket error 500
        // di live. INSTR portabel (MySQL & SQLite) dan nama paket
        // berkarakter khusus (spasi, kurung, %, _) tidak perlu di-escape.
        $needle = '(paket '.$this->name.')';

        return InventoryMovement::query()
            ->where('type', InventoryMovement::TYPE_OUT)
            ->whereIn('product_id', $productIds)
            ->whereRaw('INSTR(note, ?) > 0', [$needle])
            ->whereExists(fn ($query) => $query
                ->select('order_items.id')
                ->from('order_items')
                ->whereColumn('order_items.order_id', 'inventory_movements.order_id')
                ->whereColumn('order_items.product_id', 'inventory_movements.product_id'))
            ->whereExists(fn ($query) => $query
                ->select('order_businesses.id')
                ->from('order_businesses')
                ->whereColumn('order_businesses.order_id', 'inventory_movements.order_id')
                ->whereColumn('order_businesses.business_id', 'inventory_movements.business_id')
                ->where('order_businesses.status', '!=', Order::STATUS_CANCELLED))
            ->exists();
    }

    /**
     * Alasan bundel tidak layak diaktifkan/dijual, atau null bila layak.
     *
     * Urutan cek: paket kosong → komposisi berubah (item hilang karena
     * produk terhapus permanen via FK cascade) → produk terhapus (soft
     * delete, relasi null) → item belum disetujui mitra → produk nonaktif.
     */
    public function activationBlockReason(): ?string
    {
        $this->loadMissing('items.product');

        if ($this->items->isEmpty()) {
            return 'Paket belum bisa diaktifkan: paket belum memiliki produk.';
        }

        if (! $this->compositionIntact()) {
            return 'Paket belum bisa diaktifkan: isi paket berubah karena ada produk yang terhapus. Susun ulang paket sebelum mengaktifkannya.';
        }

        if ($this->items->contains(fn (ProductBundleItem $item): bool => $item->product === null)) {
            return 'Paket belum bisa diaktifkan: ada produk dalam paket yang sudah terhapus atau tidak tersedia.';
        }

        if ($this->items->contains(
            fn (ProductBundleItem $item): bool => $item->approval_status !== ProductBundleItem::APPROVAL_APPROVED,
        )) {
            return 'Paket belum bisa diaktifkan: ada item yang belum disetujui mitra.';
        }

        if ($this->items->contains(fn (ProductBundleItem $item): bool => ! $item->product->isActive())) {
            return 'Paket belum bisa diaktifkan: ada produk dalam paket yang sedang tidak aktif.';
        }

        return null;
    }

    /**
     * Komposisi bundel utuh bila jumlah item aktual sama dengan jumlah item
     * saat bundel disusun. Bundel lama tanpa penanda (null) dianggap utuh
     * sampai penanda terisi; bundel baru selalu mencatat penanda di store().
     */
    public function compositionIntact(): bool
    {
        if ($this->expected_item_count === null) {
            return true;
        }

        $this->loadMissing('items');

        return $this->items->count() === (int) $this->expected_item_count;
    }

    /**
     * Penerimaan efektif per item untuk satu paket terjual: porsi
     * bundle_price menurut bobot alokasi item, dengan algoritma yang sama
     * seperti OrderService (item terakhir menyerap sisa pembulatan).
     *
     * @return array<int, float> product_bundle_items.id => nominal efektif
     */
    public function effectiveAllocations(): array
    {
        $this->loadMissing('items.product');

        $lines = $this->items->map(fn (ProductBundleItem $item): array => [
            'id' => $item->id,
            'line_normal' => (float) ($item->allocated_price ?? $item->product?->price ?? 0) * max(1, (int) $item->quantity),
        ])->values();

        $normalTotal = (float) $lines->sum('line_normal');

        if ($lines->isEmpty() || $normalTotal <= 0) {
            return [];
        }

        $bundleTotal = (float) $this->bundle_price;
        $allocated = 0.0;
        $lastIndex = $lines->count() - 1;
        $result = [];

        foreach ($lines as $index => $line) {
            $amount = $index === $lastIndex
                ? round($bundleTotal - $allocated, 0)
                : round($bundleTotal * ($line['line_normal'] / $normalTotal), 0);
            $allocated += $amount;
            $result[$line['id']] = $amount;
        }

        return $result;
    }

    public function effectivePriceForItem(ProductBundleItem $item): float
    {
        return $this->effectiveAllocations()[$item->id] ?? 0.0;
    }
}
