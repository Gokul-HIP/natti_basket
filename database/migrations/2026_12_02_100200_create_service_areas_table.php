<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('service_areas', function (Blueprint $table): void {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('area_id')->constrained('areas')->restrictOnDelete();
            $table->char('pincode', 6);
            $table->unsignedInteger('delivery_charge_paise')->nullable();
            $table->unsignedInteger('daily_capacity')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['area_id', 'pincode'], 'service_areas_area_id_pincode_unique');
            $table->index(['pincode', 'is_active'], 'service_areas_pincode_active_idx');
            $table->index(['area_id', 'is_active'], 'service_areas_area_id_active_idx');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement(
                "ALTER TABLE `service_areas` ADD CONSTRAINT `service_areas_pincode_format_chk` CHECK (`pincode` REGEXP '^[1-9][0-9]{5}$')"
            );
            DB::statement(
                'ALTER TABLE `service_areas` ADD CONSTRAINT `service_areas_daily_capacity_chk` CHECK (`daily_capacity` IS NULL OR `daily_capacity` >= 1)'
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_areas');
    }
};
