<?php

namespace App\Console\Commands;

use App\Services\OrderService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('orders:expire-unpaid')]
#[Description('Batalkan pesanan transfer yang melewati batas waktu pembayaran.')]
class ExpireUnpaidOrders extends Command
{
    public function handle(OrderService $orders): int
    {
        $expired = $orders->expireOverdueOrders();

        $this->info("{$expired} pesanan kedaluwarsa dibatalkan.");

        return self::SUCCESS;
    }
}
