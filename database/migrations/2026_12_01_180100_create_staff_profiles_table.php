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
        Schema::create('staff_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('employee_code', 40)->unique();
            $table->string('designation', 100);
            $table->string('department', 100);
            $table->date('joining_date')->nullable();
            $table->string('profile_photo', 255)->nullable();
            $table->string('contact_number', 20)->nullable();
            $table->string('alternate_contact_number', 20)->nullable();
            $table->text('address')->nullable();
            $table->string('employment_status', 32)->default('active')->index();
            $table->unsignedBigInteger('assigned_store_id')->nullable()->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('staff_profiles');
    }
};
