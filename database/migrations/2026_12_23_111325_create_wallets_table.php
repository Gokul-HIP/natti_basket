<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One wallet per customer. balance_paise is a cached running total of wallet_transactions and can never go negative.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('balance_paise')->default(0);
            $table->timestamps();

            $table->unique('user_id', 'wallets_user_unique');
        });

        DB::statement('ALTER TABLE wallets ADD CONSTRAINT chk_wallets_balance CHECK (balance_paise >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('wallets');
    }
};
