# RANAYA — Local Business Growth Ecosystem

**Dari Bogor, untuk tumbuh bersama.** RANAYA adalah platform ekosistem pertumbuhan bisnis lokal yang mempertemukan UMKM Bogor dengan pembeli — bukan sekadar katalog, tapi tiga lapis kerja: **Discover** (temukan produk & UMKM), **Manage** (kelola pesanan, pembayaran, dan operasional usaha), dan **Grow** (tumbuh lewat permintaan pasar yang nyata).

🌐 Live: **https://ranaya.page.gd**

![Beranda RANAYA](docs/screenshots/beranda.jpg)

## Pembeda utama: Demand-to-Production Matching

Marketplace biasa menunggu pembeli datang. RANAYA membaliknya: pembeli menyampaikan kebutuhan (mis. "100 hampers untuk acara kantor, anggaran Rp7.500.000, tenggat 23 Des"), lalu UMKM mengajukan penawaran. Sistem membandingkan penawaran per harga satuan, syarat pengiriman, dan **kecocokan waktu pengerjaan terhadap tenggat** — penawaran yang lead time-nya melewati deadline pembeli ditandai otomatis. Produksi berjalan karena permintaan sudah pasti, bukan spekulasi stok.

![Detail permintaan & perbandingan penawaran](docs/screenshots/permintaan.jpg)

## Fitur

### Untuk pembeli
- Katalog produk dengan pencarian, filter kategori & kecamatan, dan pengurutan
- Peta UMKM interaktif (Leaflet/OpenStreetMap) — temukan usaha di sekitarmu
- Keranjang multi-UMKM: satu pesanan bisa berisi beberapa UMKM, pembayaran per UMKM
- Pembayaran RANAYA Pay (simulasi gateway berlabel demo) atau COD — tidak ada transfer manual/unggah bukti di checkout, dan tidak ada metode bayar yang tercentang secara bawaan; ongkir per bagian UMKM berbasis jarak Rp8.000 + Rp2.000/km (maks. Rp50.000) bila koordinat toko dan alamat tersedia, fallback flat Rp15.000 (simulasi) / Rp10.000 (COD) per UMKM tanpa pin alamat, ambil sendiri gratis
- Batas waktu pembayaran 24 jam dengan hitung mundur; pesanan kedaluwarsa dibatalkan otomatis dan stok kembali
- Status pembayaran turunan termasuk **"Dibayar sebagian"** untuk pesanan multi-UMKM
- Batalkan pesanan sendiri sebelum dibayar; nota PDF terkunci sampai lunas
- Ajukan permintaan (demand) dan pilih penawaran UMKM
- Ulasan, notifikasi, dan riwayat pesanan

### Untuk UMKM
- Dashboard usaha dengan ringkasan & insight
- Kelola produk, stok, dan profil usaha; perubahan rekening tujuan masuk antrean persetujuan admin
- Pesanan per bagian UMKM dengan status bayar sendiri; pembayaran simulasi terkonfirmasi otomatis per bagian saat pembayaran demo berhasil
- Pagar proses: bagian pesanan prabayar tidak bisa diproses sebelum pembayarannya terkonfirmasi
- Tanggapi permintaan pembeli dengan penawaran
- Profil publik dengan QR code untuk lapak offline

### Untuk admin
- Panel admin khusus (tanpa CMS): dashboard, verifikasi UMKM, produk, pesanan, transaksi, permintaan, ulasan, pengguna, laporan, mediasi sengketa & refund, dan antrean persetujuan perubahan rekening UMKM

![Katalog produk](docs/screenshots/katalog.jpg)

![Peta UMKM](docs/screenshots/peta.jpg)

![Profil UMKM](docs/screenshots/profil-umkm.jpg)

![Dashboard UMKM](docs/screenshots/dashboard-umkm.jpg)

## Teknologi

| Lapisan | Stack |
|---|---|
| Backend | Laravel 13, PHP 8.3 |
| Frontend | Blade, Tailwind CSS, Alpine.js, Vite |
| Database | MySQL (SQLite untuk pengujian) |
| Peta | Leaflet + OpenStreetMap |
| PDF | barryvdh/laravel-dompdf |
| Hosting | Shared hosting (InfinityFree) — tanpa cron, kedaluwarsa pembayaran memakai pemeriksaan malas (lazy expiry) |

## Sorotan teknis

- **Pembayaran per-UMKM**: setiap bagian pesanan punya status sendiri; status pesanan diturunkan dari bagian-bagiannya (`unpaid` → `partial` → `paid`). Pembayaran prabayar memakai RANAYA Pay, simulasi gateway berlabel demo (dana tidak benar-benar bergerak; gateway nyata menunggu settlement multi-UMKM), dan COD tetap tersedia.
- **Keamanan**: endpoint unggah bukti transfer baru sudah dihapus (bukti historis pesanan lama tetap disimpan privat dan hanya bisa dilihat pihak berwenang untuk audit); security headers; throttle pada unggahan; guard pengguna aktif.
- **Pengujian**: 309 feature test (2.200 assertion) menutup alur pembayaran, pembatalan, ongkir, kedaluwarsa, kunci nota, refund per-UMKM, bundel kolaborasi, sengketa, dan aturan proses.
- **Animasi hemat**: seluruh animasi antarmuka memakai `transform`/`opacity` saja (<15 KB CSS), menghormati `prefers-reduced-motion`, dan konten tetap terbaca tanpa JavaScript.

## Menjalankan secara lokal

```bash
git clone https://github.com/miimoyy/ranaya.git
cd ranaya
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm install && npm run build
php artisan serve
```

Jalankan pengujian:

```bash
php artisan test
```

## Akun demo

| Peran | Email | Kata sandi |
|---|---|---|
| Pembeli (Bu Ani) | customer@ranaya.id | password |
| UMKM 1 — Rina Hampers | umkm@ranaya.id | password |
| UMKM 2 — Kopi & Kue Cipaku | umkm2@ranaya.id | password |
| Admin | admin@ranaya.id | password |

## Struktur proyek

```
app/
  Http/Controllers/   # Customer, UMKM, Admin
  Models/             # Order, OrderBusiness, DemandRequest, DemandOffer, ...
  Services/           # OrderService, CartService, InsightService, QrCodeService
database/migrations/  # 43 migrasi
resources/views/      # Blade: home, katalog, peta, pesanan, umkm, admin
tests/Feature/        # 309 feature test
```

## Tim

| Kontributor | Peran |
|---|---|
| [@miimoyy](https://github.com/miimoyy) | Backend & arsitektur |
| [@Frakenste1n](https://github.com/Frakenste1n) | Frontend |

## Peta jalan

- Payment gateway dengan split payment (satu pembayaran, terbagi otomatis ke banyak UMKM)
- Notifikasi WhatsApp untuk pesanan & verifikasi pembayaran
- Rekomendasi produk berbasis riwayat pembelian

---

RANAYA dibangun untuk UMKM Bogor: usaha kecil yang produknya bagus, tapi belum tentu terlihat. Discover. Manage. Grow.
