<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_profiles', function (Blueprint $table) {
            $table->string('payment_provider', 100)->nullable()->after('phone');
            $table->string('payment_account_number', 50)->nullable()->after('payment_provider');
            $table->string('payment_account_holder', 100)->nullable()->after('payment_account_number');
            $table->string('payment_qris_image')->nullable()->after('payment_account_holder');
        });
    }

    public function down(): void
    {
        Schema::table('business_profiles', function (Blueprint $table) {
            $table->dropColumn([
                'payment_provider',
                'payment_account_number',
                'payment_account_holder',
                'payment_qris_image',
            ]);
        });
    }
};
