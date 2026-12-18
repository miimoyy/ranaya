<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_disputes', function (Blueprint $table) {
            $table->decimal('refund_amount', 14, 2)->nullable()->after('resolution_type');
            $table->string('refund_method', 40)->nullable()->after('refund_amount');
            $table->string('refund_provider', 80)->nullable()->after('refund_method');
            $table->string('refund_account_number', 60)->nullable()->after('refund_provider');
            $table->string('refund_account_holder', 120)->nullable()->after('refund_account_number');
        });
    }

    public function down(): void
    {
        Schema::table('order_disputes', function (Blueprint $table) {
            $table->dropColumn([
                'refund_amount',
                'refund_method',
                'refund_provider',
                'refund_account_number',
                'refund_account_holder',
            ]);
        });
    }
};
