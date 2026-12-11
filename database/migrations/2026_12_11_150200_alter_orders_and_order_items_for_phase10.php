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
            $table->unsignedBigInteger('deal_discount_paise')->default(0)->after('discount_paise');
            $table->unsignedBigInteger('main_coupon_discount_paise')->default(0)->after('deal_discount_paise');
            $table->unsignedBigInteger('alternative_coupon_discount_paise')->default(0)->after('main_coupon_discount_paise');
            $table->unsignedBigInteger('coupon_discount_paise')->default(0)->after('alternative_coupon_discount_paise');
            $table->unsignedBigInteger('admin_adjustment_paise')->default(0)->after('coupon_discount_paise');
            $table->foreignId('applied_coupon_id')->nullable()->after('admin_adjustment_paise')->constrained('coupons')->nullOnDelete();
            $table->string('applied_coupon_code_snapshot', 40)->nullable()->after('applied_coupon_id');
            $table->string('entered_coupon_code_snapshot', 40)->nullable()->after('applied_coupon_code_snapshot');
            $table->json('promotion_snapshot')->nullable()->after('entered_coupon_code_snapshot');
            $table->json('delivery_instructions_snapshot')->nullable()->after('delivery_instructions');
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('regular_unit_price_paise')->nullable()->after('unit_price_paise');
            $table->unsignedBigInteger('deal_unit_price_paise')->nullable()->after('regular_unit_price_paise');
            $table->foreignId('deal_campaign_product_id')->nullable()->after('deal_unit_price_paise')->constrained('deal_campaign_products')->nullOnDelete();
            $table->unsignedBigInteger('deal_discount_paise')->default(0)->after('deal_campaign_product_id');
            $table->unsignedBigInteger('main_coupon_discount_paise')->default(0)->after('deal_discount_paise');
            $table->unsignedBigInteger('alternative_coupon_discount_paise')->default(0)->after('main_coupon_discount_paise');
            $table->unsignedBigInteger('admin_adjustment_paise')->default(0)->after('alternative_coupon_discount_paise');
            $table->unsignedBigInteger('net_line_paise')->nullable()->after('admin_adjustment_paise');
            $table->unsignedBigInteger('refunded_merchandise_paise')->default(0)->after('net_line_paise');
            $table->unsignedBigInteger('refunded_qty_milli')->default(0)->after('refunded_merchandise_paise');
        });

        // Backfill promo snapshots from existing Phase 8 columns for historical rows.
        DB::table('order_items')->whereNull('regular_unit_price_paise')->update([
            'regular_unit_price_paise' => DB::raw('unit_price_paise'),
            'net_line_paise' => DB::raw('line_subtotal_paise'),
        ]);

        // Phase 8 stored ad-hoc admin discounts in discount_paise. Move them to admin_adjustment_paise
        // so promo discount_paise remains deal+coupon only going forward.
        DB::statement('UPDATE orders SET admin_adjustment_paise = discount_paise, discount_paise = 0 WHERE discount_paise > 0');

        DB::statement('ALTER TABLE orders DROP CONSTRAINT chk_orders_payable');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT chk_orders_payable CHECK (payable_amount_paise = ((subtotal_paise - discount_paise - admin_adjustment_paise) + delivery_charge_paise))');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT chk_orders_admin_adj CHECK (admin_adjustment_paise + discount_paise <= subtotal_paise)');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT chk_orders_promo_rollup CHECK (discount_paise = (deal_discount_paise + main_coupon_discount_paise + alternative_coupon_discount_paise))');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT chk_orders_coupon_rollup CHECK (coupon_discount_paise = (main_coupon_discount_paise + alternative_coupon_discount_paise))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE orders DROP CONSTRAINT chk_orders_coupon_rollup');
        DB::statement('ALTER TABLE orders DROP CONSTRAINT chk_orders_promo_rollup');
        DB::statement('ALTER TABLE orders DROP CONSTRAINT chk_orders_admin_adj');
        DB::statement('ALTER TABLE orders DROP CONSTRAINT chk_orders_payable');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT chk_orders_payable CHECK (payable_amount_paise = ((subtotal_paise - discount_paise) + delivery_charge_paise))');

        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('deal_campaign_product_id');
            $table->dropColumn([
                'regular_unit_price_paise',
                'deal_unit_price_paise',
                'deal_discount_paise',
                'main_coupon_discount_paise',
                'alternative_coupon_discount_paise',
                'admin_adjustment_paise',
                'net_line_paise',
                'refunded_merchandise_paise',
                'refunded_qty_milli',
            ]);
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('applied_coupon_id');
            $table->dropColumn([
                'deal_discount_paise',
                'main_coupon_discount_paise',
                'alternative_coupon_discount_paise',
                'coupon_discount_paise',
                'admin_adjustment_paise',
                'applied_coupon_code_snapshot',
                'entered_coupon_code_snapshot',
                'promotion_snapshot',
                'delivery_instructions_snapshot',
            ]);
        });
    }
};
