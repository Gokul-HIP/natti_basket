<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_inventories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('local_store_id')->constrained('local_stores')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->decimal('quantity_on_hand', 12, 3)->default(0);
            $table->decimal('reserved_quantity', 12, 3)->default(0);
            $table->decimal('low_stock_threshold', 12, 3)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_movement_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['local_store_id', 'product_id'], 'store_inventories_store_product_unique');
            $table->index(['local_store_id', 'is_active'], 'store_inventories_store_active_idx');
            $table->index(['product_id', 'is_active'], 'store_inventories_product_active_idx');
            $table->index(['local_store_id', 'quantity_on_hand'], 'store_inventories_store_qty_idx');
        });

        DB::statement('ALTER TABLE store_inventories ADD CONSTRAINT store_inventories_on_hand_nonneg CHECK (quantity_on_hand >= 0)');
        DB::statement('ALTER TABLE store_inventories ADD CONSTRAINT store_inventories_reserved_nonneg CHECK (reserved_quantity >= 0)');
        DB::statement('ALTER TABLE store_inventories ADD CONSTRAINT store_inventories_reserved_lte_on_hand CHECK (reserved_quantity <= quantity_on_hand)');
        DB::statement('ALTER TABLE store_inventories ADD CONSTRAINT store_inventories_threshold_nonneg CHECK (low_stock_threshold IS NULL OR low_stock_threshold >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('store_inventories');
    }
};
