<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_businesses', function (Blueprint $table) {
            $table->string('tracking_stage', 40)->nullable()->after('shipped_at');
            $table->string('tracking_location', 150)->nullable()->after('tracking_stage');
            $table->json('tracking_history')->nullable()->after('tracking_location');
            $table->timestamp('tracking_updated_at')->nullable()->after('tracking_history');
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->after('sender_id')->constrained('products')->nullOnDelete();
            $table->foreignId('order_id')->nullable()->after('product_id')->constrained('orders')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('order_id');
            $table->dropConstrainedForeignId('product_id');
        });

        Schema::table('order_businesses', function (Blueprint $table) {
            $table->dropColumn([
                'tracking_stage',
                'tracking_location',
                'tracking_history',
                'tracking_updated_at',
            ]);
        });
    }
};
