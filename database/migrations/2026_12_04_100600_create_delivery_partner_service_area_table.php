<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_partner_service_area', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('delivery_partner_id')->constrained('delivery_partners')->restrictOnDelete();
            $table->foreignId('service_area_id')->constrained('service_areas')->restrictOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['delivery_partner_id', 'service_area_id'], 'dpsa_partner_service_area_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_partner_service_area');
    }
};
