<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * S5 Option A order lines: storefront package/basket/gift + legacy Admin product UOM.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table): void {
            $table->string('line_type', 32)->default('legacy_product')->after('order_id');
            $table->foreignId('product_package_id')->nullable()->after('product_id')->constrained('product_packages')->nullOnDelete();
            $table->foreignId('weekly_basket_id')->nullable()->after('product_package_id')->constrained('weekly_baskets')->nullOnDelete();
            $table->foreignId('cart_gift_rule_id')->nullable()->after('weekly_basket_id')->constrained('cart_gift_rules')->nullOnDelete();
            $table->string('package_label_snapshot', 64)->nullable()->after('product_name_snapshot');
            $table->unsignedInteger('package_quantity_milli_snapshot')->nullable()->after('package_label_snapshot');
            $table->unsignedBigInteger('mrp_paise_snapshot')->nullable()->after('unit_price_paise');
            $table->unsignedBigInteger('selling_price_paise_snapshot')->nullable()->after('mrp_paise_snapshot');
            $table->json('components_snapshot')->nullable()->after('line_subtotal_paise');
            $table->unsignedBigInteger('source_cart_item_id')->nullable()->after('components_snapshot');
            $table->unsignedBigInteger('source_cart_weekly_basket_line_id')->nullable()->after('source_cart_item_id');
            $table->unsignedBigInteger('source_cart_gift_claim_id')->nullable()->after('source_cart_weekly_basket_line_id');

            $table->index(['order_id', 'line_type'], 'oi_order_line_type_idx');
            $table->index('source_cart_item_id', 'oi_source_cart_item_idx');
            $table->index('source_cart_weekly_basket_line_id', 'oi_source_cart_basket_idx');
            $table->index('source_cart_gift_claim_id', 'oi_source_cart_gift_idx');
        });

        DB::statement("UPDATE order_items SET line_type = 'legacy_product'");

        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropUnique('oi_order_product_unique');
        });

        // product_id must be nullable for weekly_basket parent lines.
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropForeign(['product_id']);
        });

        DB::statement('ALTER TABLE order_items MODIFY product_id BIGINT UNSIGNED NULL');
        // Weekly basket parent lines have no single product UOM; allow null snapshots.
        DB::statement('ALTER TABLE order_items MODIFY unit_quantity_snapshot INT UNSIGNED NULL');
        DB::statement('ALTER TABLE order_items MODIFY unit_of_measure_snapshot VARCHAR(24) NULL');

        Schema::table('order_items', function (Blueprint $table): void {
            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE order_items ADD CONSTRAINT chk_oi_line_type CHECK (line_type IN ('legacy_product', 'product_package', 'weekly_basket', 'free_gift'))");
        DB::statement("ALTER TABLE order_items ADD CONSTRAINT chk_oi_legacy_product_id CHECK (line_type = 'weekly_basket' OR product_id IS NOT NULL)");
        DB::statement("ALTER TABLE order_items ADD CONSTRAINT chk_oi_weekly_basket_null_product CHECK (line_type <> 'weekly_basket' OR product_id IS NULL)");
        DB::statement("ALTER TABLE order_items ADD CONSTRAINT chk_oi_legacy_uom_required CHECK (line_type = 'weekly_basket' OR (unit_quantity_snapshot IS NOT NULL AND unit_of_measure_snapshot IS NOT NULL))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE order_items DROP CONSTRAINT chk_oi_legacy_uom_required');
        DB::statement('ALTER TABLE order_items DROP CONSTRAINT chk_oi_weekly_basket_null_product');
        DB::statement('ALTER TABLE order_items DROP CONSTRAINT chk_oi_legacy_product_id');
        DB::statement('ALTER TABLE order_items DROP CONSTRAINT chk_oi_line_type');

        if (DB::table('order_items')->whereNull('unit_quantity_snapshot')->orWhereNull('unit_of_measure_snapshot')->exists()) {
            throw new RuntimeException('Cannot restore NOT NULL UOM snapshots while null snapshot rows exist.');
        }

        // Cannot safely restore oi_order_product_unique if storefront duplicate products exist.
        $duplicateProductLines = DB::table('order_items')
            ->select('order_id', 'product_id', DB::raw('COUNT(*) as c'))
            ->whereNotNull('product_id')
            ->groupBy('order_id', 'product_id')
            ->having('c', '>', 1)
            ->exists();

        if (DB::table('order_items')->where('line_type', 'weekly_basket')->exists()) {
            throw new RuntimeException('Cannot roll back S5 order_items while weekly_basket lines exist.');
        }

        if ($duplicateProductLines) {
            throw new RuntimeException('Cannot restore oi_order_product_unique while duplicate (order_id, product_id) rows exist.');
        }

        if (DB::table('order_items')->whereNull('product_id')->exists()) {
            throw new RuntimeException('Cannot make product_id NOT NULL while null product_id rows exist.');
        }

        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropForeign(['product_id']);
        });

        DB::statement('ALTER TABLE order_items MODIFY product_id BIGINT UNSIGNED NOT NULL');
        DB::statement('ALTER TABLE order_items MODIFY unit_quantity_snapshot INT UNSIGNED NOT NULL');
        DB::statement('ALTER TABLE order_items MODIFY unit_of_measure_snapshot VARCHAR(24) NOT NULL');

        Schema::table('order_items', function (Blueprint $table): void {
            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
            $table->unique(['order_id', 'product_id'], 'oi_order_product_unique');
            $table->dropConstrainedForeignId('product_package_id');
            $table->dropConstrainedForeignId('weekly_basket_id');
            $table->dropConstrainedForeignId('cart_gift_rule_id');
            $table->dropIndex('oi_order_line_type_idx');
            $table->dropIndex('oi_source_cart_item_idx');
            $table->dropIndex('oi_source_cart_basket_idx');
            $table->dropIndex('oi_source_cart_gift_idx');
            $table->dropColumn([
                'line_type',
                'package_label_snapshot',
                'package_quantity_milli_snapshot',
                'mrp_paise_snapshot',
                'selling_price_paise_snapshot',
                'components_snapshot',
                'source_cart_item_id',
                'source_cart_weekly_basket_line_id',
                'source_cart_gift_claim_id',
            ]);
        });
    }
};
