<?php

namespace Database\Seeders;

use App\Models\BusinessProfile;
use App\Models\BusinessSanction;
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
use App\Models\ProductVariant;
use App\Models\Report;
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
            'phone' => '081200000001',
            'password' => 'password',
        ]);

        $ani = User::create([
            'name' => 'Bu Ani',
            'email' => 'customer@ranaya.id',
            'role' => User::ROLE_CUSTOMER,
            'phone' => '081200000002',
            'password' => 'password',
        ]);

        $budi = User::create([
            'name' => 'Pak Budi',
            'email' => 'budi@ranaya.id',
            'role' => User::ROLE_CUSTOMER,
            'phone' => '081200000003',
            'password' => 'password',
        ]);

        User::create([
            'name' => 'Tono Wijaya',
            'email' => 'tono@ranaya.id',
            'role' => User::ROLE_CUSTOMER,
            'phone' => '081200000004',
            'password' => 'password',
            'status' => User::STATUS_SUSPENDED,
            'suspension_reason' => 'Terbukti membuat pesanan fiktif berulang kali dan tidak menyelesaikan pembayaran.',
        ]);

        $businesses = collect([
            [
                'email' => 'umkm@ranaya.id', 'owner' => 'Rina Kartika', 'name' => 'Rina Hampers',
                'category' => 'hampers-hadiah', 'status' => 'approved', 'margin' => 35,
                'description' => 'Hampers custom untuk kantor, keluarga, dan acara spesial. Isi bisa disesuaikan dengan budget dan kebutuhan.',
                'address' => 'Jl. Pajajaran No. 12, Bogor Tengah', 'phone' => '081311110001',
            ],
            [
                'email' => 'ayu@ranaya.id', 'owner' => 'Ayu Lestari', 'name' => 'Hampers Ayu',
                'category' => 'hampers-hadiah', 'status' => 'approved', 'margin' => 30,
                'description' => 'Bingkisan hampers dengan kemasan rapi dan sentuhan lokal Bogor.',
                'address' => 'Jl. Baru No. 8, Bogor Barat', 'phone' => '081311110002',
            ],
            [
                'email' => 'bingkisan@ranaya.id', 'owner' => 'Dewi Anggraini', 'name' => 'Bingkisan Bogor',
                'category' => 'hampers-hadiah', 'status' => 'approved', 'margin' => 30,
                'description' => 'Spesialis hampers korporat dan paket hadiah dalam jumlah besar.',
                'address' => 'Jl. Siliwangi No. 21, Bogor Timur', 'phone' => '081311110003',
            ],
            [
                'email' => 'kue@ranaya.id', 'owner' => 'Bunga Melati', 'name' => 'Kue Bunga Bakery',
                'category' => 'makanan-kue', 'status' => 'approved', 'margin' => 40,
                'description' => 'Kue rumahan dengan bahan segar. Melayani pesanan snack box dan kue acara.',
                'address' => 'Jl. Taman Kencana No. 4, Bogor Tengah', 'phone' => '081311110004',
            ],
            [
                'email' => 'kopi@ranaya.id', 'owner' => 'Arif Cipaku', 'name' => 'Kopi Cipaku',
                'category' => 'minuman', 'status' => 'approved', 'margin' => 45,
                'description' => 'Kopi robusta dan arabika dari petani sekitar Bogor, disangrai dalam batch kecil.',
                'address' => 'Jl. Cipaku Indah No. 9, Bogor Selatan', 'phone' => '081311110005',
            ],
            [
                'email' => 'kemas@ranaya.id', 'owner' => 'Sinta Kemala', 'name' => 'Kemas Kreasi',
                'category' => 'kemasan-cetak', 'status' => 'approved', 'margin' => 25,
                'description' => 'Kemasan hampers, paper bag, dan stiker label custom untuk UMKM dan acara.',
                'address' => 'Jl. Raya Tajur No. 33, Bogor Timur', 'phone' => '081311110006',
            ],
            [
                'email' => 'anyaman@ranaya.id', 'owner' => 'Ibu Ciawi', 'name' => 'Anyaman Ciawi',
                'category' => 'kerajinan', 'status' => 'approved', 'margin' => 35,
                'description' => 'Anyaman pandan dan bambu buatan pengrajin Ciawi. Cocok untuk dekorasi dan hadiah.',
                'address' => 'Kp. Ciawi, Bogor', 'phone' => '081311110007',
            ],
            [
                'email' => 'balon@ranaya.id', 'owner' => 'Ceria Wijaya', 'name' => 'Balon Ceria Bogor',
                'category' => 'dekorasi-pesta', 'status' => 'approved', 'margin' => 40,
                'description' => 'Dekorasi balon dan paket pesta untuk ulang tahun, baby shower, dan acara kantor.',
                'address' => 'Jl. Pahlawan No. 17, Bogor', 'phone' => '081311110008',
            ],
            [
                'email' => 'roti@ranaya.id', 'owner' => 'Sari Roti Sore', 'name' => 'Roti Sore',
                'category' => 'makanan-kue', 'status' => 'pending', 'margin' => 30,
                'description' => 'Roti manis dan pastry yang dipanggang sore hari.',
                'address' => 'Jl. Merdeka No. 55, Bogor', 'phone' => '081311110009',
            ],
            [
                'email' => 'rajut@ranaya.id', 'owner' => 'Nina Rajut', 'name' => 'Rajut Ciapus',
                'category' => 'kerajinan', 'status' => 'rejected', 'margin' => 30,
                'description' => 'Rajutan tangan untuk tas dan aksesori.',
                'address' => 'Ciapus, Bogor', 'phone' => '081311110010',
            ],
        ])->mapWithKeys(function (array $data) use ($categories): array {
            $user = User::create([
                'name' => $data['owner'],
                'email' => $data['email'],
                'role' => User::ROLE_UMKM,
                'phone' => $data['phone'],
                'password' => 'password',
            ]);

            $business = BusinessProfile::create([
                'user_id' => $user->id,
                'category_id' => $categories[$data['category']]->id,
                'name' => $data['name'],
                'slug' => Str::slug($data['name']),
                'description' => $data['description'],
                'address' => $data['address'],
                'city' => 'Bogor',
                'phone' => $data['phone'],
                'status' => $data['status'],
                'approved_at' => $data['status'] === 'approved' ? now()->subDays(40) : null,
                'rejection_reason' => $data['status'] === 'rejected' ? 'Alamat usaha belum lengkap dan foto produk belum tersedia. Mohon perbaiki lalu ajukan ulang.' : null,
                'saran_harga_aktif' => true,
                'target_margin' => $data['margin'],
            ]);

            return [$data['email'] => $business];
        });

        $coordinates = [
            'umkm@ranaya.id' => [-6.5948, 106.7900],
            'ayu@ranaya.id' => [-6.5985, 106.7820],
            'bingkisan@ranaya.id' => [-6.6100, 106.8000],
            'kue@ranaya.id' => [-6.5900, 106.8060],
            'kopi@ranaya.id' => [-6.6200, 106.8100],
            'kemas@ranaya.id' => [-6.6000, 106.8200],
            'anyaman@ranaya.id' => [-6.6500, 106.8300],
            'balon@ranaya.id' => [-6.5850, 106.7950],
            'roti@ranaya.id' => [-6.5920, 106.8000],
            'rajut@ranaya.id' => [-6.6400, 106.8000],
        ];

        foreach ($coordinates as $email => [$latitude, $longitude]) {
            $businesses[$email]?->update([
                'latitude' => $latitude,
                'longitude' => $longitude,
            ]);
        }

        $paymentDetails = [
            'umkm@ranaya.id' => ['BCA', '1234567890', 'Rina Kartika'],
            'ayu@ranaya.id' => ['BRI', '0987654321', 'Ayu Lestari'],
            'bingkisan@ranaya.id' => ['Mandiri', '1122334455', 'Dewi Anggraini'],
            'kue@ranaya.id' => ['DANA', '081311110004', 'Bunga Melati'],
            'kopi@ranaya.id' => ['BCA', '5566778899', 'Arif Cipaku'],
            'kemas@ranaya.id' => ['GoPay', '081311110006', 'Sinta Kemala'],
            'anyaman@ranaya.id' => ['BRI', '3344556677', 'Ibu Ciawi'],
            'balon@ranaya.id' => ['OVO', '081311110008', 'Ceria Wijaya'],
        ];

        foreach ($paymentDetails as $email => [$provider, $accountNumber, $accountHolder]) {
            $businesses[$email]?->update([
                'payment_provider' => $provider,
                'payment_account_number' => $accountNumber,
                'payment_account_holder' => $accountHolder,
            ]);
        }

        $suspendedOwner = User::create([
            'name' => 'Maya Sari',
            'email' => 'dapur@ranaya.id',
            'role' => User::ROLE_UMKM,
            'phone' => '081311110011',
            'password' => 'password',
            'status' => User::STATUS_ACTIVE,
        ]);

        $suspendedBusiness = BusinessProfile::create([
            'user_id' => $suspendedOwner->id,
            'category_id' => $categories['makanan-kue']->id,
            'name' => 'Dapur Bumi',
            'slug' => 'dapur-bumi',
            'description' => 'Katering rumahan dan kue basah untuk acara kantor.',
            'address' => 'Jl. Ahmad Yani No. 40, Bogor Tengah',
            'city' => 'Bogor',
            'phone' => '081311110011',
            'latitude' => -6.5970,
            'longitude' => 106.8120,
            'status' => BusinessProfile::STATUS_SUSPENDED,
            'suspension_reason' => 'Terbukti mengirim produk tidak sesuai pesanan dan tidak menanggapi keluhan customer.',
            'suspended_at' => now()->subDays(3),
            'approved_at' => now()->subDays(60),
            'saran_harga_aktif' => true,
            'target_margin' => 30,
        ]);

        BusinessSanction::create([
            'business_id' => $suspendedBusiness->id,
            'admin_id' => $admin->id,
            'type' => BusinessSanction::TYPE_SUSPEND,
            'reason' => 'Terbukti mengirim produk tidak sesuai pesanan dan tidak menanggapi keluhan customer.',
            'created_at' => now()->subDays(3),
            'updated_at' => now()->subDays(3),
        ]);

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
                ['name' => 'Hampers Custom Logo', 'category' => 'hampers-hadiah', 'cost' => 110000, 'price' => 195000, 'stock' => 3, 'description' => 'Hampers korporat dengan logo instansi. Minimal pemesanan 10 kotak, isi dapat disesuaikan.'],
            ],
            'ayu@ranaya.id' => [
                ['name' => 'Hampers Ayu Klasik', 'category' => 'hampers-hadiah', 'cost' => 70000, 'price' => 125000, 'stock' => 14, 'description' => 'Hampers klasik dengan camilan lokal, teh, dan kemasan rapi.'],
                ['name' => 'Hampers Kue Kering', 'category' => 'hampers-hadiah', 'cost' => 55000, 'price' => 99000, 'stock' => 18, 'description' => 'Tiga jenis kue kering dalam toples kaca, dibungkus box eksklusif.'],
            ],
            'bingkisan@ranaya.id' => [
                ['name' => 'Paket Bingkisan Kantor', 'category' => 'hampers-hadiah', 'cost' => 95000, 'price' => 175000, 'stock' => 25, 'description' => 'Paket bingkisan untuk acara kantor. Bisa custom isi dan kartu ucapan.'],
                ['name' => 'Hampers Ramadan', 'category' => 'hampers-hadiah', 'cost' => 120000, 'price' => 210000, 'stock' => 12, 'description' => 'Hampers musiman berisi kurma, sirup, dan camilan. Tersedia saat Ramadan.'],
            ],
            'kue@ranaya.id' => [
                ['name' => 'Kue Lapis Bogor', 'category' => 'makanan-kue', 'cost' => 45000, 'price' => 75000, 'stock' => 25, 'description' => 'Kue lapis legendaris Bogor, dibuat fresh setiap pagi. Satu loyang cukup untuk 12 potong.'],
                ['name' => 'Bolu Pandan Gula Melaka', 'category' => 'makanan-kue', 'cost' => 35000, 'price' => 60000, 'stock' => 18, 'description' => 'Bolu lembut dengan aroma pandan dan gula melaka. Tanpa pengawet.'],
                ['name' => 'Brownies Fudgy', 'category' => 'makanan-kue', 'cost' => 40000, 'price' => 70000, 'stock' => 20, 'description' => 'Brownies cokelat pekat dengan tekstur fudgy. Cocok untuk hadiah dan acara.'],
            ],
            'kopi@ranaya.id' => [
                ['name' => 'Kopi Robusta Cipaku 250g', 'category' => 'minuman', 'cost' => 35000, 'price' => 55000, 'stock' => 40, 'description' => 'Biji kopi robusta dari petani Cipaku, disangrai medium. Profil rasa kuat dan sedikit pahit.'],
                ['name' => 'Arabika Puncak 200g', 'category' => 'minuman', 'cost' => 55000, 'price' => 85000, 'stock' => 30, 'description' => 'Arabika dataran tinggi Puncak dengan catatan rasa fruity dan keasaman seimbang.'],
                ['name' => 'Cold Brew Botol 1L', 'category' => 'minuman', 'cost' => 25000, 'price' => 45000, 'stock' => 4, 'description' => 'Cold brew siap minum, diseduh 18 jam. Simpan di kulkas, tahan 5 hari.'],
            ],
            'kemas@ranaya.id' => [
                ['name' => 'Paket Box Hampers 10 pcs', 'category' => 'kemasan-cetak', 'cost' => 30000, 'price' => 50000, 'stock' => 50, 'description' => 'Box hampers kraft tebal dengan pita dan sekat. Satu paket berisi 10 box.'],
                ['name' => 'Paper Bag Custom 50 pcs', 'category' => 'kemasan-cetak', 'cost' => 60000, 'price' => 95000, 'stock' => 30, 'description' => 'Paper bag custom logo, kertas kraft 150gsm. Minimal 50 pcs per desain.'],
                ['name' => 'Stiker Label Custom 100 pcs', 'category' => 'kemasan-cetak', 'cost' => 25000, 'price' => 45000, 'stock' => 100, 'description' => 'Stiker label bulat atau persegi, cetak digital full color. Cocok untuk kemasan produk.'],
            ],
            'anyaman@ranaya.id' => [
                ['name' => 'Tas Anyaman Pandan', 'category' => 'kerajinan', 'cost' => 45000, 'price' => 85000, 'stock' => 12, 'description' => 'Tas anyaman pandan buatan pengrajin Ciawi. Unik, ringan, dan cocok untuk hadiah.'],
                ['name' => 'Tempat Tisu Anyaman', 'category' => 'kerajinan', 'cost' => 20000, 'price' => 38000, 'stock' => 20, 'description' => 'Tempat tisu dari anyaman bambu, finishing halus.'],
                ['name' => 'Keranjang Buah', 'category' => 'kerajinan', 'cost' => 60000, 'price' => 110000, 'stock' => 8, 'description' => 'Keranjang buah anyaman dengan pegangan kuat. Cocok untuk parcel dan dekorasi.', 'status' => 'inactive'],
            ],
            'balon@ranaya.id' => [
                ['name' => 'Paket Balon Pastel 1 Set', 'category' => 'dekorasi-pesta', 'cost' => 75000, 'price' => 150000, 'stock' => 15, 'description' => 'Satu set balon warna pastel, termasuk pompa dan pita. Cocok untuk dekorasi rumahan.'],
                ['name' => 'Dekorasi Meja Ulang Tahun', 'category' => 'dekorasi-pesta', 'cost' => 120000, 'price' => 225000, 'stock' => 10, 'description' => 'Dekorasi meja lengkap dengan balon, backdrop kecil, dan banner nama.'],
                ['name' => 'Balloon Arch Kit', 'category' => 'dekorasi-pesta', 'cost' => 90000, 'price' => 175000, 'stock' => 12, 'description' => 'Kit balon arch untuk pintu masuk acara. Termasuk panduan pemasangan.'],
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
                    'status' => $row['status'] ?? 'active',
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

        $hampersRequest = DemandRequest::create([
            'user_id' => $ani->id,
            'category_id' => $categories['hampers-hadiah']->id,
            'title' => '100 hampers untuk acara kantor',
            'description' => 'Butuh 100 hampers untuk acara gathering kantor. Isi: kopi lokal, camilan, dan kartu ucapan. Mohon sertakan kemasan dengan logo perusahaan (file menyusul).',
            'quantity' => 100,
            'max_budget' => 15000000,
            'deadline' => now()->addDays(7),
            'city' => 'Bogor',
            'status' => DemandRequest::STATUS_OPEN,
        ]);

        $hampersRequest->forceFill(['created_at' => now()->subHours(6), 'updated_at' => now()->subHours(6)])->save();

        DemandOffer::create([
            'demand_request_id' => $hampersRequest->id,
            'business_id' => $businesses['umkm@ranaya.id']->id,
            'price' => 14500000,
            'estimated_days' => 7,
            'notes' => 'Harga termasuk box, pita, dan kartu ucapan. Logo perusahaan bisa dicetak pada kartu. Produksi 5 hari kerja.',
            'status' => DemandOffer::STATUS_OFFERED,
        ]);

        DemandOffer::create([
            'demand_request_id' => $hampersRequest->id,
            'business_id' => $businesses['ayu@ranaya.id']->id,
            'price' => 13800000,
            'estimated_days' => 9,
            'notes' => 'Harga lebih ringan dengan isi camilan lokal. Estimasi 9 hari karena menunggu bahan kemasan.',
            'status' => DemandOffer::STATUS_OFFERED,
        ]);

        DemandOffer::create([
            'demand_request_id' => $hampersRequest->id,
            'business_id' => $businesses['bingkisan@ranaya.id']->id,
            'price' => 14950000,
            'estimated_days' => 6,
            'notes' => 'Siap produksi cepat. Termasuk cetak logo pada box dan kartu ucapan.',
            'status' => DemandOffer::STATUS_OFFERED,
        ]);

        $snackRequest = DemandRequest::create([
            'user_id' => $ani->id,
            'category_id' => $categories['makanan-kue']->id,
            'title' => '200 snack box untuk rapat divisi',
            'description' => 'Snack box berisi kue basah dan air mineral. Dikirim ke kantor di Bogor Tengah pagi hari.',
            'quantity' => 200,
            'max_budget' => 5000000,
            'deadline' => now()->addDays(10),
            'city' => 'Bogor',
            'status' => DemandRequest::STATUS_OPEN,
        ]);

        DemandOffer::create([
            'demand_request_id' => $snackRequest->id,
            'business_id' => $businesses['kue@ranaya.id']->id,
            'price' => 4600000,
            'estimated_days' => 5,
            'notes' => 'Isi 2 kue basah + air mineral. Bisa disesuaikan dengan permintaan.',
            'status' => DemandOffer::STATUS_OFFERED,
        ]);

        $partyRequest = DemandRequest::create([
            'user_id' => $budi->id,
            'category_id' => $categories['dekorasi-pesta']->id,
            'title' => 'Paket dekorasi ulang tahun anak',
            'description' => 'Tema warna pastel, perlu balon arch di pintu masuk dan dekorasi meja kue.',
            'quantity' => 1,
            'max_budget' => 2000000,
            'deadline' => now()->addDays(14),
            'city' => 'Bogor',
            'status' => DemandRequest::STATUS_OPEN,
        ]);

        DemandOffer::create([
            'demand_request_id' => $partyRequest->id,
            'business_id' => $businesses['balon@ranaya.id']->id,
            'price' => 1800000,
            'estimated_days' => 3,
            'notes' => 'Termasuk pemasangan dan pengambilan kembali setelah acara.',
            'status' => DemandOffer::STATUS_OFFERED,
        ]);

        $packagingRequest = DemandRequest::create([
            'user_id' => $budi->id,
            'category_id' => $categories['kemasan-cetak']->id,
            'title' => '50 goodie bag seminar',
            'description' => 'Paper bag custom logo seminar, ukuran sedang, warna natural.',
            'quantity' => 50,
            'max_budget' => 3000000,
            'deadline' => now()->addDays(5),
            'city' => 'Bogor',
            'status' => DemandRequest::STATUS_OPEN,
        ]);

        DemandOffer::create([
            'demand_request_id' => $packagingRequest->id,
            'business_id' => $businesses['kemas@ranaya.id']->id,
            'price' => 2900000,
            'estimated_days' => 5,
            'notes' => 'Harga termasuk cetak satu warna dan tali rami.',
            'status' => DemandOffer::STATUS_OFFERED,
        ]);

        $completedDemand = DemandRequest::create([
            'user_id' => $ani->id,
            'category_id' => $categories['hampers-hadiah']->id,
            'title' => '30 hampers lebaran',
            'description' => 'Hampers lebaran untuk keluarga besar. Isi kurma dan kue kering.',
            'quantity' => 30,
            'max_budget' => 4500000,
            'deadline' => now()->subDays(10),
            'city' => 'Bogor',
            'status' => DemandRequest::STATUS_COMPLETED,
        ]);

        $acceptedOffer = DemandOffer::create([
            'demand_request_id' => $completedDemand->id,
            'business_id' => $businesses['umkm@ranaya.id']->id,
            'price' => 4200000,
            'estimated_days' => 7,
            'notes' => 'Harga termasuk kemasan dan kartu ucapan.',
            'status' => DemandOffer::STATUS_ACCEPTED,
        ]);

        $completedDemand->forceFill(['created_at' => now()->subDays(25), 'updated_at' => now()->subDays(18)])->save();

        $demandOrder = Order::create([
            'user_id' => $ani->id,
            'demand_request_id' => $completedDemand->id,
            'demand_offer_id' => $acceptedOffer->id,
            'code' => 'RNY-DEMO-D01',
            'source' => Order::SOURCE_DEMAND,
            'status' => Order::STATUS_COMPLETED,
            'payment_method' => 'transfer',
            'payment_status' => 'paid',
            'delivery_method' => 'delivery',
            'shipping_address' => 'Jl. Pajajaran No. 20, Bogor Tengah',
            'total' => 4215000,
            'deadline' => now()->subDays(10),
            'notes' => 'Titip di resepsionis.',
            'completed_at' => now()->subDays(12),
        ]);

        $demandOrder->forceFill(['created_at' => now()->subDays(18), 'updated_at' => now()->subDays(12)])->save();

        $demandItem = OrderItem::create([
            'order_id' => $demandOrder->id,
            'business_id' => $businesses['umkm@ranaya.id']->id,
            'product_id' => null,
            'name' => '30 hampers lebaran',
            'quantity' => 30,
            'price' => 140000,
            'subtotal' => 4200000,
        ]);

        $demandItem->forceFill([
            'created_at' => $demandOrder->completed_at,
            'updated_at' => $demandOrder->completed_at,
        ])->save();

        OrderBusiness::create([
            'order_id' => $demandOrder->id,
            'business_id' => $businesses['umkm@ranaya.id']->id,
            'status' => Order::STATUS_COMPLETED,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
            'shipping_fee' => 15000,
        ]);

        $completedOrders = [
            ['code' => 'RNY-DEMO-01', 'email' => 'umkm@ranaya.id', 'days' => 2, 'items' => [['name' => 'Hampers Kopi Lokal', 'qty' => 2], ['name' => 'Hampers Snack Premium', 'qty' => 1]]],
            ['code' => 'RNY-DEMO-02', 'email' => 'umkm@ranaya.id', 'days' => 5, 'items' => [['name' => 'Hampers Batik Mini', 'qty' => 2]]],
            ['code' => 'RNY-DEMO-03', 'email' => 'umkm@ranaya.id', 'days' => 9, 'items' => [['name' => 'Hampers Kopi Lokal', 'qty' => 3], ['name' => 'Hampers Custom Logo', 'qty' => 1]]],
            ['code' => 'RNY-DEMO-04', 'email' => 'umkm@ranaya.id', 'days' => 14, 'items' => [['name' => 'Hampers Snack Premium', 'qty' => 2]]],
            ['code' => 'RNY-DEMO-05', 'email' => 'umkm@ranaya.id', 'days' => 21, 'items' => [['name' => 'Hampers Kopi Lokal', 'qty' => 1], ['name' => 'Hampers Batik Mini', 'qty' => 1]]],
            ['code' => 'RNY-DEMO-06', 'email' => 'kue@ranaya.id', 'days' => 3, 'items' => [['name' => 'Kue Lapis Bogor', 'qty' => 4], ['name' => 'Brownies Fudgy', 'qty' => 2]]],
            ['code' => 'RNY-DEMO-07', 'email' => 'kue@ranaya.id', 'days' => 11, 'items' => [['name' => 'Bolu Pandan Gula Melaka', 'qty' => 3]]],
            ['code' => 'RNY-DEMO-08', 'email' => 'kopi@ranaya.id', 'days' => 4, 'items' => [['name' => 'Kopi Robusta Cipaku 250g', 'qty' => 5], ['name' => 'Arabika Puncak 200g', 'qty' => 2]]],
            ['code' => 'RNY-DEMO-09', 'email' => 'kopi@ranaya.id', 'days' => 16, 'items' => [['name' => 'Arabika Puncak 200g', 'qty' => 4]]],
            ['code' => 'RNY-DEMO-10', 'email' => 'balon@ranaya.id', 'days' => 7, 'items' => [['name' => 'Paket Balon Pastel 1 Set', 'qty' => 2]]],
            ['code' => 'RNY-DEMO-11', 'email' => 'kemas@ranaya.id', 'days' => 6, 'items' => [['name' => 'Paket Box Hampers 10 pcs', 'qty' => 3]]],
            ['code' => 'RNY-DEMO-12', 'email' => 'anyaman@ranaya.id', 'days' => 13, 'items' => [['name' => 'Tas Anyaman Pandan', 'qty' => 2]]],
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
                'payment_status' => 'paid',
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
            }

            OrderBusiness::create([
                'order_id' => $order->id,
                'business_id' => $business->id,
                'status' => Order::STATUS_COMPLETED,
                'payment_status' => OrderBusiness::PAYMENT_PAID,
            ]);
        }

        $reviewRows = [
            ['code' => 'RNY-DEMO-01', 'rating' => 5, 'comment' => 'Hampers rapi, kopinya wangi, dan pengiriman tepat waktu. Puas sekali.'],
            ['code' => 'RNY-DEMO-02', 'rating' => 4, 'comment' => 'Kemasan cantik. Isi hampers sedikit lebih kecil dari perkiraan, tapi tetap memuaskan.'],
            ['code' => 'RNY-DEMO-06', 'rating' => 5, 'comment' => 'Kue lapisnya lembut dan brownies-nya fudgy. Pasti pesan lagi.'],
            ['code' => 'RNY-DEMO-08', 'rating' => 5, 'comment' => 'Kopi robusta Cipaku mantap, cocok untuk stok kantor.'],
            ['code' => 'RNY-DEMO-10', 'rating' => 4, 'comment' => 'Balon sesuai tema pastel dan pemasangannya rapi.'],
            ['code' => 'RNY-DEMO-12', 'rating' => 5, 'comment' => 'Tas anyamannya kuat dan unik. Cocok untuk hadiah.'],
        ];

        foreach ($reviewRows as $reviewRow) {
            $order = Order::query()->where('code', $reviewRow['code'])->first();

            if (! $order) {
                continue;
            }

            Review::create([
                'order_id' => $order->id,
                'business_id' => $order->items()->value('business_id'),
                'user_id' => $order->user_id,
                'rating' => $reviewRow['rating'],
                'comment' => $reviewRow['comment'],
                'created_at' => $order->completed_at ?? now(),
                'updated_at' => $order->completed_at ?? now(),
            ]);
        }

        $collabOrder = Order::create([
            'user_id' => $budi->id,
            'code' => 'RNY-DEMO-C01',
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'transfer',
            'payment_status' => 'paid',
            'delivery_method' => 'delivery',
            'shipping_address' => 'Jl. Merdeka No. 88, Bogor Tengah. Patokan: seberang taman.',
            'total' => 480000,
            'payment_deadline_at' => now()->addDay(),
            'notes' => 'Mohon diantar pagi sebelum jam 10.',
        ]);

        foreach ([
            ['product' => $products['Hampers Kopi Lokal'], 'qty' => 2, 'business' => $businesses['umkm@ranaya.id']],
            ['product' => $products['Kue Lapis Bogor'], 'qty' => 2, 'business' => $businesses['kue@ranaya.id']],
        ] as $row) {
            OrderItem::create([
                'order_id' => $collabOrder->id,
                'business_id' => $row['business']->id,
                'product_id' => $row['product']->id,
                'name' => $row['product']->name,
                'quantity' => $row['qty'],
                'price' => $row['product']->price,
                'subtotal' => (float) $row['product']->price * $row['qty'],
            ]);

            OrderBusiness::create([
                'order_id' => $collabOrder->id,
                'business_id' => $row['business']->id,
                'status' => Order::STATUS_PENDING,
                'payment_status' => OrderBusiness::PAYMENT_PAID,
                'shipping_fee' => 15000,
            ]);
        }

        $financeRows = [
            ['type' => 'expense', 'amount' => 450000, 'description' => 'Beli box dan pita kemasan', 'days' => 20],
            ['type' => 'expense', 'amount' => 350000, 'description' => 'Bahan baku camilan', 'days' => 14],
            ['type' => 'expense', 'amount' => 175000, 'description' => 'Cetak kartu ucapan', 'days' => 6],
            ['type' => 'income', 'amount' => 300000, 'description' => 'Penjualan hampers di bazar', 'days' => 8],
        ];

        foreach ($financeRows as $row) {
            FinancialTransaction::create([
                'business_id' => $businesses['umkm@ranaya.id']->id,
                'type' => $row['type'],
                'amount' => $row['amount'],
                'description' => $row['description'],
                'date' => now()->subDays($row['days'])->toDateString(),
            ]);
        }

        $kueOrder = Order::query()->where('code', 'RNY-DEMO-06')->first();

        Report::create([
            'user_id' => $budi->id,
            'business_id' => $businesses['kue@ranaya.id']->id,
            'order_id' => $kueOrder?->id,
            'reason' => Report::REASON_POOR_QUALITY,
            'description' => 'Kue yang diterima basi dan kemasannya rusak. Saya sudah menghubungi UMKM tetapi belum ada tanggapan.',
            'status' => Report::STATUS_NEW,
        ]);

        Report::create([
            'user_id' => $ani->id,
            'business_id' => $businesses['umkm@ranaya.id']->id,
            'reason' => Report::REASON_NOT_AS_DESCRIBED,
            'description' => 'Isi hampers tidak sesuai deskripsi. Kopi yang dikirim berbeda merek dan jumlah camilan kurang.',
            'status' => Report::STATUS_PROCESSING,
            'admin_note' => 'Sedang dikonfirmasi ke UMKM dan menunggu bukti foto dari pelapor.',
            'resolved_by' => $admin->id,
        ]);

        Report::create([
            'user_id' => $ani->id,
            'business_id' => $suspendedBusiness->id,
            'reason' => Report::REASON_FRAUD,
            'description' => 'Pesanan katering sudah dibayar tetapi tidak pernah dikirim dan nomor HP UMKM tidak aktif.',
            'status' => Report::STATUS_ACTIONED,
            'admin_note' => 'Terbukti tidak mengirim pesanan. UMKM ditangguhkan sementara dan pelapor diarahkan untuk membuat laporan resmi.',
            'resolved_by' => $admin->id,
            'created_at' => now()->subDays(4),
            'updated_at' => now()->subDays(3),
        ]);

        $businesses['umkm@ranaya.id']->user->notify(new SystemNotification(
            'Pesanan baru RNY-DEMO-01',
            'Pesanan baru dari Ani Wijaya senilai Rp 210.000. Segera periksa detail dan proses pesanan.',
            route('umkm.orders.show', Order::query()->where('code', 'RNY-DEMO-01')->first()),
            'receipt',
        ));

        $businesses['umkm@ranaya.id']->user->notify(new SystemNotification(
            'Ulasan baru 5 bintang',
            'Ani Wijaya memberi ulasan untuk pesanan RNY-DEMO-05: "Hampers rapi dan Wangi, cocok untuk hadiah kantor."',
            route('businesses.show', $businesses['umkm@ranaya.id']),
            'star',
        ));

        $ani->notify(new SystemNotification(
            'Status pesanan RNY-DEMO-01 diperbarui',
            'Rina Hampers memperbarui bagian pesanan Anda menjadi "Selesai".',
            route('orders.show', Order::query()->where('code', 'RNY-DEMO-01')->first()),
            'check-circle-2',
        ));

        $admin->notify(new SystemNotification(
            'Laporan customer baru',
            'Laporan terhadap Rina Hampers perlu ditinjau.',
            route('admin.reports.index'),
            'flag',
        ));

        $admin->notify(new SystemNotification(
            'UMKM memerlukan peninjauan',
            'Dapur Bumi dari Bogor sedang ditangguhkan dan perlu ditinjau admin.',
            route('admin.businesses.show', $suspendedBusiness),
            'store',
        ));

        PlatformSetting::setValue('platform_fee_percent', 5);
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

        $hampersKopi = $products['Hampers Kopi Lokal'] ?? null;
        if ($hampersKopi) {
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

        Voucher::create([
            'business_id' => null,
            'code' => 'RANAYABOGOR',
            'name' => 'Promo UMKM Bogor Rp 15.000',
            'type' => Voucher::TYPE_FIXED,
            'value' => 15000,
            'min_order' => 100000,
            'is_active' => true,
        ]);

        $kopiProduct = $products['Kopi Robusta Cipaku 250g'] ?? null;
        $boxProduct = $products['Paket Box Hampers 10 pcs'] ?? null;
        if ($kopiProduct && $boxProduct) {
            $bundle = ProductBundle::create([
                'business_id' => $businesses['umkm@ranaya.id']->id,
                'partner_business_id' => $businesses['kopi@ranaya.id']->id,
                'name' => 'Paket Kolaborasi Kopi & Kemasan Bogor',
                'slug' => 'paket-kolaborasi-kopi-kemasan',
                'description' => 'Kolaborasi antar-UMKM Bogor: kopi robusta pilihan dengan kemasan box kraft eksklusif.',
                'bundle_price' => 95000,
                'is_active' => true,
            ]);
            $bundle->items()->create(['product_id' => $kopiProduct->id, 'quantity' => 1]);
            $bundle->items()->create(['product_id' => $boxProduct->id, 'quantity' => 1]);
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

        foreach ($businesses as $b) {
            $b->syncCachedMetrics();
        }
    }
}
