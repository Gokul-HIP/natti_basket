<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_transfer_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inventory_transfer_id')->constrained('inventory_transfers')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->decimal('requested_quantity', 12, 3);
            $table->decimal('dispatched_quantity', 12, 3)->default(0);
            $table->decimal('received_quantity', 12, 3)->default(0);
            $table->decimal('returned_quantity', 12, 3)->default(0);
            $table->decimal('lost_quantity', 12, 3)->default(0);
            $table->decimal('damaged_quantity', 12, 3)->default(0);
            $table->string('discrepancy_reason', 255)->nullable();
            $table->timestamps();

            $table->unique(['inventory_transfer_id', 'product_id'], 'iti_transfer_product_unique');
            $table->unique(['id', 'inventory_transfer_id'], 'iti_id_transfer_unique');
        });

        DB::statement('ALTER TABLE inventory_transfer_items ADD CONSTRAINT iti_req_positive CHECK (requested_quantity > 0)');
        DB::statement('ALTER TABLE inventory_transfer_items ADD CONSTRAINT iti_disp_nonneg CHECK (dispatched_quantity >= 0)');
        DB::statement('ALTER TABLE inventory_transfer_items ADD CONSTRAINT iti_rec_nonneg CHECK (received_quantity >= 0)');
        DB::statement('ALTER TABLE inventory_transfer_items ADD CONSTRAINT iti_ret_nonneg CHECK (returned_quantity >= 0)');
        DB::statement('ALTER TABLE inventory_transfer_items ADD CONSTRAINT iti_lost_nonneg CHECK (lost_quantity >= 0)');
        DB::statement('ALTER TABLE inventory_transfer_items ADD CONSTRAINT iti_dmg_nonneg CHECK (damaged_quantity >= 0)');
        DB::statement('ALTER TABLE inventory_transfer_items ADD CONSTRAINT iti_accounting_sum_lte_disp CHECK (received_quantity + returned_quantity + lost_quantity + damaged_quantity <= dispatched_quantity)');
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_transfer_items');
    }
};
