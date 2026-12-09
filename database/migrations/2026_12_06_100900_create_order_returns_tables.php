<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_returns', function (Blueprint $table): void {
            $table->id();
            $table->string('return_code', 32)->unique();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('local_store_id')->constrained('local_stores')->restrictOnDelete();
            $table->string('status', 32)->default('pending_receipt');
            $table->foreignId('initiated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('initiated_at')->useCurrent();
            $table->timestamp('completed_at')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique('order_id', 'ort_order_unique');
            $table->unique(['id', 'order_id'], 'ort_id_order_unique');
        });

        Schema::create('order_return_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_return_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('order_item_id');
            $table->decimal('dispatched_quantity', 12, 3);
            $table->decimal('cumulative_received_quantity', 12, 3)->default(0);
            $table->decimal('cumulative_sellable_quantity', 12, 3)->default(0);
            $table->decimal('cumulative_damaged_quantity', 12, 3)->default(0);
            $table->timestamps();

            $table->unique(['order_return_id', 'order_item_id'], 'ori_return_item_unique');
            $table->unique(['id', 'order_return_id', 'order_id'], 'ori_id_return_order_unique');

            $table->foreign(['order_return_id', 'order_id'], 'ori_return_order_fk')
                ->references(['id', 'order_id'])
                ->on('order_returns')
                ->restrictOnDelete();

            $table->foreign(['order_item_id', 'order_id'], 'ori_item_order_fk')
                ->references(['id', 'order_id'])
                ->on('order_items')
                ->restrictOnDelete();
        });

        DB::statement('ALTER TABLE order_return_items ADD CONSTRAINT chk_ori_dispatched CHECK (dispatched_quantity > 0)');
        DB::statement('ALTER TABLE order_return_items ADD CONSTRAINT chk_ori_received CHECK (cumulative_received_quantity >= 0 AND cumulative_received_quantity <= dispatched_quantity)');
        DB::statement('ALTER TABLE order_return_items ADD CONSTRAINT chk_ori_inspected CHECK (cumulative_sellable_quantity >= 0 AND cumulative_damaged_quantity >= 0 AND (cumulative_sellable_quantity + cumulative_damaged_quantity) <= cumulative_received_quantity)');

        Schema::create('order_return_operations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_return_id');
            $table->unsignedBigInteger('order_id');
            $table->string('operation_type', 24);
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->string('resulting_status', 32);
            $table->string('notes', 255)->nullable();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['order_id', 'operation_type', 'idempotency_key'], 'oro_order_op_idem_unique');
            $table->unique(['id', 'order_return_id', 'order_id', 'operation_type'], 'oro_id_return_order_op_unique');

            $table->foreign(['order_return_id', 'order_id'], 'oro_return_order_fk')
                ->references(['id', 'order_id'])
                ->on('order_returns')
                ->restrictOnDelete();
        });

        Schema::create('order_return_receipt_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_return_operation_id');
            $table->unsignedBigInteger('order_return_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('order_return_item_id');
            $table->unsignedBigInteger('order_item_id');
            $table->string('operation_type', 24)->default('receipt');
            $table->decimal('received_quantity', 12, 3);
            $table->string('notes', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['order_return_operation_id', 'order_return_item_id'], 'orrl_op_item_unique');

            $table->foreign(['order_return_operation_id', 'order_return_id', 'order_id', 'operation_type'], 'orrl_op_fk')
                ->references(['id', 'order_return_id', 'order_id', 'operation_type'])
                ->on('order_return_operations')
                ->restrictOnDelete();

            $table->foreign(['order_return_item_id', 'order_return_id', 'order_id'], 'orrl_ritem_fk')
                ->references(['id', 'order_return_id', 'order_id'])
                ->on('order_return_items')
                ->restrictOnDelete();

            $table->foreign(['order_item_id', 'order_id'], 'orrl_oitem_fk')
                ->references(['id', 'order_id'])
                ->on('order_items')
                ->restrictOnDelete();
        });

        DB::statement("ALTER TABLE order_return_receipt_lines ADD CONSTRAINT chk_orrl_op_type CHECK (operation_type = 'receipt')");
        DB::statement('ALTER TABLE order_return_receipt_lines ADD CONSTRAINT chk_orrl_qty CHECK (received_quantity > 0)');

        Schema::create('order_return_inspection_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_return_operation_id');
            $table->unsignedBigInteger('order_return_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('order_return_item_id');
            $table->unsignedBigInteger('order_item_id');
            $table->string('operation_type', 24)->default('inspection');
            $table->decimal('sellable_quantity', 12, 3)->default(0);
            $table->decimal('damaged_quantity', 12, 3)->default(0);
            $table->foreignId('inventory_movement_id')->nullable()->constrained('inventory_movements')->restrictOnDelete();
            $table->string('notes', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['order_return_operation_id', 'order_return_item_id'], 'oril_op_item_unique');
            $table->unique('inventory_movement_id', 'oril_movement_unique');

            $table->foreign(['order_return_operation_id', 'order_return_id', 'order_id', 'operation_type'], 'oril_op_fk')
                ->references(['id', 'order_return_id', 'order_id', 'operation_type'])
                ->on('order_return_operations')
                ->restrictOnDelete();

            $table->foreign(['order_return_item_id', 'order_return_id', 'order_id'], 'oril_ritem_fk')
                ->references(['id', 'order_return_id', 'order_id'])
                ->on('order_return_items')
                ->restrictOnDelete();

            $table->foreign(['order_item_id', 'order_id'], 'oril_oitem_fk')
                ->references(['id', 'order_id'])
                ->on('order_items')
                ->restrictOnDelete();
        });

        DB::statement("ALTER TABLE order_return_inspection_lines ADD CONSTRAINT chk_oril_op_type CHECK (operation_type = 'inspection')");
        DB::statement('ALTER TABLE order_return_inspection_lines ADD CONSTRAINT chk_oril_qty CHECK (sellable_quantity >= 0 AND damaged_quantity >= 0 AND (sellable_quantity + damaged_quantity) > 0)');
        DB::statement('ALTER TABLE order_return_inspection_lines ADD CONSTRAINT chk_oril_movement CHECK ((sellable_quantity = 0 AND inventory_movement_id IS NULL) OR (sellable_quantity > 0 AND inventory_movement_id IS NOT NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('order_return_inspection_lines');
        Schema::dropIfExists('order_return_receipt_lines');
        Schema::dropIfExists('order_return_operations');
        Schema::dropIfExists('order_return_items');
        Schema::dropIfExists('order_returns');
    }
};
