<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $table->unsignedInteger('seq')->nullable();
            $table->date('delivery_date')->index();
            $table->string('status', 32)->default('scheduled');
            $table->foreignId('delivery_slot_id')->nullable()->constrained('subscription_slots')->nullOnDelete();
            $table->foreignId('local_store_id')->nullable()->constrained('local_stores')->nullOnDelete();
            $table->foreignId('delivery_partner_id')->nullable()->constrained('delivery_partners')->nullOnDelete();
            $table->foreignId('order_id')->nullable()->unique()->constrained('orders')->nullOnDelete();
            $table->string('generation_status', 24)->default('pending');
            $table->text('generation_error')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->foreignId('delivered_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->unique(['subscription_id', 'delivery_date']);
            $table->index(['subscription_id', 'status']);
            $table->index(['delivery_date', 'generation_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_deliveries');
    }
};
