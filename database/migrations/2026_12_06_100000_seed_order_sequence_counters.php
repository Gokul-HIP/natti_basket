<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('sequence_counters')->insertOrIgnore([
            [
                'sequence_key' => 'order_code',
                'current_value' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'sequence_key' => 'payment_reference',
                'current_value' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'sequence_key' => 'refund_reference',
                'current_value' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'sequence_key' => 'order_return_code',
                'current_value' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        DB::table('sequence_counters')->whereIn('sequence_key', [
            'order_code',
            'payment_reference',
            'refund_reference',
            'order_return_code',
        ])->delete();
    }
};
