<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_slots', function (Blueprint $table): void {
            $table->string('order_slot', 24)->nullable()->unique()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('subscription_slots', function (Blueprint $table): void {
            $table->dropUnique(['order_slot']);
            $table->dropColumn('order_slot');
        });
    }
};
