<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('local_store_service_area', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('local_store_id')->constrained('local_stores')->restrictOnDelete();
            $table->foreignId('service_area_id')->constrained('service_areas')->restrictOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['local_store_id', 'service_area_id'], 'lssa_store_service_area_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('local_store_service_area');
    }
};
