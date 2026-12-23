<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Product cashback: none, percent (cashback_value in basis points, 0-10000) or fixed (paise per unit).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('cashback_type', 16)->default('none')->after('actual_price_paise');
            $table->unsignedInteger('cashback_value')->default(0)->after('cashback_type');
        });

        DB::statement("ALTER TABLE products ADD CONSTRAINT chk_products_cashback_type CHECK (cashback_type IN ('none', 'percent', 'fixed'))");
        DB::statement("ALTER TABLE products ADD CONSTRAINT chk_products_cashback_percent CHECK (cashback_type <> 'percent' OR cashback_value <= 10000)");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE products DROP CONSTRAINT chk_products_cashback_percent');
        DB::statement('ALTER TABLE products DROP CONSTRAINT chk_products_cashback_type');

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(['cashback_type', 'cashback_value']);
        });
    }
};
