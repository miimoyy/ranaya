<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('demand_request_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('demand_offer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code')->unique();
            $table->string('source')->default('catalog');
            $table->string('status')->default('pending');
            $table->string('payment_method');
            $table->string('payment_status')->default('unpaid');
            $table->string('payment_proof')->nullable();
            $table->string('delivery_method');
            $table->string('shipping_address')->nullable();
            $table->decimal('total', 14, 2);
            $table->date('deadline')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
