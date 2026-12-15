<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Persisted free-gift claims against an authenticated customer's cart.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cart_gift_claims', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cart_id')->constrained('carts')->cascadeOnDelete();
            $table->foreignId('cart_gift_rule_id')->constrained('cart_gift_rules')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_package_id')->constrained('product_packages')->restrictOnDelete();
            $table->unsignedBigInteger('threshold_paise_snapshot');
            $table->string('status', 32);
            $table->timestamps();

            $table->unique(['cart_id', 'cart_gift_rule_id'], 'cart_gift_claims_cart_rule_unique');
            $table->index(['cart_id', 'status'], 'cart_gift_claims_cart_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cart_gift_claims');
    }
};
