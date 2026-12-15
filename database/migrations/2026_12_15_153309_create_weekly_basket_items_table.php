<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Component products/packages for a weekly vegetable basket.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('weekly_basket_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('weekly_basket_id')->constrained('weekly_baskets')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_package_id')->constrained('product_packages')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();

            $table->unique(
                ['weekly_basket_id', 'product_id', 'product_package_id'],
                'weekly_basket_items_basket_product_package_unique',
            );
            $table->index(
                ['weekly_basket_id', 'display_order'],
                'weekly_basket_items_order_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weekly_basket_items');
    }
};
