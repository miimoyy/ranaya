<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('audit_logs');

        Schema::table('vouchers', function (Blueprint $table) {
            $table->boolean('is_event')->default(false)->after('business_id');
            $table->string('event_title', 120)->nullable()->after('name');
            $table->string('event_tagline', 200)->nullable()->after('event_title');
            $table->string('event_badge', 40)->nullable()->after('event_tagline');
        });

        Schema::create('event_voucher_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voucher_id')->constrained('vouchers')->cascadeOnDelete();
            $table->foreignId('business_id')->constrained('business_profiles')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['voucher_id', 'business_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_voucher_participants');

        Schema::table('vouchers', function (Blueprint $table) {
            $table->dropColumn([
                'is_event',
                'event_title',
                'event_tagline',
                'event_badge',
            ]);
        });
    }
};
