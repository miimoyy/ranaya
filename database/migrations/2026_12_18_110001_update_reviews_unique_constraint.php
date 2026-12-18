<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table): void {
            $table->index('order_id');
            $table->unique(['order_id', 'product_id']);
            $table->dropUnique(['order_id', 'business_id']);
        });
    }

    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table): void {
            $table->unique(['order_id', 'business_id']);
            $table->dropUnique(['order_id', 'product_id']);
            $table->dropIndex(['order_id']);
        });
    }
};
