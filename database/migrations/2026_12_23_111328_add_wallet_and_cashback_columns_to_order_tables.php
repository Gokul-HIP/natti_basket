<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * wallet_paise is the part of the order total paid from the customer's wallet. payable_amount_paise stays the
 * gross total, so the existing payable CHECK is unchanged. The gateway is charged payable - wallet.
 *
 * order_items.cashback_paise is the cashback snapshot taken at order creation (credited on delivery);
 * cashback_reversed_paise is the part already taken back (or withheld) because of refunds.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->unsignedBigInteger('wallet_paise')->default(0)->after('payable_amount_paise');
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('cashback_paise')->default(0);
            $table->unsignedBigInteger('cashback_reversed_paise')->default(0);
        });

        Schema::table('checkout_payment_attempts', function (Blueprint $table): void {
            $table->unsignedBigInteger('wallet_paise')->default(0)->after('amount_paise');
        });

        DB::statement('ALTER TABLE orders ADD CONSTRAINT chk_orders_wallet CHECK (wallet_paise <= payable_amount_paise)');
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT chk_order_items_cashback CHECK (cashback_reversed_paise <= cashback_paise)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE order_items DROP CONSTRAINT chk_order_items_cashback');
        DB::statement('ALTER TABLE orders DROP CONSTRAINT chk_orders_wallet');

        Schema::table('checkout_payment_attempts', function (Blueprint $table): void {
            $table->dropColumn('wallet_paise');
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn(['cashback_paise', 'cashback_reversed_paise']);
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn('wallet_paise');
        });
    }
};
