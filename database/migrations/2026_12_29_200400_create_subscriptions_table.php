<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('customer_name', 120);
            $table->string('customer_phone', 32);
            $table->foreignId('customer_address_id')->nullable()->constrained('customer_addresses')->nullOnDelete();
            $table->json('address_snapshot')->nullable();
            $table->unsignedInteger('members');
            $table->foreignId('delivery_slot_id')->nullable()->constrained('subscription_slots')->nullOnDelete();
            $table->unsignedInteger('plan_days')->default(30);
            $table->unsignedBigInteger('price_amount_paise');
            $table->unsignedBigInteger('delivery_charge_amount_paise')->default(0);
            $table->unsignedBigInteger('total_amount_paise');
            $table->date('start_date')->index();
            $table->date('end_date')->nullable()->index();
            $table->string('status', 32)->default('pending_payment')->index();
            $table->unsignedBigInteger('live_user_id')->nullable()->unique();
            $table->boolean('auto_renew')->default(false);
            $table->string('payment_provider', 32)->nullable();
            $table->string('payment_reference', 120)->nullable()->index();
            $table->string('payment_status', 32)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('first_delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->boolean('refund_required')->default(false);
            $table->foreignId('local_store_id')->nullable()->constrained('local_stores')->nullOnDelete();
            $table->foreignId('delivery_partner_id')->nullable()->constrained('delivery_partners')->nullOnDelete();
            $table->string('assignment_mode', 16)->default('auto');
            $table->foreignId('renewed_from_id')->nullable()->constrained('subscriptions')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
