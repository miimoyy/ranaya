<?php

namespace Database\Seeders;

use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\DemandOffer;
use App\Models\DemandRequest;
use App\Models\FinancialTransaction;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderItem;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\ProductBundleItem;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\User;
use App\Models\UserAddress;
use App\Models\Voucher;
use App\Notifications\SystemNotification;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $categories = collect([
            ['name' => 'Hampers & Hadiah', 'slug' => 'hampers-hadiah', 'icon' => 'gift'],
            ['name' => 'Makanan & Kue', 'slug' => 'makanan-kue', 'icon' => 'cake'],
            ['name' => 'Kemasan & Cetak', 'slug' => 'kemasan-cetak', 'icon' => 'box'],
            ['name' => 'Kerajinan', 'slug' => 'kerajinan', 'icon' => 'scissors'],
            ['name' => 'Minuman', 'slug' => 'minuman', 'icon' => 'utensils'],
            ['name' => 'Dekorasi & Pesta', 'slug' => 'dekorasi-pesta', 'icon' => 'flower-2'],
        ])->mapWithKeys(fn (array $data): array => [
            $data['slug'] => Category::create($data),
        ]);

        $admin = User::create([
            'name' => 'Admin RANAYA',
            'email' => 'admin@ranaya.id',
            'role' => User::ROLE_ADMIN,
            'admin_permissions' => ['super', 'verification', 'finance', 'moderation'],
            'phone' => '081200000001',
            'password' => 'password',
            'email_verified_at' => now(),
        ]);

        $ani = User::create([
            'name' => 'Bu Ani',
            'email' => 'customer@ranaya.id',
            'role' => User::ROLE_CUSTOMER,
            'phone' => '081200000002',
            'password' => 'password',
            'email_verified_at' => now(),
        ]);

        $businesses = collect([
            [
                'email' => 'umkm@ranaya.id',
                'owner' => 'Rina Kartika',
                'name' => 'Rina Hampers',
                'category' => 'hampers-hadiah',
                'status' => BusinessProfile::STATUS_APPROVED,
                'margin' => 35,
                'city' => 'Bogor Tengah',
                'description' => 'Hampers custom untuk kantor, keluarga, dan acara spesial. Isi bisa disesuaikan dengan budget dan kebutuhan.',
                'address' => 'Jl. Pajajaran No. 12, Bogor Tengah',
                'phone' => '081311110001',
                'lat' => -6.5948,
                'lng' => 106.7900,
                'provider' => 'BCA',
                'account' => '1234567890',
                'holder' => 'Rina Kartika',
            ],
            [
                'email' => 'umkm2@ranaya.id',
                'owner' => 'Arif Santoso',
                'name' => 'Kopi & Kue Cipaku',
                'category' => 'minuman',
                'status' => BusinessProfile::STATUS_APPROVED,
                'margin' => 40,
                'city' => 'Bogor Selatan',
                'description' => 'Kopi sangrai petani Cipaku, kudapan rumahan segar, dan kerajinan bambu lokal Bogor.',
                'address' => 'Jl. Cipaku Indah No. 9, Bogor Selatan',
                'phone' => '081322220002',
                'lat' => -6.6200,
                'lng' => 106.8100,
                'provider' => 'Mandiri',
                'account' => '9876543210',
                'holder' => 'Arif Santoso',
            ],
        ])->mapWithKeys(function (array $data) use ($categories): array {
            $user = User::create([
                'name' => $data['owner'],
                'email' => $data['email'],
                'role' => User::ROLE_UMKM,
                'phone' => $data['phone'],
                'password' => 'password',
                'email_verified_at' => now(),
            ]);

            $business = BusinessProfile::create([
                'user_id' => $user->id,
                'category_id' => $categories[$data['category']]->id,
                'name' => $data['name'],
                'slug' => Str::slug($data['name']),
                'description' => $data['description'],
                'address' => $data['address'],
                'city' => $data['city'],
                'phone' => $data['phone'],
                'latitude' => $data['lat'],
                'longitude' => $data['lng'],
                'payment_provider' => $data['provider'],
                'payment_account_number' => $data['account'],
                'payment_account_holder' => $data['holder'],
                'status' => $data['status'],
                'approved_at' => now()->subDays(40),
                'saran_harga_aktif' => true,
                'target_margin' => $data['margin'],
            ]);

            return [$data['email'] => $business];
        });

        $sourceImages = [
            'hampers-hadiah' => 'images/catalog/hampers.svg',
            'makanan-kue' => 'images/catalog/cake.svg',
            'kemasan-cetak' => 'images/catalog/packaging.svg',
            'kerajinan' => 'images/catalog/craft.svg',
            'minuman' => 'images/catalog/drinks.svg',
            'dekorasi-pesta' => 'images/catalog/party.svg',
        ];

        $imageByCategory = [];

        foreach ($sourceImages as $slug => $relativePath) {
            $sourceFile = public_path($relativePath);
            $targetPath = 'products/demo-'.basename($relativePath);

            if (is_file($sourceFile)) {
                Storage::disk('public')->put($targetPath, file_get_contents($sourceFile) ?: '');
            }

            $imageByCategory[$slug] = $targetPath;
        }

        $productData = [
            'umkm@ranaya.id' => [
                ['name' => 'Hampers Kopi Lokal', 'category' => 'hampers-hadiah', 'cost' => 85000, 'price' => 150000, 'stock' => 20, 'description' => 'Hampers berisi kopi robusta lokal 250g, cangkir keramik, dan kartu ucapan. Kemasan box kraft dengan pita satin.'],
                ['name' => 'Hampers Snack Premium', 'category' => 'hampers-hadiah', 'cost' => 65000, 'price' => 120000, 'stock' => 15, 'description' => 'Paket snack pilihan dalam box premium. Cocok untuk hadiah keluarga dan rekan kerja.'],
                ['name' => 'Hampers Batik Mini', 'category' => 'hampers-hadiah', 'cost' => 90000, 'price' => 165000, 'stock' => 10, 'description' => 'Hampers dengan kain batik mini Bogor, gantungan kunci, dan camilan lokal.'],
                ['name' => 'Hampers Custom Logo', 'category' => 'hampers-hadiah', 'cost' => 110000, 'price' => 195000, 'stock' => 8, 'description' => 'Hampers korporat dengan logo instansi. Isi dapat disesuaikan sesuai tema acara.'],
                ['name' => 'Paket Box Hampers 10 pcs', 'category' => 'kemasan-cetak', 'cost' => 30000, 'price' => 50000, 'stock' => 50, 'description' => 'Box hampers kraft tebal dengan pita dan sekat. Satu paket berisi 10 box.'],
                ['name' => 'Paket Dekorasi Meja Ulang Tahun', 'category' => 'dekorasi-pesta', 'cost' => 120000, 'price' => 225000, 'stock' => 10, 'description' => 'Dekorasi meja lengkap dengan balon pastel, backdrop mini, dan banner ucapan.'],
            ],
            'umkm2@ranaya.id' => [
                ['name' => 'Kopi Robusta Cipaku 250g', 'category' => 'minuman', 'cost' => 35000, 'price' => 55000, 'stock' => 40, 'description' => 'Biji kopi robusta dari petani Cipaku, disangrai medium. Profil rasa kuat dan cokelat.'],
                ['name' => 'Arabika Puncak 200g', 'category' => 'minuman', 'cost' => 55000, 'price' => 85000, 'stock' => 30, 'description' => 'Arabika dataran tinggi Puncak dengan catatan rasa fruity dan keasaman seimbang.'],
                ['name' => 'Cold Brew Botol 1L', 'category' => 'minuman', 'cost' => 25000, 'price' => 45000, 'stock' => 12, 'description' => 'Cold brew siap minum, diseduh 18 jam. Simpan di kulkas, tahan 5 hari.'],
                ['name' => 'Kue Lapis Bogor Cipaku', 'category' => 'makanan-kue', 'cost' => 45000, 'price' => 75000, 'stock' => 25, 'description' => 'Kue lapis talas lembut khas Bogor, dibuat fresh setiap pagi.'],
                ['name' => 'Brownies Fudgy Cipaku', 'category' => 'makanan-kue', 'cost' => 40000, 'price' => 70000, 'stock' => 20, 'description' => 'Brownies cokelat pekat dengan tekstur fudgy. Cocok untuk hadiah dan acara.'],
                ['name' => 'Tas Anyaman Pandan Bogor', 'category' => 'kerajinan', 'cost' => 45000, 'price' => 85000, 'stock' => 12, 'description' => 'Tas anyaman pandan buatan pengrajin lokal Bogor. Unik, ringan, dan rapi.'],
            ],
        ];

        /** @var Collection<string, Product> $products */
        $products = collect();

        foreach ($productData as $email => $rows) {
            $business = $businesses[$email];

            foreach ($rows as $row) {
                $product = Product::create([
                    'business_id' => $business->id,
                    'category_id' => $categories[$row['category']]->id,
                    'name' => $row['name'],
                    'description' => $row['description'],
                    'cost_price' => $row['cost'],
                    'price' => $row['price'],
                    'stock' => $row['stock'],
                    'status' => $row['status'] ?? Product::STATUS_ACTIVE,
                ]);

                $product->images()->create([
                    'path' => $imageByCategory[$row['category']],
                    'sort_order' => 0,
                ]);

                InventoryMovement::create([
                    'product_id' => $product->id,
                    'business_id' => $business->id,
                    'type' => InventoryMovement::TYPE_IN,
                    'quantity' => $row['stock'],
                    'note' => 'Stok awal produk',
                    'created_at' => now()->subDays(45),
                    'updated_at' => now()->subDays(45),
                ]);

                $products[$row['name']] = $product;
            }
        }

        // Minimal 1 produk bervarian pada masing-masing UMKM
        if ($hampersKopi = $products['Hampers Kopi Lokal'] ?? null) {
            ProductVariant::create([
                'product_id' => $hampersKopi->id,
                'name' => 'Box Reguler (250g)',
                'sku' => 'HKL-REG',
                'price' => 150000,
                'stock' => 12,
                'is_active' => true,
            ]);
            ProductVariant::create([
                'product_id' => $hampersKopi->id,
                'name' => 'Box Eksklusif (+Tumbler)',
                'sku' => 'HKL-EKS',
                'price' => 215000,
                'stock' => 8,
                'is_active' => true,
            ]);
        }

        if ($kopiCipaku = $products['Kopi Robusta Cipaku 250g'] ?? null) {
            ProductVariant::create([
                'product_id' => $kopiCipaku->id,
                'name' => 'Giling Halus (Tubruk/Espresso)',
                'sku' => 'KRC-HALUS',
                'price' => 55000,
                'stock' => 25,
                'is_active' => true,
            ]);
            ProductVariant::create([
                'product_id' => $kopiCipaku->id,
                'name' => 'Biji Utuh (Whole Bean)',
                'sku' => 'KRC-BEAN',
                'price' => 58000,
                'stock' => 15,
                'is_active' => true,
            ]);
        }

        $hampersRequest = DemandRequest::create([
            'user_id' => $ani->id,
            'category_id' => $categories['hampers-hadiah']->id,
            'title' => '100 hampers untuk acara kantor',
            'description' => 'Butuh 100 hampers untuk acara gathering kantor. Isi: kopi lokal, camilan, dan kartu ucapan.',
            'quantity' => 100,
            'max_budget' => 15000000,
            'deadline' => now()->addDays(7),
            'city' => 'Bogor Tengah',
            'status' => DemandRequest::STATUS_OPEN,
        ]);

        DemandOffer::create([
            'demand_request_id' => $hampersRequest->id,
            'business_id' => $businesses['umkm@ranaya.id']->id,
            'price' => 14500000,
            'estimated_days' => 5,
            'notes' => 'Harga termasuk box, pita, dan kartu ucapan. Produksi 5 hari kerja.',
            'status' => DemandOffer::STATUS_OFFERED,
        ]);

        $completedOrders = [
            ['code' => 'RNY-DEMO-01', 'email' => 'umkm@ranaya.id', 'days' => 2, 'items' => [['name' => 'Hampers Kopi Lokal', 'qty' => 2], ['name' => 'Hampers Snack Premium', 'qty' => 1]]],
            ['code' => 'RNY-DEMO-02', 'email' => 'umkm@ranaya.id', 'days' => 5, 'items' => [['name' => 'Hampers Batik Mini', 'qty' => 2]]],
            ['code' => 'RNY-DEMO-03', 'email' => 'umkm2@ranaya.id', 'days' => 4, 'items' => [['name' => 'Kopi Robusta Cipaku 250g', 'qty' => 3], ['name' => 'Arabika Puncak 200g', 'qty' => 2]]],
            ['code' => 'RNY-DEMO-04', 'email' => 'umkm2@ranaya.id', 'days' => 8, 'items' => [['name' => 'Kue Lapis Bogor Cipaku', 'qty' => 2], ['name' => 'Brownies Fudgy Cipaku', 'qty' => 1]]],
        ];

        foreach ($completedOrders as $config) {
            $business = $businesses[$config['email']];
            $createdAt = now()->subDays($config['days'])->setTime(10, 0);
            $items = collect($config['items'])->map(function (array $row) use ($products): array {
                $product = $products[$row['name']];

                return [
                    'product' => $product,
                    'qty' => $row['qty'],
                    'subtotal' => (float) $product->price * $row['qty'],
                ];
            });

            $total = $items->sum('subtotal');

            $order = Order::create([
                'user_id' => $ani->id,
                'code' => $config['code'],
                'source' => Order::SOURCE_CATALOG,
                'status' => Order::STATUS_COMPLETED,
                'payment_method' => 'transfer',
                'is_sandbox' => false,
                'payment_status' => Order::PAYMENT_PAID,
                'delivery_method' => 'pickup',
                'total' => $total,
                'completed_at' => $createdAt->copy()->addDays(2),
            ]);

            $order->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt->copy()->addDays(2)])->save();

            foreach ($items as $item) {
                $orderItem = OrderItem::create([
                    'order_id' => $order->id,
                    'business_id' => $business->id,
                    'product_id' => $item['product']->id,
                    'name' => $item['product']->name,
                    'quantity' => $item['qty'],
                    'price' => $item['product']->price,
                    'subtotal' => $item['subtotal'],
                ]);

                $orderItem->forceFill([
                    'created_at' => $order->completed_at,
                    'updated_at' => $order->completed_at,
                ])->save();

                $item['product']->increment('sold_count', $item['qty']);
            }

            OrderBusiness::create([
                'order_id' => $order->id,
                'business_id' => $business->id,
                'status' => Order::STATUS_COMPLETED,
                'payment_status' => OrderBusiness::PAYMENT_PAID,
                'platform_fee_percent' => 0,
                'platform_fee' => 0,
                'seller_net_amount' => $total,
            ]);
        }

        foreach ([
            ['code' => 'RNY-DEMO-01', 'product' => 'Hampers Kopi Lokal', 'rating' => 5, 'comment' => 'Hampers rapi, kopinya wangi, dan pelayanan ramah.'],
            ['code' => 'RNY-DEMO-02', 'product' => 'Hampers Batik Mini', 'rating' => 4, 'comment' => 'Kemasan cantik, cocok untuk bingkisan resmi.'],
            ['code' => 'RNY-DEMO-03', 'product' => 'Kopi Robusta Cipaku 250g', 'rating' => 5, 'comment' => 'Kopi robusta Cipaku mantap dan fresh roast.'],
        ] as $rev) {
            $ord = Order::query()->where('code', $rev['code'])->first();
            $prod = $products[$rev['product']] ?? null;
            if (! $ord || ! $prod) {
                continue;
            }
            Review::create([
                'order_id' => $ord->id,
                'product_id' => $prod->id,
                'business_id' => $prod->business_id,
                'user_id' => $ord->user_id,
                'rating' => $rev['rating'],
                'comment' => $rev['comment'],
                'created_at' => $ord->completed_at ?? now(),
                'updated_at' => $ord->completed_at ?? now(),
            ]);
            $avg = Review::query()->where('product_id', $prod->id)->avg('rating');
            $prod->update(['rating_avg' => $avg !== null ? round((float) $avg, 2) : 0]);
        }

        FinancialTransaction::create([
            'business_id' => $businesses['umkm@ranaya.id']->id,
            'type' => 'expense',
            'amount' => 450000,
            'description' => 'Beli box kraft dan pita satin kemasan',
            'date' => now()->subDays(10)->toDateString(),
        ]);

        FinancialTransaction::create([
            'business_id' => $businesses['umkm2@ranaya.id']->id,
            'type' => 'expense',
            'amount' => 300000,
            'description' => 'Biji kopi hijau & bahan kue mingguan',
            'date' => now()->subDays(7)->toDateString(),
        ]);

        PlatformSetting::setValue('platform_fee_percent', 0);
        PlatformSetting::setValue('shipping_base_fee', 8000);
        PlatformSetting::setValue('shipping_per_km_fee', 2000);
        PlatformSetting::setValue('platform_bank_name', 'BCA');
        PlatformSetting::setValue('platform_account_number', '8800123456');
        PlatformSetting::setValue('platform_account_holder', 'PT Ranaya Ekonomi Lokal');

        UserAddress::create([
            'user_id' => $ani->id,
            'label' => 'Rumah',
            'recipient_name' => $ani->name,
            'phone' => $ani->phone ?? '081234567890',
            'address' => 'Jl. Pajajaran Indah V No. 12, Bogor Timur',
            'city' => 'Bogor',
            'latitude' => -6.6050,
            'longitude' => 106.8150,
            'is_default' => true,
        ]);

        $umkmVoucher = Voucher::create([
            'business_id' => $businesses['umkm@ranaya.id']->id,
            'code' => 'RINAHAMPERS15',
            'name' => 'Diskon Rina Hampers Rp 15.000',
            'type' => Voucher::TYPE_FIXED,
            'value' => 15000,
            'min_order' => 100000,
            'per_user_limit' => 2,
            'is_active' => true,
        ]);

        $eventVoucher = Voucher::create([
            'business_id' => null,
            'is_event' => true,
            'event_title' => 'Festival UMKM Bogor 2026',
            'event_tagline' => 'Belanja karya asli Bogor di UMKM berpartisipasi.',
            'event_badge' => 'EVENT TAHUNAN',
            'code' => 'BOGORFEST26',
            'name' => 'Diskon Festival Bogor 10%',
            'type' => Voucher::TYPE_PERCENT,
            'value' => 10,
            'max_discount' => 25000,
            'min_order' => 75000,
            'per_user_limit' => 1,
            'is_active' => true,
        ]);
        $eventVoucher->participatingBusinesses()->sync([
            $businesses['umkm@ranaya.id']->id,
            $businesses['umkm2@ranaya.id']->id,
        ]);

        $kopiProduct = $products['Kopi Robusta Cipaku 250g'] ?? null;
        $boxProduct = $products['Paket Box Hampers 10 pcs'] ?? null;
        if ($kopiProduct && $boxProduct) {
            $bundle = ProductBundle::create([
                'business_id' => $businesses['umkm@ranaya.id']->id,
                'partner_business_id' => $businesses['umkm2@ranaya.id']->id,
                'name' => 'Paket Kolaborasi Kopi & Kemasan Bogor',
                'slug' => 'paket-kolaborasi-kopi-kemasan',
                'description' => 'Kolaborasi Rina Hampers × Kopi & Kue Cipaku.',
                'bundle_price' => 95000,
                'is_active' => true,
            ]);
            ProductBundleItem::create([
                'product_bundle_id' => $bundle->id,
                'product_id' => $boxProduct->id,
                'quantity' => 1,
                'allocated_price' => 45000,
                'approval_status' => ProductBundleItem::APPROVAL_APPROVED,
                'approved_at' => now(),
            ]);
            ProductBundleItem::create([
                'product_bundle_id' => $bundle->id,
                'product_id' => $kopiProduct->id,
                'quantity' => 1,
                'allocated_price' => 50000,
                'approval_status' => ProductBundleItem::APPROVAL_APPROVED,
                'approved_at' => now(),
            ]);
        }

        $conv = Conversation::create([
            'user_id' => $ani->id,
            'business_id' => $businesses['umkm@ranaya.id']->id,
            'last_message_at' => now()->subMinutes(15),
        ]);
        $conv->messages()->create([
            'sender_id' => $ani->id,
            'body' => 'Halo Rina Hampers, apakah bisa custom kartu ucapan untuk acara kantor minggu depan?',
        ]);
        $conv->messages()->create([
            'sender_id' => $businesses['umkm@ranaya.id']->user_id,
            'body' => 'Halo Bu Ani, bisa sekali! Silakan kirim teks ucapannya lewat catatan pesanan ya.',
        ]);

        $businesses['umkm@ranaya.id']->user->notify(new SystemNotification(
            'Pesanan demo RNY-DEMO-01 selesai',
            'Ringkasan penjualan produk hampers Anda tercatat di riwayat transaksi.',
            route('umkm.orders.index'),
            'check-circle-2',
        ));

        foreach ($businesses as $b) {
            $b->syncCachedMetrics();
        }
    }
}
