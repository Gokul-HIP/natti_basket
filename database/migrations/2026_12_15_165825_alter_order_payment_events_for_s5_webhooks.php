<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * D9: extend order_payment_events for Razorpay webhook idempotency.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_payment_events', function (Blueprint $table): void {
            $table->string('processing_status', 32)->default('processed')->after('gateway_event_id');
            $table->foreignId('razorpay_payment_id')->nullable()->after('order_payment_id')->constrained('razorpay_payments')->nullOnDelete();
            $table->timestamp('processed_at')->nullable()->after('created_at');
        });

        // Unique gateway event id when present (NULL-safe via generated column).
        DB::statement("ALTER TABLE order_payment_events ADD COLUMN gateway_event_key VARCHAR(120) AS (CASE WHEN gateway_event_id IS NULL OR gateway_event_id = '' THEN NULL ELSE gateway_event_id END) STORED");
        DB::statement('ALTER TABLE order_payment_events ADD UNIQUE KEY ope_gateway_event_key_unique (gateway_event_key)');
        DB::statement('ALTER TABLE order_payment_events ADD INDEX ope_processing_status_idx (processing_status)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE order_payment_events DROP INDEX ope_gateway_event_key_unique');
        DB::statement('ALTER TABLE order_payment_events DROP INDEX ope_processing_status_idx');
        DB::statement('ALTER TABLE order_payment_events DROP COLUMN gateway_event_key');

        Schema::table('order_payment_events', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('razorpay_payment_id');
            $table->dropColumn(['processing_status', 'processed_at']);
        });
    }
};
