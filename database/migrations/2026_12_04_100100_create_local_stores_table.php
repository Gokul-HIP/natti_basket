<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('local_stores', function (Blueprint $table): void {
            $table->id();
            $table->string('store_code', 32)->unique();
            $table->string('name', 140);
            $table->string('contact_person', 120);
            $table->string('mobile_number', 20);
            $table->string('email', 160)->nullable();
            $table->text('address');
            $table->foreignId('city_id')->constrained('cities')->restrictOnDelete();
            $table->foreignId('area_id')->constrained('areas')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->boolean('auto_assign_enabled')->default(false);
            $table->string('partner_assignment_mode', 24)->default('manual');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'auto_assign_enabled'], 'local_stores_active_auto_idx');
            $table->index(['city_id', 'area_id'], 'local_stores_city_area_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('local_stores');
    }
};
