<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_payments', function (Blueprint $table): void {
            $table->id();
            $table->string('payment_reference', 40)->unique();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('payment_method', 24);
            $table->string('gateway', 32)->default('sandbox');
            $table->boolean('is_sandbox')->default(true);
            $table->string('status', 32)->default('initiated');
            $table->unsignedBigInteger('expected_amount_paise');
            $table->unsignedBigInteger('captured_amount_paise')->default(0);
            $table->string('gateway_order_id', 120)->nullable();
            $table->string('gateway_payment_id', 120)->nullable();
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->string('failure_reason', 255)->nullable();
            $table->string('reconciliation_notes', 255)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('reconciled_at')->nullable();
            $table->foreignId('reconciled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['order_id', 'idempotency_key'], 'op_order_idem_unique');
            $table->unique(['gateway', 'gateway_payment_id'], 'op_gateway_payment_unique');
        });

        DB::statement("ALTER TABLE order_payments ADD COLUMN paid_order_id BIGINT UNSIGNED AS (CASE WHEN status = 'paid' THEN order_id ELSE NULL END) STORED");
        DB::statement('ALTER TABLE order_payments ADD CONSTRAINT op_paid_order_unique UNIQUE (paid_order_id)');

        Schema::create('order_payment_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_payment_id')->constrained('order_payments')->restrictOnDelete();
            $table->string('event_type', 40);
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->string('gateway_event_id', 120)->nullable();
            $table->json('raw_payload')->nullable();
            $table->string('notes', 255)->nullable();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['order_payment_id', 'created_at'], 'ope_payment_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_payment_events');
        Schema::dropIfExists('order_payments');
    }
};
