<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('customer_addresses', function (Blueprint $table): void {
            $table->foreignId('service_area_id')
                ->nullable()
                ->after('pincode_id')
                ->constrained('service_areas')
                ->restrictOnDelete();
            $table->string('service_area_match_type', 24)
                ->nullable()
                ->after('service_area_id')
                ->index();
            $table->foreignId('service_area_linked_by')
                ->nullable()
                ->after('service_area_match_type')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestamp('service_area_linked_at')
                ->nullable()
                ->after('service_area_linked_by');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customer_addresses', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('service_area_linked_by');
            $table->dropConstrainedForeignId('service_area_id');
            $table->dropColumn(['service_area_match_type', 'service_area_linked_at']);
        });
    }
};
