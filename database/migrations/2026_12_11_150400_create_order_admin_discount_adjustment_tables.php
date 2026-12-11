<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_admin_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->unsignedBigInteger('amount_paise');
            $table->string('reason', 255);
            $table->string('status', 16)->default('active');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['order_id', 'status'], 'oaa_order_status_idx');
        });

        DB::statement("ALTER TABLE order_admin_adjustments ADD CONSTRAINT chk_oaa_status CHECK (status IN ('active', 'voided'))");
        DB::statement('ALTER TABLE order_admin_adjustments ADD CONSTRAINT chk_oaa_amount CHECK (amount_paise > 0)');

        Schema::create('order_admin_adjustment_allocations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('adjustment_id');
            $table->unsignedBigInteger('order_item_id');
            $table->unsignedBigInteger('amount_paise');
            $table->timestamps();

            $table->foreign('adjustment_id', 'oaaa_adjustment_fk')
                ->references('id')->on('order_admin_adjustments')->restrictOnDelete();
            $table->foreign('order_item_id', 'oaaa_item_fk')
                ->references('id')->on('order_items')->restrictOnDelete();
            $table->unique(['adjustment_id', 'order_item_id'], 'oaaa_adjustment_item_unique');
        });

        DB::statement('ALTER TABLE order_admin_adjustment_allocations ADD CONSTRAINT chk_oaaa_amount CHECK (amount_paise >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('order_admin_adjustment_allocations');
        Schema::dropIfExists('order_admin_adjustments');
    }
};
