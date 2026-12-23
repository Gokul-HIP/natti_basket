<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Immutable wallet ledger. Rows are never updated or deleted; a correction is a new row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wallet_id')->constrained('wallets')->restrictOnDelete();
            $table->string('type', 16);
            $table->unsignedBigInteger('amount_paise');
            $table->unsignedBigInteger('balance_after_paise');
            $table->string('source', 32);
            $table->foreignId('order_id')->nullable()->constrained('orders')->restrictOnDelete();
            $table->foreignId('order_refund_id')->nullable()->constrained('order_refunds')->restrictOnDelete();
            $table->string('idempotency_key', 120);
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique('idempotency_key', 'wallet_tx_idempotency_unique');
            $table->index(['wallet_id', 'id'], 'wallet_tx_wallet_idx');
            $table->index(['order_id', 'source'], 'wallet_tx_order_source_idx');
        });

        DB::statement('ALTER TABLE wallet_transactions ADD CONSTRAINT chk_wallet_tx_amount CHECK (amount_paise > 0)');
        DB::statement("ALTER TABLE wallet_transactions ADD CONSTRAINT chk_wallet_tx_type CHECK (type IN ('credit', 'debit'))");
        DB::statement("ALTER TABLE wallet_transactions ADD CONSTRAINT chk_wallet_tx_source CHECK (source IN ('cashback', 'refund', 'order_payment', 'admin_adjustment', 'reversal'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_transactions');
    }
};
