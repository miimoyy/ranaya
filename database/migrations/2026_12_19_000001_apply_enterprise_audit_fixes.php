<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('orders', 'is_sandbox')) {
                $table->boolean('is_sandbox')->default(false)->after('payment_method');
            }
        });

        DB::table('orders')->where('payment_method', 'sandbox')->update(['is_sandbox' => true]);

        Schema::table('order_businesses', function (Blueprint $table): void {
            if (! Schema::hasColumn('order_businesses', 'refund_due')) {
                $table->decimal('refund_due', 14, 2)->default(0)->after('escrow_status');
            }
            if (! Schema::hasColumn('order_businesses', 'refund_status')) {
                $table->string('refund_status', 20)->default('none')->after('refund_due');
            }
            if (! Schema::hasColumn('order_businesses', 'refunded_amount')) {
                $table->decimal('refunded_amount', 14, 2)->default(0)->after('refund_status');
            }
            if (! Schema::hasColumn('order_businesses', 'refunded_at')) {
                $table->timestamp('refunded_at')->nullable()->after('refunded_amount');
            }
            if (! Schema::hasColumn('order_businesses', 'refunded_by')) {
                $table->unsignedBigInteger('refunded_by')->nullable()->after('refunded_at');
            }
            if (! Schema::hasColumn('order_businesses', 'refund_reference')) {
                $table->string('refund_reference', 120)->nullable()->after('refunded_by');
            }
            if (! Schema::hasColumn('order_businesses', 'expired_at')) {
                $table->timestamp('expired_at')->nullable()->after('refund_reference');
            }
            if (! Schema::hasColumn('order_businesses', 'payment_provider')) {
                $table->string('payment_provider', 100)->nullable()->after('payment_proof');
            }
            if (! Schema::hasColumn('order_businesses', 'payment_account_number')) {
                $table->string('payment_account_number', 50)->nullable()->after('payment_provider');
            }
            if (! Schema::hasColumn('order_businesses', 'payment_account_holder')) {
                $table->string('payment_account_holder', 100)->nullable()->after('payment_account_number');
            }
            if (! Schema::hasColumn('order_businesses', 'payment_qris_image')) {
                $table->string('payment_qris_image')->nullable()->after('payment_account_holder');
            }
        });

        Schema::table('order_disputes', function (Blueprint $table): void {
            if (! Schema::hasColumn('order_disputes', 'open_lock_key')) {
                $table->string('open_lock_key', 40)->nullable()->unique()->after('status');
            }
            if (! Schema::hasColumn('order_disputes', 'return_received_at')) {
                $table->timestamp('return_received_at')->nullable()->after('resolved_at');
            }
            if (! Schema::hasColumn('order_disputes', 'return_received_by')) {
                $table->unsignedBigInteger('return_received_by')->nullable()->after('return_received_at');
            }
        });

        Schema::table('product_bundle_items', function (Blueprint $table): void {
            if (! Schema::hasColumn('product_bundle_items', 'allocated_price')) {
                $table->decimal('allocated_price', 12, 2)->nullable()->after('quantity');
            }
            if (! Schema::hasColumn('product_bundle_items', 'approval_status')) {
                $table->string('approval_status', 20)->default('approved')->after('allocated_price');
            }
            if (! Schema::hasColumn('product_bundle_items', 'approved_at')) {
                $table->timestamp('approved_at')->nullable()->after('approval_status');
            }
        });

        Schema::table('vouchers', function (Blueprint $table): void {
            if (! Schema::hasColumn('vouchers', 'per_user_limit')) {
                $table->unsignedInteger('per_user_limit')->nullable()->default(1)->after('usage_limit');
            }
        });

        Schema::table('business_profiles', function (Blueprint $table): void {
            if (! Schema::hasColumn('business_profiles', 'pending_profile_changes')) {
                $table->json('pending_profile_changes')->nullable()->after('holiday_note');
            }
        });
    }

    public function down(): void
    {
        Schema::table('business_profiles', function (Blueprint $table): void {
            if (Schema::hasColumn('business_profiles', 'pending_profile_changes')) {
                $table->dropColumn('pending_profile_changes');
            }
        });

        Schema::table('vouchers', function (Blueprint $table): void {
            if (Schema::hasColumn('vouchers', 'per_user_limit')) {
                $table->dropColumn('per_user_limit');
            }
        });

        Schema::table('product_bundle_items', function (Blueprint $table): void {
            $cols = array_filter(['allocated_price', 'approval_status', 'approved_at'], fn ($c) => Schema::hasColumn('product_bundle_items', $c));
            if ($cols !== []) {
                $table->dropColumn(array_values($cols));
            }
        });

        Schema::table('order_disputes', function (Blueprint $table): void {
            if (Schema::hasColumn('order_disputes', 'open_lock_key')) {
                $table->dropUnique(['open_lock_key']);
                $table->dropColumn('open_lock_key');
            }
            $cols = array_filter(['return_received_at', 'return_received_by'], fn ($c) => Schema::hasColumn('order_disputes', $c));
            if ($cols !== []) {
                $table->dropColumn(array_values($cols));
            }
        });

        Schema::table('order_businesses', function (Blueprint $table): void {
            $cols = array_filter([
                'refund_due',
                'refund_status',
                'refunded_amount',
                'refunded_at',
                'refunded_by',
                'refund_reference',
                'expired_at',
                'payment_provider',
                'payment_account_number',
                'payment_account_holder',
                'payment_qris_image',
            ], fn ($c) => Schema::hasColumn('order_businesses', $c));
            if ($cols !== []) {
                $table->dropColumn(array_values($cols));
            }
        });

        Schema::table('orders', function (Blueprint $table): void {
            if (Schema::hasColumn('orders', 'is_sandbox')) {
                $table->dropColumn('is_sandbox');
            }
        });
    }
};
