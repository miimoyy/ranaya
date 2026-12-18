<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table): void {
            $table->foreignId('product_id')->nullable()->after('order_id')->constrained('products')->nullOnDelete();
            $table->index(['product_id', 'rating']);
        });

        Schema::table('demand_requests', function (Blueprint $table): void {
            $table->json('items')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('demand_requests', function (Blueprint $table): void {
            $table->dropColumn('items');
        });

        Schema::table('reviews', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('product_id');
        });
    }
};
