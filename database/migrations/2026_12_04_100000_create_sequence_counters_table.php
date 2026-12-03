<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sequence_counters', function (Blueprint $table): void {
            $table->string('sequence_key', 40)->primary();
            $table->unsignedBigInteger('current_value')->default(0);
            $table->timestamps();
        });

        DB::table('sequence_counters')->insert([
            ['sequence_key' => 'local_store_code', 'current_value' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['sequence_key' => 'delivery_partner_code', 'current_value' => 0, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('sequence_counters');
    }
};
