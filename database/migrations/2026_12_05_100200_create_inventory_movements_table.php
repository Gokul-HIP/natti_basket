<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_inventory_id')->constrained('store_inventories')->restrictOnDelete();
            $table->foreignId('local_store_id')->constrained('local_stores')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->string('movement_type', 32);
            $table->decimal('quantity_delta', 12, 3);
            $table->decimal('balance_before', 12, 3);
            $table->decimal('balance_after', 12, 3);
            $table->string('reason', 255);
            $table->string('reference_type', 100)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['store_inventory_id', 'created_at'], 'inv_mov_inv_created_idx');
            $table->index(['local_store_id', 'movement_type', 'created_at'], 'inv_mov_store_type_created_idx');
            $table->index(['product_id', 'created_at'], 'inv_mov_product_created_idx');
        });

        DB::statement('ALTER TABLE inventory_movements ADD CONSTRAINT inv_mov_delta_nonzero CHECK (quantity_delta <> 0)');
        DB::statement('ALTER TABLE inventory_movements ADD CONSTRAINT inv_mov_before_nonneg CHECK (balance_before >= 0)');
        DB::statement('ALTER TABLE inventory_movements ADD CONSTRAINT inv_mov_after_nonneg CHECK (balance_after >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
    }
};
