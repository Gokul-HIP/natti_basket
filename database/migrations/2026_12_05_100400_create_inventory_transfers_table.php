<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_transfers', function (Blueprint $table): void {
            $table->id();
            $table->string('transfer_code', 24)->unique();
            $table->foreignId('from_store_id')->constrained('local_stores')->restrictOnDelete();
            $table->foreignId('to_store_id')->constrained('local_stores')->restrictOnDelete();
            $table->string('status', 24)->default('pending');
            $table->text('notes')->nullable();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('dispatched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dispatched_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->string('rejection_reason', 255)->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['from_store_id', 'status'], 'inv_trf_from_status_idx');
            $table->index(['to_store_id', 'status'], 'inv_trf_to_status_idx');
            $table->index(['status', 'created_at'], 'inv_trf_status_created_idx');
        });

        DB::statement('ALTER TABLE inventory_transfers ADD CONSTRAINT inv_trf_distinct_stores CHECK (from_store_id <> to_store_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_transfers');
    }
};
