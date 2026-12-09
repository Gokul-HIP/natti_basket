<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_transfer_receipts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('operation_id');
            $table->unsignedBigInteger('inventory_transfer_id');
            $table->unsignedBigInteger('inventory_transfer_item_id');
            $table->decimal('quantity', 12, 3);
            $table->string('notes', 255)->nullable();
            $table->foreignId('inventory_movement_id')->constrained('inventory_movements')->restrictOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['operation_id', 'inventory_transfer_item_id'], 'itrec_op_item_unique');
            $table->foreign(['operation_id', 'inventory_transfer_id'], 'itrec_op_transfer_fk')
                ->references(['id', 'inventory_transfer_id'])
                ->on('inventory_transfer_operations')
                ->restrictOnDelete();
            $table->foreign(['inventory_transfer_item_id', 'inventory_transfer_id'], 'itrec_item_transfer_fk')
                ->references(['id', 'inventory_transfer_id'])
                ->on('inventory_transfer_items')
                ->restrictOnDelete();
        });

        DB::statement('ALTER TABLE inventory_transfer_receipts ADD CONSTRAINT itrec_qty_positive CHECK (quantity > 0)');

        Schema::create('inventory_transfer_reconciliations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('operation_id');
            $table->unsignedBigInteger('inventory_transfer_id');
            $table->unsignedBigInteger('inventory_transfer_item_id');
            $table->string('disposition_type', 24);
            $table->decimal('quantity', 12, 3);
            $table->string('reason', 255);
            $table->string('notes', 255)->nullable();
            $table->boolean('physical_return_confirmed')->default(false);
            $table->foreignId('inventory_movement_id')->nullable()->constrained('inventory_movements')->restrictOnDelete();
            $table->foreignId('reconciled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['operation_id', 'inventory_transfer_item_id', 'disposition_type'], 'itrecon_op_item_disp_unique');
            $table->foreign(['operation_id', 'inventory_transfer_id'], 'itrecon_op_transfer_fk')
                ->references(['id', 'inventory_transfer_id'])
                ->on('inventory_transfer_operations')
                ->restrictOnDelete();
            $table->foreign(['inventory_transfer_item_id', 'inventory_transfer_id'], 'itrecon_item_transfer_fk')
                ->references(['id', 'inventory_transfer_id'])
                ->on('inventory_transfer_items')
                ->restrictOnDelete();
        });

        DB::statement('ALTER TABLE inventory_transfer_reconciliations ADD CONSTRAINT itrecon_qty_positive CHECK (quantity > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_transfer_reconciliations');
        Schema::dropIfExists('inventory_transfer_receipts');
    }
};
