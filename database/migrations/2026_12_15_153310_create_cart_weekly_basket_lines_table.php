<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Authenticated cart lines for weekly baskets with frozen composition/price snapshots.
 *
 * Adding a basket here does not create inventory reservations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cart_weekly_basket_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cart_id')->constrained('carts')->cascadeOnDelete();
            $table->foreignId('weekly_basket_id')->constrained('weekly_baskets')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->string('name_snapshot', 180);
            $table->unsignedBigInteger('selling_price_paise_snapshot');
            $table->unsignedBigInteger('mrp_paise_snapshot');
            $table->json('components_snapshot');
            $table->timestamps();

            $table->unique(
                ['cart_id', 'weekly_basket_id'],
                'cart_weekly_basket_lines_cart_basket_unique',
            );
            $table->index(['cart_id', 'updated_at'], 'cart_weekly_basket_lines_cart_updated_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cart_weekly_basket_lines');
    }
};
