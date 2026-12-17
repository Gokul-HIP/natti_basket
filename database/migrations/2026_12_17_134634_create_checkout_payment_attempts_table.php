<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pre-order Razorpay checkout attempts. A real orders row is created only after
 * server-verified capture; razorpay_payments.order_id stays required.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checkout_payment_attempts', function (Blueprint $table): void {
            $table->id();
            $table->string('public_reference', 64);
            $table->foreignId('customer_profile_id')->constrained('customer_profiles')->restrictOnDelete();
            $table->foreignId('cart_id')->constrained('carts')->restrictOnDelete();
            $table->foreignId('customer_address_id')->constrained('customer_addresses')->restrictOnDelete();
            $table->date('scheduled_delivery_date');
            $table->string('delivery_slot', 32);
            $table->string('delivery_instructions', 500)->nullable();
            $table->string('payment_method', 32);
            $table->string('entered_coupon_code', 64)->nullable();
            $table->string('cart_fingerprint', 64);
            $table->json('pricing_snapshot');
            $table->json('checkout_snapshot');
            $table->string('razorpay_order_id', 120)->nullable();
            $table->string('razorpay_payment_id', 120)->nullable();
            $table->unsignedBigInteger('amount_paise');
            $table->string('currency', 3)->default('INR');
            $table->string('status', 32);
            $table->string('idempotency_key', 64);
            $table->timestamp('signature_verified_at')->nullable();
            $table->timestamp('webhook_verified_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->string('failure_message', 500)->nullable();
            $table->json('gateway_response_snapshot')->nullable();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->timestamps();

            $table->unique('public_reference', 'cpa_public_reference_unique');
            $table->unique(['cart_id', 'idempotency_key'], 'cpa_cart_idempotency_unique');
            $table->unique('razorpay_order_id', 'cpa_razorpay_order_unique');
            $table->unique('razorpay_payment_id', 'cpa_razorpay_payment_unique');
            $table->index(['customer_profile_id', 'status'], 'cpa_customer_status_idx');
            $table->index(['cart_id', 'status'], 'cpa_cart_status_idx');
            $table->index('created_at', 'cpa_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('checkout_payment_attempts');
    }
};
