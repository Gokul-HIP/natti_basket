<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_refunds', function (Blueprint $table): void {
            $table->id();
            $table->string('refund_reference', 40)->unique();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('order_payment_id')->constrained('order_payments')->restrictOnDelete();
            $table->string('status', 32)->default('pending');
            $table->unsignedBigInteger('amount_paise');
            $table->string('reason', 255);
            $table->string('trigger_type', 32)->default('manual');
            $table->string('gateway', 32)->default('sandbox');
            $table->boolean('is_sandbox')->default(true);
            $table->string('gateway_refund_id', 120)->nullable();
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->unsignedSmallInteger('retry_count')->default(0);
            $table->timestamps();

            $table->unique(['order_id', 'idempotency_key'], 'or_order_idem_unique');
            $table->index(['order_id', 'status'], 'or_order_status_idx');
        });

        DB::statement('ALTER TABLE order_refunds ADD CONSTRAINT chk_order_refunds_amount CHECK (amount_paise > 0)');

        Schema::create('order_refund_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_refund_id')->constrained('order_refunds')->restrictOnDelete();
            $table->string('event_type', 40);
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->string('gateway_refund_id', 120)->nullable();
            $table->json('raw_payload')->nullable();
            $table->string('notes', 255)->nullable();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['order_refund_id', 'created_at'], 'ore_refund_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_refund_events');
        Schema::dropIfExists('order_refunds');
    }
};
