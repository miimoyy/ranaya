<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FR-41 (Bug 8) — dua produk varian demo tampil dengan placeholder karena
 * tidak punya foto: "Kopi Robusta Cipaku Varian" dan "Hampers Batik Varian".
 *
 * Foto produk disimpan di tabel product_images (kolom path), bukan kolom
 * pada products. Migrasi ini menyalin path foto dari produk demo sejenis
 * yang sudah berfoto HANYA bila produk varian belum punya foto sama sekali
 * (tidak ada baris product_images dengan path terisi). Foto yang sudah ada
 * tidak pernah ditimpa. Idempoten: aman dijalankan ulang, dan aman bila
 * produk target/sumber tidak ada pada database ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('products') || ! Schema::hasTable('product_images')) {
            return;
        }

        $this->backfillPhoto(
            targetName: 'Kopi Robusta Cipaku Varian',
            sourcePath: fn (object $target): ?string => $this->firstImagePathOfProductNamed('Kopi Robusta Cipaku 250g')
                ?? $this->firstImagePathOfSiblingProduct($target, 'Kopi Robusta Cipaku'),
        );

        $this->backfillPhoto(
            targetName: 'Hampers Batik Varian',
            sourcePath: fn (object $target): ?string => $this->firstImagePathOfProductNamed('Hampers Batik Mini')
                ?? $this->firstImagePathOfRinaHampersProduct()
                ?? $this->firstImagePathOfSiblingProduct($target, 'Hampers'),
        );
    }

    public function down(): void
    {
        // Non-destruktif: foto hasil salinan tidak dihapus karena bisa saja
        // sudah dianggap foto sah produk oleh penjual.
    }

    /**
     * @param  callable(object): ?string  $sourcePath
     */
    private function backfillPhoto(string $targetName, callable $sourcePath): void
    {
        $targets = DB::table('products')
            ->where('name', $targetName)
            ->when(Schema::hasColumn('products', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->orderBy('id')
            ->get();

        foreach ($targets as $target) {
            if ($this->hasPhoto((int) $target->id)) {
                continue;
            }

            $path = $sourcePath($target);

            if ($path === null || trim($path) === '') {
                continue;
            }

            $emptyImage = DB::table('product_images')
                ->where('product_id', $target->id)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->first();

            if ($emptyImage !== null) {
                // Baris foto ada tetapi path-nya kosong: isi baris itu,
                // jangan menambah baris baru.
                DB::table('product_images')->where('id', $emptyImage->id)->update([
                    'path' => $path,
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('product_images')->insert([
                    'product_id' => $target->id,
                    'path' => $path,
                    'sort_order' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    private function hasPhoto(int $productId): bool
    {
        return DB::table('product_images')
            ->where('product_id', $productId)
            ->whereNotNull('path')
            ->whereRaw("TRIM(path) <> ''")
            ->exists();
    }

    private function firstImagePathOfProductNamed(string $name): ?string
    {
        $productId = DB::table('products')
            ->where('name', $name)
            ->when(Schema::hasColumn('products', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->orderBy('id')
            ->value('id');

        return $productId === null ? null : $this->firstImagePath((int) $productId);
    }

    /**
     * Foto produk hampers berfoto milik Rina Hampers (akun umkm@ranaya.id),
     * diutamakan yang namanya mengandung "Hampers".
     */
    private function firstImagePathOfRinaHampersProduct(): ?string
    {
        if (! Schema::hasTable('business_profiles') || ! Schema::hasTable('users')) {
            return null;
        }

        $businessId = DB::table('business_profiles')
            ->join('users', 'users.id', '=', 'business_profiles.user_id')
            ->where('users.email', 'umkm@ranaya.id')
            ->value('business_profiles.id');

        if ($businessId === null) {
            return null;
        }

        $candidates = DB::table('products')
            ->where('business_id', $businessId)
            ->when(Schema::hasColumn('products', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->orderByRaw("CASE WHEN name LIKE 'Hampers%' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->pluck('id');

        foreach ($candidates as $productId) {
            $path = $this->firstImagePath((int) $productId);

            if ($path !== null) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Foto produk lain milik toko yang sama dengan target yang namanya
     * berawalan $namePrefix dan sudah berfoto.
     */
    private function firstImagePathOfSiblingProduct(object $target, string $namePrefix): ?string
    {
        $candidates = DB::table('products')
            ->where('business_id', $target->business_id)
            ->where('id', '!=', $target->id)
            ->where('name', 'like', $namePrefix.'%')
            ->when(Schema::hasColumn('products', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->orderBy('id')
            ->pluck('id');

        foreach ($candidates as $productId) {
            $path = $this->firstImagePath((int) $productId);

            if ($path !== null) {
                return $path;
            }
        }

        return null;
    }

    private function firstImagePath(int $productId): ?string
    {
        $path = DB::table('product_images')
            ->where('product_id', $productId)
            ->whereNotNull('path')
            ->whereRaw("TRIM(path) <> ''")
            ->orderBy('sort_order')
            ->orderBy('id')
            ->value('path');

        return $path === null ? null : (string) $path;
    }
};
