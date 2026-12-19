<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FR-38 butir 3: FK product_bundle_items.product_id memakai cascadeOnDelete,
 * sehingga produk yang dihapus permanen ikut menghapus baris item bundel.
 * Tanpa penanda, bundel yang isinya berkurang bisa diaktifkan/dibeli lagi
 * pada harga lama. Kolom expected_item_count mencatat jumlah item saat
 * bundel disusun; bila jumlah item aktual berbeda, bundel dianggap tidak
 * layak sampai UMKM menyusun ulang paketnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('product_bundles', 'expected_item_count')) {
            Schema::table('product_bundles', function (Blueprint $table): void {
                $table->unsignedInteger('expected_item_count')->nullable()->after('is_active');
            });
        }

        // Backfill: jumlah item saat ini dianggap komposisi resmi bundel lama.
        DB::table('product_bundles')
            ->select('id')
            ->orderBy('id')
            ->chunkById(200, function ($bundles): void {
                foreach ($bundles as $bundle) {
                    $count = DB::table('product_bundle_items')
                        ->where('product_bundle_id', $bundle->id)
                        ->count();

                    DB::table('product_bundles')
                        ->where('id', $bundle->id)
                        ->update(['expected_item_count' => $count]);
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('product_bundles', 'expected_item_count')) {
            Schema::table('product_bundles', function (Blueprint $table): void {
                $table->dropColumn('expected_item_count');
            });
        }
    }
};
