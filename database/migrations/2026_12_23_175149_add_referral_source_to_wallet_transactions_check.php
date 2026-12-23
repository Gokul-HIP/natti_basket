<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Referral rewards are written to the wallet ledger with source "referral" (a credit when paid, a debit when taken back).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE wallet_transactions DROP CONSTRAINT chk_wallet_tx_source');
        DB::statement("ALTER TABLE wallet_transactions ADD CONSTRAINT chk_wallet_tx_source CHECK (source IN ('cashback', 'refund', 'order_payment', 'admin_adjustment', 'reversal', 'referral'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE wallet_transactions DROP CONSTRAINT chk_wallet_tx_source');
        DB::statement("ALTER TABLE wallet_transactions ADD CONSTRAINT chk_wallet_tx_source CHECK (source IN ('cashback', 'refund', 'order_payment', 'admin_adjustment', 'reversal'))");
    }
};
