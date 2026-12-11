<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        // Start at the highest existing NB-CUS-* numeric suffix so later allocation never collides.
        $maxExisting = (int) DB::table('customer_profiles')
            ->where('customer_code', 'like', 'NB-CUS-%')
            ->selectRaw('MAX(CAST(SUBSTRING(customer_code, 8) AS UNSIGNED)) as max_code')
            ->value('max_code');

        DB::table('sequence_counters')->insertOrIgnore([
            'sequence_key' => 'customer_code',
            'current_value' => $maxExisting,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // If the row already existed from a partial run, never lower it below existing codes.
        DB::table('sequence_counters')
            ->where('sequence_key', 'customer_code')
            ->where('current_value', '<', $maxExisting)
            ->update([
                'current_value' => $maxExisting,
                'updated_at' => $now,
            ]);
    }

    public function down(): void
    {
        DB::table('sequence_counters')->where('sequence_key', 'customer_code')->delete();
    }
};
