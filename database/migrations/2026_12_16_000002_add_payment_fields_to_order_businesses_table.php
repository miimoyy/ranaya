<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_businesses', function (Blueprint $table) {
            $table->string('payment_status')->default('unpaid')->after('status');
            $table->string('payment_proof')->nullable()->after('payment_status');
        });

        DB::table('order_businesses')
            ->whereIn('order_id', DB::table('orders')->where('payment_status', 'paid')->select('id'))
            ->update(['payment_status' => 'paid']);
    }

    public function down(): void
    {
        Schema::table('order_businesses', function (Blueprint $table) {
            $table->dropColumn(['payment_status', 'payment_proof']);
        });
    }
};
