<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_transfer_operations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inventory_transfer_id')->constrained('inventory_transfers')->restrictOnDelete();
            $table->string('operation_type', 24);
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->string('resulting_status', 24);
            $table->string('notes', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['inventory_transfer_id', 'operation_type', 'idempotency_key'], 'ito_transfer_op_idem_unique');
            $table->unique(['id', 'inventory_transfer_id'], 'ito_id_transfer_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_transfer_operations');
    }
};
