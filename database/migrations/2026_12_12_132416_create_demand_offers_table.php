<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demand_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('demand_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained('business_profiles')->cascadeOnDelete();
            $table->decimal('price', 14, 2);
            $table->unsignedSmallInteger('estimated_days');
            $table->text('notes')->nullable();
            $table->string('status')->default('offered');
            $table->timestamps();

            $table->unique(['demand_request_id', 'business_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demand_offers');
    }
};
