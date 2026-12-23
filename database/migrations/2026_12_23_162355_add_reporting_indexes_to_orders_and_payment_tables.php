<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the admin dashboard / reporting range queries (placed_at, delivered_at, paid_at, processed_at)
 * and the cashback ledger totals, which previously had no index to range-scan on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->index('placed_at', 'orders_placed_at_idx');
            $table->index(['delivery_status', 'delivered_at'], 'orders_delivery_delivered_idx');
        });

        Schema::table('order_payments', function (Blueprint $table): void {
            $table->index(['status', 'is_sandbox', 'paid_at'], 'op_status_sandbox_paid_idx');
        });

        Schema::table('order_refunds', function (Blueprint $table): void {
            $table->index(['status', 'is_sandbox', 'processed_at'], 'or_status_sandbox_processed_idx');
        });

        Schema::table('wallet_transactions', function (Blueprint $table): void {
            $table->index(['source', 'type'], 'wallet_tx_source_type_idx');
        });
    }

    public function down(): void
    {
        Schema::table('wallet_transactions', function (Blueprint $table): void {
            $table->dropIndex('wallet_tx_source_type_idx');
        });

        Schema::table('order_refunds', function (Blueprint $table): void {
            $table->dropIndex('or_status_sandbox_processed_idx');
        });

        Schema::table('order_payments', function (Blueprint $table): void {
            $table->dropIndex('op_status_sandbox_paid_idx');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_delivery_delivered_idx');
            $table->dropIndex('orders_placed_at_idx');
        });
    }
};
