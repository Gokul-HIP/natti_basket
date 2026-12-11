<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $database = DB::selectOne('select database() as d')->d;
        if ($database !== 'naatibasket_test') {
            throw new RuntimeException("Refusing to migrate: connected to '{$database}', expected 'naatibasket_test'.");
        }

        Schema::create('order_refund_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_refund_id')->constrained('order_refunds')->restrictOnDelete();
            $table->foreignId('order_item_id')->constrained('order_items')->restrictOnDelete();
            $table->unsignedBigInteger('amount_paise');
            $table->unsignedBigInteger('qty_milli')->default(0);
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            $table->unique(['order_refund_id', 'order_item_id'], 'ora_refund_item_unique');
            $table->index(['order_item_id'], 'ora_item_idx');
        });

        DB::statement('ALTER TABLE order_refund_allocations ADD CONSTRAINT chk_ora_amount CHECK (amount_paise > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('order_refund_allocations');
    }
};
