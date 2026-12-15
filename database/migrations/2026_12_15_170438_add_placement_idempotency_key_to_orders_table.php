<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S5 storefront place-order idempotency (per customer).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('placement_idempotency_key', 64)->nullable()->after('source_channel');
            $table->unique(
                ['customer_profile_id', 'placement_idempotency_key'],
                'orders_customer_place_idem_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropUnique('orders_customer_place_idem_unique');
            $table->dropColumn('placement_idempotency_key');
        });
    }
};
