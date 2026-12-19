<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FR-39: tandai per bagian pesanan apakah bagian itu dibayar via simulasi
 * gateway. Diperlukan agar pesanan transfer lama yang sebagian sudah lunas
 * nyata lalu sisanya dibayar via simulasi tidak kehilangan hak refund uang
 * nyata pada bagian yang lunas nyata.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('order_businesses', 'paid_via_simulation')) {
            Schema::table('order_businesses', function (Blueprint $table): void {
                $table->boolean('paid_via_simulation')->default(false)->after('payment_status');
            });
        }

        // Backfill: bagian lunas pada pesanan simulasi lama = dibayar via simulasi.
        DB::table('order_businesses')
            ->join('orders', 'orders.id', '=', 'order_businesses.order_id')
            ->where('orders.is_sandbox', true)
            ->where('order_businesses.payment_status', 'paid')
            ->update(['order_businesses.paid_via_simulation' => true]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('order_businesses', 'paid_via_simulation')) {
            Schema::table('order_businesses', function (Blueprint $table): void {
                $table->dropColumn('paid_via_simulation');
            });
        }
    }
};
