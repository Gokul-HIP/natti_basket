<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Authenticated customer wishlist entries against canonical products.
 *
 * Rollback drops wishlist rows. Does not modify products or users tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wishlists', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'product_id'], 'wishlists_user_product_unique');
            $table->index(['user_id', 'created_at'], 'wishlists_user_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wishlists');
    }
};
