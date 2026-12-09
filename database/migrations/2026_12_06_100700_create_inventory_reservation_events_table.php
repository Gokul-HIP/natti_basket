<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_reservation_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('inventory_reservation_id')->nullable()->constrained('inventory_reservations')->restrictOnDelete();
            $table->foreignId('local_store_id')->constrained('local_stores')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->string('event_type', 32);
            $table->decimal('quantity', 12, 3);
            $table->string('reason', 255)->nullable();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['order_id', 'created_at'], 'ire_order_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_reservation_events');
    }
};
