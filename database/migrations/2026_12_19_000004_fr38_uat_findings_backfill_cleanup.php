<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FR-38 (kelompok f) — temuan UAT live:
 * 1. Backfill agregat rating: rating_avg produk hanya dari ulasan produk
 *    itu sendiri (tanpa ulasan produk = 0); rating toko dari ulasan toko.
 * 2. Bersihkan pesanan tes UAT3 RNY-261218-Q3XJ (idempotent, aman FK,
 *    restock hanya untuk bagian yang belum batal/kedaluwarsa — pola yang
 *    sama dengan migrasi 2026_12_19_000002).
 * 3. Jamin setiap UMKM demo berakun memiliki >= 1 produk aktif bervarian
 *    aktif pada database yang sudah berisi data lama.
 *
 * Non-destruktif selain pesanan tes Q3XJ yang disebut eksplisit.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->backfillRatings();
        $this->normalizeStaleFeePercent();
        $this->cleanupQ3xjOrder();
        $this->ensureDemoVariantProducts();
    }

    /**
     * Kolom platform_fee_percent berdefault 5.00 (migrasi 120001), sehingga
     * bagian lama yang tidak pernah dipotong biaya (platform_fee = 0)
     * menampilkan tarif basi 5%. Tarif tampil harus mengikuti biaya yang
     * benar-benar dipotong: fee Rp0 → tarif 0%.
     */
    private function normalizeStaleFeePercent(): void
    {
        if (! Schema::hasTable('order_businesses') || ! Schema::hasColumn('order_businesses', 'platform_fee_percent')) {
            return;
        }

        DB::table('order_businesses')
            ->where('platform_fee', 0)
            ->where('platform_fee_percent', 5)
            ->update(['platform_fee_percent' => 0]);
    }

    public function down(): void
    {
        // Backfill & pembersihan data tes bersifat satu arah.
    }

    private function backfillRatings(): void
    {
        if (! Schema::hasTable('reviews')) {
            return;
        }

        if (Schema::hasTable('products') && Schema::hasColumn('products', 'rating_avg')) {
            $productAverages = DB::table('reviews')
                ->whereNotNull('product_id')
                ->selectRaw('product_id, AVG(rating) as avg_rating')
                ->groupBy('product_id')
                ->pluck('avg_rating', 'product_id');

            DB::table('products')
                ->orderBy('id')
                ->chunkById(200, function ($products) use ($productAverages): void {
                    foreach ($products as $product) {
                        $avg = $productAverages[$product->id] ?? null;

                        DB::table('products')->where('id', $product->id)->update([
                            'rating_avg' => $avg === null ? 0 : round((float) $avg, 2),
                        ]);
                    }
                });
        }

        if (Schema::hasTable('business_profiles') && Schema::hasColumn('business_profiles', 'rating_avg')) {
            $businessStats = DB::table('reviews')
                ->whereNotNull('business_id')
                ->selectRaw('business_id, AVG(rating) as avg_rating, COUNT(*) as total')
                ->groupBy('business_id')
                ->get()
                ->keyBy('business_id');

            DB::table('business_profiles')
                ->orderBy('id')
                ->chunkById(200, function ($businesses) use ($businessStats): void {
                    foreach ($businesses as $business) {
                        $stats = $businessStats[$business->id] ?? null;

                        DB::table('business_profiles')->where('id', $business->id)->update([
                            'rating_avg' => $stats === null ? 0 : round((float) $stats->avg_rating, 2),
                            'reviews_count' => $stats === null ? 0 : (int) $stats->total,
                        ]);
                    }
                });
        }
    }

    private function cleanupQ3xjOrder(): void
    {
        if (! Schema::hasTable('orders')) {
            return;
        }

        $code = 'RNY-261218-Q3XJ';
        $order = DB::table('orders')->where('code', $code)->first();

        if ($order === null) {
            return;
        }

        $orderId = $order->id;

        // Kembalikan stok hanya untuk bagian yang belum dibatalkan dan
        // belum kedaluwarsa (stok bagian batal/kedaluwarsa sudah kembali
        // saat pembatalan/kedaluwarsa terjadi).
        if (Schema::hasTable('order_businesses') && Schema::hasTable('order_items')) {
            $parts = DB::table('order_businesses')->where('order_id', $orderId)->get();

            foreach ($parts as $part) {
                $expired = property_exists($part, 'expired_at') && $part->expired_at !== null;

                if ($part->status === 'cancelled' || $expired) {
                    continue;
                }

                $items = DB::table('order_items')
                    ->where('order_id', $orderId)
                    ->where('business_id', $part->business_id)
                    ->whereNotNull('product_id')
                    ->get();

                foreach ($items as $item) {
                    if (! empty($item->product_variant_id) && Schema::hasTable('product_variants')) {
                        DB::table('product_variants')
                            ->where('id', $item->product_variant_id)
                            ->increment('stock', (int) $item->quantity);
                    } elseif (Schema::hasTable('products')) {
                        DB::table('products')
                            ->where('id', $item->product_id)
                            ->increment('stock', (int) $item->quantity);
                    }
                }
            }
        }

        // Kembalikan kuota voucher bila pesanan tes ini memakainya.
        if (! empty($order->voucher_id) && Schema::hasTable('vouchers') && Schema::hasColumn('vouchers', 'used_count')) {
            DB::table('vouchers')
                ->where('id', $order->voucher_id)
                ->where('used_count', '>', 0)
                ->decrement('used_count');
        }

        if (Schema::hasTable('inventory_movements')) {
            DB::table('inventory_movements')->where('order_id', $orderId)->delete();
        }
        if (Schema::hasTable('order_disputes')) {
            DB::table('order_disputes')->where('order_id', $orderId)->delete();
        }
        if (Schema::hasTable('reviews')) {
            DB::table('reviews')->where('order_id', $orderId)->delete();
        }
        if (Schema::hasTable('messages') && Schema::hasColumn('messages', 'order_id')) {
            DB::table('messages')->where('order_id', $orderId)->update(['order_id' => null]);
        }
        if (Schema::hasTable('reports') && Schema::hasColumn('reports', 'order_id')) {
            DB::table('reports')->where('order_id', $orderId)->update(['order_id' => null]);
        }
        if (Schema::hasTable('notifications')) {
            DB::table('notifications')->where('data', 'like', '%'.$code.'%')->delete();
        }

        if (Schema::hasTable('order_businesses')) {
            DB::table('order_businesses')->where('order_id', $orderId)->delete();
        }
        if (Schema::hasTable('order_items')) {
            DB::table('order_items')->where('order_id', $orderId)->delete();
        }

        DB::table('orders')->where('id', $orderId)->delete();
    }

    private function ensureDemoVariantProducts(): void
    {
        if (! Schema::hasTable('business_profiles') || ! Schema::hasTable('products') || ! Schema::hasTable('product_variants') || ! Schema::hasTable('users')) {
            return;
        }

        $demoBusinesses = DB::table('business_profiles')
            ->join('users', 'users.id', '=', 'business_profiles.user_id')
            ->whereIn('users.email', ['umkm@ranaya.id', 'umkm2@ranaya.id'])
            ->select('business_profiles.*')
            ->get();

        foreach ($demoBusinesses as $business) {
            $hasVariantProduct = DB::table('products')
                ->join('product_variants', 'product_variants.product_id', '=', 'products.id')
                ->where('products.business_id', $business->id)
                ->where('products.status', 'active')
                ->whereNull('products.deleted_at')
                ->where('product_variants.is_active', true)
                ->exists();

            if ($hasVariantProduct) {
                continue;
            }

            $product = DB::table('products')
                ->where('business_id', $business->id)
                ->where('status', 'active')
                ->whereNull('deleted_at')
                ->orderBy('id')
                ->first();

            if ($product === null) {
                $product = DB::table('products')
                    ->where('business_id', $business->id)
                    ->whereNull('deleted_at')
                    ->orderBy('id')
                    ->first();

                if ($product !== null) {
                    DB::table('products')->where('id', $product->id)->update(['status' => 'active']);
                    $product = DB::table('products')->where('id', $product->id)->first();
                }
            }

            if ($product === null) {
                $productId = DB::table('products')->insertGetId([
                    'business_id' => $business->id,
                    'category_id' => $business->category_id,
                    'name' => 'Produk Demo Bervarian',
                    'description' => 'Produk contoh dengan pilihan varian untuk demo katalog RANAYA.',
                    'price' => 50000,
                    'stock' => 10,
                    'status' => 'active',
                    'rating_avg' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $product = DB::table('products')->where('id', $productId)->first();
            }

            $existingVariants = DB::table('product_variants')
                ->where('product_id', $product->id)
                ->orderBy('id')
                ->get();

            if ($existingVariants->isNotEmpty()) {
                // Aktifkan kembali varian yang ada (maksimal dua pertama).
                foreach ($existingVariants->take(2) as $variant) {
                    DB::table('product_variants')->where('id', $variant->id)->update([
                        'is_active' => true,
                        'updated_at' => now(),
                    ]);
                }

                continue;
            }

            foreach ($this->variantBlueprints($product) as $variant) {
                DB::table('product_variants')->insert([
                    'product_id' => $product->id,
                    'name' => $variant['name'],
                    'sku' => $variant['sku'],
                    'price' => $variant['price'],
                    'stock' => $variant['stock'],
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    /**
     * @return array<int, array{name: string, sku: string, price: float, stock: int}>
     */
    private function variantBlueprints(object $product): array
    {
        // Samakan dengan varian demo pada DatabaseSeeder bila produknya cocok.
        return match ($product->name) {
            'Hampers Kopi Lokal' => [
                ['name' => 'Box Reguler (250g)', 'sku' => 'HKL-REG', 'price' => 150000, 'stock' => 12],
                ['name' => 'Box Eksklusif (+Tumbler)', 'sku' => 'HKL-EKS', 'price' => 215000, 'stock' => 8],
            ],
            'Kopi Robusta Cipaku 250g' => [
                ['name' => 'Giling Halus (Tubruk/Espresso)', 'sku' => 'KRC-HALUS', 'price' => 55000, 'stock' => 25],
                ['name' => 'Biji Utuh (Whole Bean)', 'sku' => 'KRC-BEAN', 'price' => 58000, 'stock' => 15],
            ],
            default => [
                ['name' => 'Varian Reguler', 'sku' => 'FR38-'.$product->id.'-REG', 'price' => (float) $product->price, 'stock' => max(1, (int) $product->stock)],
                ['name' => 'Varian Premium', 'sku' => 'FR38-'.$product->id.'-PRM', 'price' => round((float) $product->price * 1.2), 'stock' => max(1, (int) $product->stock)],
            ],
        };
    }
};
