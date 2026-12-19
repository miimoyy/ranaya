<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * FR-42: perbaiki kepemilikan ulasan legacy + hitung ulang cache rating.
 *
 * Migrasi 2026_12_19_000002 memindahkan produk aktif dari toko legacy
 * (mis. "Kopi Cipaku", business 5) ke toko demo aktif ("Kopi & Kue
 * Cipaku", business 12) tanpa memindahkan reviews.business_id. Ulasan
 * toko murni (product_id null) atas pesanan produk-produk itu jadi
 * menempel ke toko legacy yang sudah ditolak/tidak aktif, sehingga
 * rating toko aktif hilang di semua permukaan.
 *
 * Langkah (idempoten, portabel MySQL/SQLite):
 * 1. Untuk setiap ulasan ber-order_id, tentukan pemilik produk saat ini
 *    dari order_items pesanannya (produk pertama yang masih ada).
 *    Bila berbeda dari reviews.business_id, pindahkan business_id ke
 *    pemilik produk saat ini.
 * 2. Hitung ulang business_profiles.rating_avg & reviews_count dari
 *    tabel reviews dengan definisi yang sama seperti
 *    BusinessProfile::storeReviewsQuery(): ulasan produk mengikuti
 *    pemilik produk saat ini; ulasan toko murni mengikuti business_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        $reviews = DB::table('reviews')
            ->whereNotNull('order_id')
            ->get(['id', 'order_id', 'business_id']);

        foreach ($reviews as $review) {
            $ownerId = DB::table('order_items')
                ->join('products', 'products.id', '=', 'order_items.product_id')
                ->where('order_items.order_id', $review->order_id)
                ->orderBy('order_items.id')
                ->value('products.business_id');

            if ($ownerId !== null && (int) $ownerId !== (int) $review->business_id) {
                DB::table('reviews')
                    ->where('id', $review->id)
                    ->update(['business_id' => (int) $ownerId]);
            }
        }

        foreach (DB::table('business_profiles')->pluck('id') as $businessId) {
            $stats = DB::table('reviews')
                ->where(function ($query) use ($businessId): void {
                    $query->where(function ($productReviews) use ($businessId): void {
                        $productReviews
                            ->whereNotNull('product_id')
                            ->whereIn('product_id', DB::table('products')
                                ->where('business_id', $businessId)
                                ->select('id'));
                    })->orWhere(function ($storeReviews) use ($businessId): void {
                        $storeReviews
                            ->whereNull('product_id')
                            ->where('business_id', $businessId);
                    });
                })
                ->selectRaw('AVG(rating) as avg_rating, COUNT(*) as total')
                ->first();

            DB::table('business_profiles')
                ->where('id', $businessId)
                ->update([
                    'rating_avg' => $stats?->avg_rating === null ? 0 : round((float) $stats->avg_rating, 2),
                    'reviews_count' => (int) ($stats?->total ?? 0),
                ]);
        }
    }

    public function down(): void
    {
        // Perbaikan data satu arah: kepemilikan ulasan lama tidak dapat
        // dipulihkan secara andal, dan cache rating akan dihitung ulang
        // oleh aplikasi (BusinessProfile::syncCachedMetrics).
    }
};
