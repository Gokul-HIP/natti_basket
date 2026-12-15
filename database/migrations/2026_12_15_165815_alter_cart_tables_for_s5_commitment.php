<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * S5 cart commitment stamps + MySQL/MariaDB uncommitted_guard uniqueness.
 *
 * MariaDB unique indexes treat NULL as distinct, so multiple committed rows
 * (uncommitted_guard NULL) may share cart/product/package while at most one
 * uncommitted row (uncommitted_guard = 1) is allowed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cart_items', function (Blueprint $table): void {
            $table->foreignId('committed_order_id')->nullable()->after('quantity')->constrained('orders')->restrictOnDelete();
            $table->dropUnique('cart_items_cart_product_package_unique');
        });

        DB::statement('ALTER TABLE cart_items ADD COLUMN uncommitted_guard TINYINT UNSIGNED AS (CASE WHEN committed_order_id IS NULL THEN 1 ELSE NULL END) STORED');
        DB::statement('ALTER TABLE cart_items ADD UNIQUE KEY cart_items_cart_pkg_uncommitted_unique (cart_id, product_id, product_package_id, uncommitted_guard)');
        DB::statement('ALTER TABLE cart_items ADD INDEX cart_items_committed_order_idx (committed_order_id)');

        Schema::table('cart_weekly_basket_lines', function (Blueprint $table): void {
            $table->foreignId('committed_order_id')->nullable()->after('components_snapshot')->constrained('orders')->restrictOnDelete();
            $table->dropUnique('cart_weekly_basket_lines_cart_basket_unique');
        });

        DB::statement('ALTER TABLE cart_weekly_basket_lines ADD COLUMN uncommitted_guard TINYINT UNSIGNED AS (CASE WHEN committed_order_id IS NULL THEN 1 ELSE NULL END) STORED');
        DB::statement('ALTER TABLE cart_weekly_basket_lines ADD UNIQUE KEY cart_weekly_basket_lines_uncommitted_unique (cart_id, weekly_basket_id, uncommitted_guard)');
        DB::statement('ALTER TABLE cart_weekly_basket_lines ADD INDEX cart_weekly_basket_lines_committed_order_idx (committed_order_id)');

        Schema::table('cart_gift_claims', function (Blueprint $table): void {
            $table->foreignId('committed_order_id')->nullable()->after('status')->constrained('orders')->restrictOnDelete();
            $table->dropUnique('cart_gift_claims_cart_rule_unique');
        });

        DB::statement('ALTER TABLE cart_gift_claims ADD COLUMN uncommitted_guard TINYINT UNSIGNED AS (CASE WHEN committed_order_id IS NULL THEN 1 ELSE NULL END) STORED');
        DB::statement('ALTER TABLE cart_gift_claims ADD UNIQUE KEY cart_gift_claims_uncommitted_unique (cart_id, cart_gift_rule_id, uncommitted_guard)');
        DB::statement('ALTER TABLE cart_gift_claims ADD INDEX cart_gift_claims_committed_order_idx (committed_order_id)');
    }

    public function down(): void
    {
        if (
            DB::table('cart_items')->whereNotNull('committed_order_id')->exists()
            || DB::table('cart_weekly_basket_lines')->whereNotNull('committed_order_id')->exists()
            || DB::table('cart_gift_claims')->whereNotNull('committed_order_id')->exists()
        ) {
            throw new RuntimeException('Cannot roll back cart commitment migration while committed cart rows exist.');
        }

        $duplicateItems = DB::table('cart_items')
            ->select('cart_id', 'product_id', 'product_package_id', DB::raw('COUNT(*) as c'))
            ->groupBy('cart_id', 'product_id', 'product_package_id')
            ->having('c', '>', 1)
            ->exists();

        if ($duplicateItems) {
            throw new RuntimeException('Cannot restore cart_items unique while duplicate product/package rows exist.');
        }

        DB::statement('ALTER TABLE cart_items DROP INDEX cart_items_cart_pkg_uncommitted_unique');
        DB::statement('ALTER TABLE cart_items DROP INDEX cart_items_committed_order_idx');
        DB::statement('ALTER TABLE cart_items DROP COLUMN uncommitted_guard');
        Schema::table('cart_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('committed_order_id');
            $table->unique(
                ['cart_id', 'product_id', 'product_package_id'],
                'cart_items_cart_product_package_unique',
            );
        });

        DB::statement('ALTER TABLE cart_weekly_basket_lines DROP INDEX cart_weekly_basket_lines_uncommitted_unique');
        DB::statement('ALTER TABLE cart_weekly_basket_lines DROP INDEX cart_weekly_basket_lines_committed_order_idx');
        DB::statement('ALTER TABLE cart_weekly_basket_lines DROP COLUMN uncommitted_guard');
        Schema::table('cart_weekly_basket_lines', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('committed_order_id');
            $table->unique(['cart_id', 'weekly_basket_id'], 'cart_weekly_basket_lines_cart_basket_unique');
        });

        DB::statement('ALTER TABLE cart_gift_claims DROP INDEX cart_gift_claims_uncommitted_unique');
        DB::statement('ALTER TABLE cart_gift_claims DROP INDEX cart_gift_claims_committed_order_idx');
        DB::statement('ALTER TABLE cart_gift_claims DROP COLUMN uncommitted_guard');
        Schema::table('cart_gift_claims', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('committed_order_id');
            $table->unique(['cart_id', 'cart_gift_rule_id'], 'cart_gift_claims_cart_rule_unique');
        });
    }
};
