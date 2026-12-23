<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * An order used to have at most one Paid payment (unique paid_order_id). An order can now be paid by two tenders:
 * the gateway (cash) and the customer's wallet. The unique key becomes "one paid payment per order per tender".
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE order_payments DROP INDEX op_paid_order_unique');
        DB::statement('ALTER TABLE order_payments DROP COLUMN paid_order_id');
        DB::statement("ALTER TABLE order_payments ADD COLUMN paid_order_tender VARCHAR(40) AS (CASE WHEN status = 'paid' THEN CONCAT(order_id, ':', CASE WHEN gateway = 'wallet' THEN 'wallet' ELSE 'cash' END) ELSE NULL END) STORED");
        DB::statement('ALTER TABLE order_payments ADD CONSTRAINT op_paid_order_tender_unique UNIQUE (paid_order_tender)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE order_payments DROP INDEX op_paid_order_tender_unique');
        DB::statement('ALTER TABLE order_payments DROP COLUMN paid_order_tender');
        DB::statement("ALTER TABLE order_payments ADD COLUMN paid_order_id BIGINT UNSIGNED AS (CASE WHEN status = 'paid' THEN order_id ELSE NULL END) STORED");
        DB::statement('ALTER TABLE order_payments ADD CONSTRAINT op_paid_order_unique UNIQUE (paid_order_id)');
    }
};
