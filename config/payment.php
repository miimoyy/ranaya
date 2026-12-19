<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Batas waktu pembayaran prabayar (simulasi gateway)
    |--------------------------------------------------------------------------
    |
    | Pesanan prabayar dibayar lewat simulasi gateway (FR-39) dalam batas
    | waktu ini. Pesanan yang belum dibayar setelah batas waktu akan
    | dibatalkan otomatis saat halaman dibuka (lazy expiry) atau lewat
    | perintah orders:expire-unpaid. Kunci lama transfer_deadline_hours
    | dipertahankan sebagai alias agar konfigurasi lama tetap terbaca.
    |
    */

    'simulation_deadline_hours' => 24,

    'transfer_deadline_hours' => 24,

    /*
    |--------------------------------------------------------------------------
    | RANAYA Pay (Simulasi Gateway — Demo)
    |--------------------------------------------------------------------------
    |
    | FR-39: pembayaran prabayar HANYA via simulasi gateway; transfer
    | manual + unggah bukti tidak lagi dipakai alur checkout. Nilai
    | internal metodenya tetap 'sandbox' agar flag is_sandbox, kolom
    | sandbox_channel/sandbox_reference, dan pengecualian statistik
    | pendapatan lama tetap konsisten. Bila false, simulasi tidak tampil
    | dan tidak bisa dipanggil — satu-satunya metode tersisa adalah COD.
    |
    */

    'sandbox_enabled' => (bool) env(
        'PAYMENT_SANDBOX_ENABLED',
        true,
    ),

    /*
    |--------------------------------------------------------------------------
    | Ongkos kirim flat per UMKM
    |--------------------------------------------------------------------------
    |
    | Dikenakan untuk setiap bagian UMKM saat pengiriman diantar. Ambil
    | sendiri selalu gratis. Kunci 'sandbox' dipakai metode simulasi
    | gateway; kunci 'transfer' dipertahankan untuk pesanan lama dan
    | pemanggil lama yang masih menanyakan tarif prabayar.
    |
    */

    'shipping_fee' => [
        'sandbox' => 15000,
        'transfer' => 15000,
        'cod' => 10000,
    ],

];
