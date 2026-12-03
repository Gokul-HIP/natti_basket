<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_partners', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('partner_code', 32)->unique();
            $table->text('address')->nullable();
            $table->string('profile_photo_path', 255)->nullable();
            $table->string('vehicle_type', 32);
            $table->string('vehicle_registration_number', 40);
            $table->date('joining_date')->nullable();
            $table->string('availability_status', 24)->default('unavailable');
            $table->boolean('auto_assign_enabled')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'availability_status', 'auto_assign_enabled'], 'dp_active_avail_auto_idx');
            $table->index('vehicle_type', 'dp_vehicle_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_partners');
    }
};
