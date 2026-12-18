<?php

use App\Models\DemandRequest;
use App\Services\OrderService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('demands:expire-open', function () {
    $count = DemandRequest::closeExpired();
    $this->info("Permintaan kedaluwarsa ditutup: {$count}");
})->purpose('Tutup permintaan customer yang melewati deadline');

Artisan::command('orders:auto-complete', function (OrderService $orders) {
    $count = $orders->autoCompleteShippedOrders();
    $this->info("Pesanan diselesaikan otomatis: {$count}");
})->purpose('Selesaikan otomatis pesanan terkirim yang melewati batas waktu konfirmasi');

Schedule::command('orders:expire-unpaid')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('demands:expire-open')->daily()->withoutOverlapping();
Schedule::command('orders:auto-complete')->hourly()->withoutOverlapping();
