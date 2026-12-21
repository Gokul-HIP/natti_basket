<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_refunds', function (Blueprint $table): void {
            $table->string('destination', 32)->default('original_method')->after('trigger_type');
            $table->string('gateway_idempotency_key', 80)->nullable()->after('gateway_refund_id');
            $table->string('gateway_status', 32)->nullable()->after('gateway_idempotency_key');
            $table->string('failure_code', 64)->nullable()->after('failure_reason');
            $table->timestamp('processing_started_at')->nullable()->after('approved_at');
            $table->timestamp('reconciled_at')->nullable()->after('processed_at');

            $table->unique('gateway_refund_id', 'or_gateway_refund_unique');
            $table->unique('gateway_idempotency_key', 'or_gateway_idem_unique');
        });

        Schema::table('order_refund_events', function (Blueprint $table): void {
            $table->unsignedSmallInteger('attempt_no')->nullable()->after('to_status');
            $table->string('source', 24)->nullable()->after('attempt_no');
        });
    }

    public function down(): void
    {
        Schema::table('order_refund_events', function (Blueprint $table): void {
            $table->dropColumn(['attempt_no', 'source']);
        });

        Schema::table('order_refunds', function (Blueprint $table): void {
            $table->dropUnique('or_gateway_refund_unique');
            $table->dropUnique('or_gateway_idem_unique');
            $table->dropColumn([
                'destination',
                'gateway_idempotency_key',
                'gateway_status',
                'failure_code',
                'processing_started_at',
                'reconciled_at',
            ]);
        });
    }
};
