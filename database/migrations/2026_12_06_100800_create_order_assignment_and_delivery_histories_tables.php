<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_assignment_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('assignment_type', 16);
            $table->foreignId('previous_store_id')->nullable()->constrained('local_stores')->nullOnDelete();
            $table->foreignId('new_store_id')->nullable()->constrained('local_stores')->nullOnDelete();
            $table->foreignId('previous_partner_id')->nullable()->constrained('delivery_partners')->nullOnDelete();
            $table->foreignId('new_partner_id')->nullable()->constrained('delivery_partners')->nullOnDelete();
            $table->string('selection_mode', 16)->default('manual');
            $table->string('reason', 255)->nullable();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['order_id', 'assignment_type', 'created_at'], 'oah_order_type_created_idx');
        });

        Schema::create('order_delivery_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('delivery_partner_id')->nullable()->constrained('delivery_partners')->nullOnDelete();
            $table->unsignedSmallInteger('attempt_number')->default(1);
            $table->string('event_type', 32);
            $table->string('failure_reason', 40)->nullable();
            $table->string('notes', 255)->nullable();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['order_id', 'created_at'], 'odh_order_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_delivery_histories');
        Schema::dropIfExists('order_assignment_histories');
    }
};
