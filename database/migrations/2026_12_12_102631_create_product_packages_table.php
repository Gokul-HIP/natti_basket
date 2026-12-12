<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Selling package options for a product (e.g. 250g / 500g / 1kg).
 *
 * Rollback drops the table and any stored package rows. Product base pricing
 * columns on `products` are unchanged, so legacy products keep working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_packages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->decimal('quantity', 10, 3);
            $table->string('unit_of_measure', 24);
            $table->unsignedBigInteger('selling_price_paise');
            $table->unsignedBigInteger('actual_price_paise');
            $table->boolean('is_default')->default(false);
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();

            $table->unique(
                ['product_id', 'quantity', 'unit_of_measure'],
                'product_packages_product_qty_unit_unique'
            );
            $table->index(
                ['product_id', 'is_default', 'display_order'],
                'product_packages_product_default_order_idx'
            );
        });

        DB::statement('ALTER TABLE product_packages ADD CONSTRAINT product_packages_quantity_check CHECK (quantity > 0)');
        DB::statement('ALTER TABLE product_packages ADD CONSTRAINT product_packages_price_order_check CHECK (selling_price_paise <= actual_price_paise)');
    }

    public function down(): void
    {
        Schema::dropIfExists('product_packages');
    }
};
