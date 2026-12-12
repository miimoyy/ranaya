<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demand_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->unsignedInteger('quantity');
            $table->decimal('max_budget', 14, 2);
            $table->date('deadline');
            $table->string('city')->default('Bogor');
            $table->string('status')->default('open');
            $table->timestamps();

            $table->index(['status', 'category_id', 'city']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demand_requests');
    }
};
