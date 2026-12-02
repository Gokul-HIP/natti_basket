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
        Schema::create('customer_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('customer_code', 32)->unique();
            $table->string('customer_type', 32)->default('retail')->index();
            $table->string('registration_source', 32)->default('admin')->index();
            $table->string('alternate_mobile_number', 20)->nullable();
            $table->string('preferred_contact_method', 24)->default('whatsapp');
            $table->date('date_of_birth')->nullable();
            $table->string('profile_photo', 255)->nullable();
            $table->foreignId('referred_by')->nullable()->constrained('customer_profiles')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_profiles');
    }
};
