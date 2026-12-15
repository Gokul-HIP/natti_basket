<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Line items for authenticated storefront carts.
 *
 * Product and package deletes are restricted while referenced so unavailable
 * lines stay visible for the customer to remove manually.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cart_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cart_id')->constrained('carts')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_package_id')->constrained('product_packages')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamps();

            $table->unique(
                ['cart_id', 'product_id', 'product_package_id'],
                'cart_items_cart_product_package_unique',
            );
            $table->index(['cart_id', 'updated_at'], 'cart_items_cart_updated_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cart_items');
    }
};
