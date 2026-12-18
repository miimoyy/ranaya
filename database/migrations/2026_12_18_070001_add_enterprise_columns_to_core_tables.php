<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->text('default_address')->nullable()->after('phone');
            $table->json('admin_permissions')->nullable()->after('role');
            $table->softDeletes();
        });

        Schema::table('categories', function (Blueprint $table): void {
            $table->softDeletes();
        });

        Schema::table('business_profiles', function (Blueprint $table): void {
            $table->boolean('is_on_holiday')->default(false)->after('target_margin');
            $table->string('holiday_note')->nullable()->after('is_on_holiday');
            $table->decimal('pending_balance', 14, 2)->default(0)->after('holiday_note');
            $table->decimal('available_balance', 14, 2)->default(0)->after('pending_balance');
            $table->decimal('rating_avg', 3, 2)->default(0)->after('available_balance');
            $table->unsignedInteger('reviews_count')->default(0)->after('rating_avg');
            $table->unsignedInteger('completed_orders_count')->default(0)->after('reviews_count');
            $table->softDeletes();
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->decimal('compare_at_price', 12, 2)->nullable()->after('price');
            $table->boolean('is_preorder')->default(false)->after('status');
            $table->unsignedSmallInteger('preorder_days')->nullable()->after('is_preorder');
            $table->text('moderation_reason')->nullable()->after('preorder_days');
            $table->decimal('rating_avg', 3, 2)->default(0)->after('moderation_reason');
            $table->unsignedInteger('sold_count')->default(0)->after('rating_avg');
            $table->softDeletes();
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->unsignedBigInteger('voucher_id')->nullable()->after('demand_offer_id');
            $table->string('voucher_code', 40)->nullable()->after('voucher_id');
            $table->decimal('discount_amount', 14, 2)->default(0)->after('voucher_code');
            $table->decimal('platform_fee_total', 14, 2)->default(0)->after('total');
            $table->decimal('refund_due', 14, 2)->default(0)->after('platform_fee_total');
            $table->string('refund_status', 20)->default('none')->after('refund_due');
            $table->timestamp('refunded_at')->nullable()->after('refund_status');
            $table->unsignedBigInteger('refunded_by')->nullable()->after('refunded_at');
            $table->string('sandbox_channel', 40)->nullable()->after('payment_proof');
            $table->string('sandbox_reference', 80)->nullable()->after('sandbox_channel');
            $table->timestamp('paid_at')->nullable()->after('sandbox_reference');
            $table->softDeletes();
        });

        Schema::table('order_businesses', function (Blueprint $table): void {
            $table->string('courier_name', 80)->nullable()->after('shipping_fee');
            $table->string('tracking_number', 100)->nullable()->after('courier_name');
            $table->text('delivery_notes')->nullable()->after('tracking_number');
            $table->timestamp('shipped_at')->nullable()->after('delivery_notes');
            $table->timestamp('buyer_confirmed_at')->nullable()->after('shipped_at');
            $table->timestamp('auto_complete_at')->nullable()->after('buyer_confirmed_at');
            $table->decimal('platform_fee', 12, 2)->default(0)->after('auto_complete_at');
            $table->decimal('seller_net_amount', 14, 2)->default(0)->after('platform_fee');
            $table->string('escrow_status', 20)->default('none')->after('seller_net_amount');
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('product_variant_id')->nullable()->after('product_id');
            $table->string('variant_name', 120)->nullable()->after('name');
        });

        Schema::table('reviews', function (Blueprint $table): void {
            $table->string('photo_path')->nullable()->after('comment');
            $table->text('seller_reply')->nullable()->after('photo_path');
            $table->timestamp('seller_replied_at')->nullable()->after('seller_reply');
        });
    }

    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table): void {
            $table->dropColumn(['photo_path', 'seller_reply', 'seller_replied_at']);
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn(['product_variant_id', 'variant_name']);
        });

        Schema::table('order_businesses', function (Blueprint $table): void {
            $table->dropColumn([
                'courier_name',
                'tracking_number',
                'delivery_notes',
                'shipped_at',
                'buyer_confirmed_at',
                'auto_complete_at',
                'platform_fee',
                'seller_net_amount',
                'escrow_status',
            ]);
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropSoftDeletes();
            $table->dropColumn([
                'voucher_id',
                'voucher_code',
                'discount_amount',
                'platform_fee_total',
                'refund_due',
                'refund_status',
                'refunded_at',
                'refunded_by',
                'sandbox_channel',
                'sandbox_reference',
                'paid_at',
            ]);
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropSoftDeletes();
            $table->dropColumn([
                'compare_at_price',
                'is_preorder',
                'preorder_days',
                'moderation_reason',
                'rating_avg',
                'sold_count',
            ]);
        });

        Schema::table('business_profiles', function (Blueprint $table): void {
            $table->dropSoftDeletes();
            $table->dropColumn([
                'is_on_holiday',
                'holiday_note',
                'pending_balance',
                'available_balance',
                'rating_avg',
                'reviews_count',
                'completed_orders_count',
            ]);
        });

        Schema::table('categories', function (Blueprint $table): void {
            $table->dropSoftDeletes();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropSoftDeletes();
            $table->dropColumn(['default_address', 'admin_permissions']);
        });
    }
};
