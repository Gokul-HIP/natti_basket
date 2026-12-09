<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('sequence_counters')->insertOrIgnore([
            'sequence_key' => 'inventory_transfer_code',
            'current_value' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('sequence_counters')->where('sequence_key', 'inventory_transfer_code')->delete();
    }
};
