<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('payout_requests');

        if (Schema::hasColumn('business_profiles', 'pending_balance')) {
            Schema::table('business_profiles', function (Blueprint $table) {
                $table->dropColumn('pending_balance');
            });
        }

        if (Schema::hasColumn('business_profiles', 'available_balance')) {
            Schema::table('business_profiles', function (Blueprint $table) {
                $table->dropColumn('available_balance');
            });
        }

        Schema::table('order_businesses', function (Blueprint $table) {
            $table->decimal('platform_fee_percent', 5, 2)->default(5.00)->after('platform_fee');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('refund_reference', 120)->nullable()->after('refunded_by');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('refund_reference');
        });

        Schema::table('order_businesses', function (Blueprint $table) {
            $table->dropColumn('platform_fee_percent');
        });

        Schema::table('business_profiles', function (Blueprint $table) {
            $table->decimal('pending_balance', 14, 2)->default(0);
            $table->decimal('available_balance', 14, 2)->default(0);
        });
    }
};
