<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->nullable()->unique();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->string('application_mode', 16);
            $table->string('discount_type', 16);
            $table->unsignedBigInteger('discount_value_paise')->nullable();
            $table->unsignedInteger('discount_rate_bps')->nullable();
            $table->unsignedBigInteger('max_discount_paise')->nullable();
            $table->unsignedInteger('alternative_discount_bps')->nullable();
            $table->unsignedBigInteger('minimum_order_value_paise')->nullable();
            $table->string('eligibility_scope', 24);
            $table->unsignedInteger('global_redemption_limit')->nullable();
            $table->unsignedInteger('per_customer_limit')->nullable();
            $table->unsignedInteger('daily_per_customer_limit')->nullable();
            $table->boolean('cooldown_enabled')->default(false);
            $table->unsignedInteger('cooldown_value')->nullable();
            $table->string('cooldown_unit', 16)->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('priority')->default(100);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['application_mode', 'is_active', 'starts_at', 'ends_at'], 'coupons_mode_window_idx');
            $table->index(['is_active', 'code'], 'coupons_active_code_idx');
        });

        DB::statement("ALTER TABLE coupons ADD CONSTRAINT chk_coupons_mode CHECK (application_mode IN ('manual', 'automatic'))");
        DB::statement("ALTER TABLE coupons ADD CONSTRAINT chk_coupons_discount_type CHECK (discount_type IN ('fixed', 'percentage'))");
        DB::statement("ALTER TABLE coupons ADD CONSTRAINT chk_coupons_eligibility CHECK (eligibility_scope IN ('all_products', 'selected_products', 'selected_categories', 'combined'))");
        DB::statement('ALTER TABLE coupons ADD CONSTRAINT chk_coupons_rate_bps CHECK (discount_rate_bps IS NULL OR (discount_rate_bps BETWEEN 1 AND 10000))');
        DB::statement('ALTER TABLE coupons ADD CONSTRAINT chk_coupons_alt_bps CHECK (alternative_discount_bps IS NULL OR (alternative_discount_bps BETWEEN 1 AND 10000))');
        DB::statement("ALTER TABLE coupons ADD CONSTRAINT chk_coupons_cooldown_unit CHECK (cooldown_unit IS NULL OR cooldown_unit IN ('minutes', 'hours'))");

        Schema::create('coupon_product_eligibilities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('coupon_id')->constrained('coupons')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['coupon_id', 'product_id'], 'cpe_coupon_product_unique');
        });

        Schema::create('coupon_category_eligibilities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('coupon_id')->constrained('coupons')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['coupon_id', 'category_id'], 'cce_coupon_category_unique');
        });

        Schema::create('coupon_redemptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('coupon_id')->constrained('coupons')->restrictOnDelete();
            $table->foreignId('customer_profile_id')->constrained('customer_profiles')->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->restrictOnDelete();
            $table->string('idempotency_key', 100)->unique();
            $table->string('status', 24);
            $table->unsignedBigInteger('eligible_subtotal_paise')->default(0);
            $table->unsignedBigInteger('non_eligible_subtotal_paise')->default(0);
            $table->unsignedBigInteger('main_discount_paise')->default(0);
            $table->unsignedBigInteger('alternative_discount_paise')->default(0);
            $table->unsignedBigInteger('total_discount_paise')->default(0);
            $table->date('bucket_date');
            $table->timestamp('reserved_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('redeemed_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamp('restored_at')->nullable();
            $table->string('release_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['coupon_id', 'status', 'expires_at'], 'cr_coupon_status_expires_idx');
            $table->index(['coupon_id', 'customer_profile_id', 'status', 'redeemed_at'], 'cr_coupon_customer_status_idx');
            $table->index(['order_id', 'coupon_id'], 'cr_order_coupon_idx');
        });

        DB::statement("ALTER TABLE coupon_redemptions ADD CONSTRAINT chk_cr_status CHECK (status IN ('pending', 'redeemed', 'released', 'restored'))");

        Schema::create('coupon_customer_daily_redemptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('coupon_id')->constrained('coupons')->restrictOnDelete();
            $table->foreignId('customer_profile_id')->constrained('customer_profiles')->restrictOnDelete();
            $table->date('bucket_date');
            $table->unsignedInteger('redeemed_count')->default(0);
            $table->unsignedInteger('pending_count')->default(0);
            $table->timestamps();

            $table->unique(['coupon_id', 'customer_profile_id', 'bucket_date'], 'ccdr_coupon_customer_day_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupon_customer_daily_redemptions');
        Schema::dropIfExists('coupon_redemptions');
        Schema::dropIfExists('coupon_category_eligibilities');
        Schema::dropIfExists('coupon_product_eligibilities');
        Schema::dropIfExists('coupons');
    }
};
