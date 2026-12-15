<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin-configurable free gift milestones for authenticated carts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cart_gift_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 180);
            $table->string('display_name', 180)->nullable();
            $table->unsignedBigInteger('threshold_paise');
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_package_id')->constrained('product_packages')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('display_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'display_order', 'threshold_paise'], 'cart_gift_rules_active_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cart_gift_rules');
    }
};
