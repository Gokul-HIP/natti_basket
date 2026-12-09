<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->string('product_name_snapshot', 180);
            $table->string('sku_code_snapshot', 64)->nullable();
            $table->unsignedInteger('unit_quantity_snapshot');
            $table->string('unit_of_measure_snapshot', 24);
            $table->unsignedBigInteger('unit_price_paise');
            $table->decimal('quantity', 12, 3);
            $table->unsignedBigInteger('line_subtotal_paise');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['id', 'order_id'], 'oi_id_order_unique');
            $table->unique(['order_id', 'product_id'], 'oi_order_product_unique');
        });

        DB::statement('ALTER TABLE order_items ADD CONSTRAINT chk_order_items_qty CHECK (quantity > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
