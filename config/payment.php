<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Batas waktu pembayaran transfer
    |--------------------------------------------------------------------------
    |
    | Pesanan dengan metode transfer manual harus dibayar dalam batas waktu
    | ini. Pesanan yang belum dibayar setelah batas waktu akan dibatalkan
    | otomatis saat halaman dibuka atau lewat perintah orders:expire-unpaid.
    |
    */

    'transfer_deadline_hours' => 24,

    /*
    |--------------------------------------------------------------------------
    | RANAYA Pay (Sandbox)
    |--------------------------------------------------------------------------
    |
    | Simulasi pembayaran hanya untuk lokal/pengujian. Di production nilainya
    | false sehingga metode sandbox tidak tampil dan tidak bisa dipanggil.
    |
    */

    'sandbox_enabled' => (bool) env(
        'PAYMENT_SANDBOX_ENABLED',
        env('APP_ENV', 'production') !== 'production',
    ),

    /*
    |--------------------------------------------------------------------------
    | Ongkos kirim flat per UMKM
    |--------------------------------------------------------------------------
    |
    | Dikenakan untuk setiap bagian UMKM saat pengiriman diantar. Ambil
    | sendiri selalu gratis.
    |
    */

    'shipping_fee' => [
        'transfer' => 15000,
        'sandbox' => 15000,
        'cod' => 10000,
    ],

];
