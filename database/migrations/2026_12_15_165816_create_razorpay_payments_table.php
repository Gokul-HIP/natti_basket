<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * S5 Razorpay multi-attempt ledger. Secrets must never be stored here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('razorpay_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('order_payment_id')->nullable()->constrained('order_payments')->nullOnDelete();
            $table->unsignedInteger('attempt_no');
            $table->string('attempt_reference', 64);
            $table->string('razorpay_order_id', 120)->nullable();
            $table->string('razorpay_payment_id', 120)->nullable();
            $table->unsignedBigInteger('amount_paise');
            $table->string('currency', 3)->default('INR');
            $table->string('status', 32);
            $table->boolean('is_winning_capture')->default(false);
            $table->timestamp('signature_verified_at')->nullable();
            $table->timestamp('webhook_verified_at')->nullable();
            $table->timestamp('captured_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->string('failure_message', 500)->nullable();
            $table->string('refund_id', 120)->nullable();
            $table->string('refund_status', 32)->nullable();
            $table->unsignedBigInteger('refunded_amount_paise')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->string('idempotency_key', 64);
            $table->json('gateway_response_snapshot')->nullable();
            $table->timestamps();

            $table->unique(['order_id', 'attempt_no'], 'rp_order_attempt_unique');
            $table->unique(['order_id', 'attempt_reference'], 'rp_order_attempt_ref_unique');
            $table->unique(['order_id', 'idempotency_key'], 'rp_order_idem_unique');
            $table->unique('razorpay_payment_id', 'rp_razorpay_payment_unique');
            $table->index(['order_id', 'status'], 'rp_order_status_idx');
            $table->index('razorpay_order_id', 'rp_razorpay_order_idx');
            $table->index('created_at', 'rp_created_idx');
        });

        // At most one winning capture per order (NULL-safe via generated column).
        DB::statement('ALTER TABLE razorpay_payments ADD COLUMN winning_order_id BIGINT UNSIGNED AS (CASE WHEN is_winning_capture = 1 THEN order_id ELSE NULL END) STORED');
        DB::statement('ALTER TABLE razorpay_payments ADD UNIQUE KEY rp_winning_order_unique (winning_order_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('razorpay_payments');
    }
};
