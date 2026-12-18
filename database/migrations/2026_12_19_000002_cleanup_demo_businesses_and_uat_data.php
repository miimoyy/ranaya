<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('platform_settings')) {
            $currentFee = DB::table('platform_settings')->where('key', 'platform_fee_percent')->value('value');
            if ($currentFee === null || (float) $currentFee === 5.0) {
                DB::table('platform_settings')->updateOrInsert(
                    ['key' => 'platform_fee_percent'],
                    ['value' => '0', 'updated_at' => now(), 'created_at' => now()],
                );
            }
        }

        // 1. Bersihkan data uji live UAT (18 & 19 Des) dengan aman tanpa mengembalikan stok ganda
        $uatCodes = [
            'RNY-261219-VYYG',
            'RNY-261219-FBKD',
            'RNY-261219-1KAQ',
            'RNY-261219-RHM3',
            'RNY-261219-SX7T',
            'RNY-261218-EF3C',
            'RNY-261218-1IFN',
            'RNY-261218-TIFL',
            'RNY-261218-KADW',
            'RNY-261218-4GGS',
            'RNY-261218-64WC',
            'RNY-261218-ZVMM',
        ];

        $uatOrders = DB::table('orders')->whereIn('code', $uatCodes)->get(['id', 'code', 'voucher_id']);
        $uatOrderIds = $uatOrders->pluck('id')->all();

        if ($uatOrderIds !== []) {
            $parts = DB::table('order_businesses')->whereIn('order_id', $uatOrderIds)->get();
            foreach ($parts as $part) {
                // Kembalikan stok HANYA untuk bagian yang belum dibatalkan / belum kedaluwarsa
                if ($part->status !== 'cancelled' && $part->expired_at === null) {
                    $items = DB::table('order_items')
                        ->where('order_id', $part->order_id)
                        ->where('business_id', $part->business_id)
                        ->whereNotNull('product_id')
                        ->get();

                    foreach ($items as $item) {
                        if (! empty($item->product_variant_id) && Schema::hasTable('product_variants')) {
                            DB::table('product_variants')
                                ->where('id', $item->product_variant_id)
                                ->increment('stock', (int) $item->quantity);
                        } else {
                            DB::table('products')
                                ->where('id', $item->product_id)
                                ->increment('stock', (int) $item->quantity);
                        }
                    }
                }
            }

            if (Schema::hasTable('inventory_movements')) {
                DB::table('inventory_movements')->whereIn('order_id', $uatOrderIds)->delete();
            }
            if (Schema::hasTable('order_disputes')) {
                DB::table('order_disputes')->whereIn('order_id', $uatOrderIds)->delete();
            }
            if (Schema::hasTable('reviews')) {
                DB::table('reviews')->whereIn('order_id', $uatOrderIds)->delete();
            }
            if (Schema::hasTable('messages')) {
                DB::table('messages')->whereIn('order_id', $uatOrderIds)->update(['order_id' => null]);
            }
            if (Schema::hasTable('notifications')) {
                foreach ($uatCodes as $code) {
                    DB::table('notifications')->where('data', 'like', '%'.$code.'%')->delete();
                }
            }

            DB::table('order_businesses')->whereIn('order_id', $uatOrderIds)->delete();
            DB::table('order_items')->whereIn('order_id', $uatOrderIds)->delete();
            DB::table('orders')->whereIn('id', $uatOrderIds)->delete();
        }

        if (Schema::hasTable('vouchers')) {
            DB::table('vouchers')->where('code', 'UAT2HEMAT')->delete();
        }

        if (Schema::hasTable('product_bundles')) {
            $uatBundleIds = DB::table('product_bundles')->where('name', 'UAT2 Paket Snack Kopi')->pluck('id')->all();
            if ($uatBundleIds !== []) {
                DB::table('product_bundle_items')->whereIn('product_bundle_id', $uatBundleIds)->delete();
                DB::table('product_bundles')->whereIn('id', $uatBundleIds)->delete();
            }
        }

        if (Schema::hasTable('products')) {
            $uatProductIds = DB::table('products')->where('name', 'UAT2 Kotak Snack Baru')->pluck('id')->all();
            if ($uatProductIds !== []) {
                DB::table('product_images')->whereIn('product_id', $uatProductIds)->delete();
                DB::table('product_variants')->whereIn('product_id', $uatProductIds)->delete();
                DB::table('inventory_movements')->whereIn('product_id', $uatProductIds)->delete();
                DB::table('products')->whereIn('id', $uatProductIds)->delete();
            }
        }

        if (Schema::hasTable('demand_requests')) {
            $uatDemandIds = DB::table('demand_requests')->whereIn('id', [6, 7])->pluck('id')->all();
            if ($uatDemandIds !== []) {
                DB::table('demand_offers')->whereIn('demand_request_id', $uatDemandIds)->delete();
                DB::table('demand_requests')->whereIn('id', $uatDemandIds)->delete();
            }
        }

        if (Schema::hasTable('users')) {
            $uatUser = DB::table('users')->where('email', 'uat2.penguji@example.com')->first();
            if ($uatUser) {
                if (Schema::hasTable('notifications')) {
                    DB::table('notifications')->where('notifiable_id', $uatUser->id)->delete();
                }
                if (Schema::hasTable('user_addresses')) {
                    DB::table('user_addresses')->where('user_id', $uatUser->id)->delete();
                }
                DB::table('users')->where('id', $uatUser->id)->delete();
            }
        }

        // 2. Sinkronisasi status refund pesanan dari bagian-bagiannya (#25)
        if (Schema::hasTable('orders') && Schema::hasTable('order_businesses')) {
            $ordersToSync = DB::table('orders')
                ->whereIn('refund_status', ['pending', 'refunded'])
                ->orWhere('refund_due', '>', 0)
                ->pluck('id');

            foreach ($ordersToSync as $oid) {
                $parts = DB::table('order_businesses')->where('order_id', $oid)->get(['refund_status', 'refund_due', 'refunded_amount']);
                $pendingDue = (float) $parts->where('refund_status', 'pending')->sum('refund_due');
                $hasPending = $parts->contains(fn ($p): bool => $p->refund_status === 'pending' && (float) $p->refund_due > 0);
                $hasRefunded = $parts->contains(fn ($p): bool => $p->refund_status === 'refunded' || (float) $p->refunded_amount > 0);
                $status = $hasPending ? 'pending' : ($hasRefunded ? 'refunded' : 'none');

                DB::table('orders')->where('id', $oid)->update([
                    'refund_due' => $pendingDue,
                    'refund_status' => $status,
                ]);
            }
        }

        // 3. Pastikan hanya tepat 2 UMKM demo berakun pada database yang sudah memiliki data seed
        if (Schema::hasTable('business_profiles') && DB::table('business_profiles')->exists()) {
            $firstBiz = DB::table('business_profiles')
                ->join('users', 'users.id', '=', 'business_profiles.user_id')
                ->where('users.email', 'umkm@ranaya.id')
                ->select('business_profiles.*')
                ->first();

            $secondBiz = DB::table('business_profiles')
                ->join('users', 'users.id', '=', 'business_profiles.user_id')
                ->where('users.email', 'umkm2@ranaya.id')
                ->select('business_profiles.*')
                ->first();

            $fallbackCategoryId = DB::table('categories')->where('slug', 'minuman')->value('id')
                ?? DB::table('categories')->orderBy('id')->value('id');

            if (! $secondBiz && $fallbackCategoryId) {
                $user2Id = DB::table('users')->where('email', 'umkm2@ranaya.id')->value('id');
                if (! $user2Id) {
                    $user2Id = DB::table('users')->insertGetId([
                        'name' => 'Arif Santoso',
                        'email' => 'umkm2@ranaya.id',
                        'role' => 'umkm',
                        'phone' => '081322220002',
                        'password' => Hash::make('password'),
                        'email_verified_at' => now(),
                        'status' => 'active',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $biz2Id = DB::table('business_profiles')->insertGetId([
                    'user_id' => $user2Id,
                    'category_id' => $fallbackCategoryId,
                    'name' => 'Kopi & Kue Cipaku',
                    'slug' => 'kopi-kue-cipaku-'.Str::lower(Str::random(4)),
                    'description' => 'Kopi sangrai petani Cipaku, kudapan rumahan segar, dan kerajinan bambu lokal Bogor.',
                    'address' => 'Jl. Cipaku Indah No. 9, Bogor Selatan',
                    'city' => 'Bogor Selatan',
                    'phone' => '081322220002',
                    'latitude' => -6.6200,
                    'longitude' => 106.8100,
                    'payment_provider' => 'Mandiri',
                    'payment_account_number' => '9876543210',
                    'payment_account_holder' => 'Arif Santoso',
                    'status' => 'approved',
                    'approved_at' => now(),
                    'saran_harga_aktif' => true,
                    'target_margin' => 40,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $secondBiz = DB::table('business_profiles')->where('id', $biz2Id)->first();
            }

            $keepIds = array_values(array_filter([$firstBiz?->id, $secondBiz?->id]));

            if ($keepIds !== []) {
                DB::table('business_profiles')
                    ->whereNotIn('id', $keepIds)
                    ->where('status', 'approved')
                    ->update([
                        'status' => 'rejected',
                        'rejection_reason' => 'Dinonaktifkan dari tampilan katalog demo.',
                    ]);

                if ($firstBiz && $secondBiz) {
                    $reassignedProducts = DB::table('products')
                        ->whereNotIn('business_id', $keepIds)
                        ->where('status', 'active')
                        ->whereNull('deleted_at')
                        ->orderBy('id')
                        ->get(['id', 'category_id']);

                    $drinkCatId = DB::table('categories')->where('slug', 'minuman')->value('id');
                    $foodCatId = DB::table('categories')->where('slug', 'makanan-kue')->value('id');

                    foreach ($reassignedProducts as $index => $prod) {
                        $targetBizId = in_array($prod->category_id, [$drinkCatId, $foodCatId], true) || ($index % 2 === 1)
                            ? $secondBiz->id
                            : $firstBiz->id;

                        DB::table('products')->where('id', $prod->id)->update([
                            'business_id' => $targetBizId,
                        ]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        // Pembersihan data UAT bersifat satu arah.
    }
};
