<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_businesses', function (Blueprint $table) {
            $table->unsignedInteger('shipping_fee')->default(0)->after('payment_proof');
        });
    }

    public function down(): void
    {
        Schema::table('order_businesses', function (Blueprint $table) {
            $table->dropColumn('shipping_fee');
        });
    }
};
