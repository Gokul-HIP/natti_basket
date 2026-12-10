<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE orders DROP CONSTRAINT chk_orders_min_subtotal');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE orders ADD CONSTRAINT chk_orders_min_subtotal CHECK ((subtotal_paise - discount_paise) >= 100000)');
    }
};
