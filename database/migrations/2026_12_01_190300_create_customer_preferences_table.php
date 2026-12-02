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
        Schema::create('customer_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_profile_id')->unique()->constrained('customer_profiles')->restrictOnDelete();
            $table->string('preferred_channel', 24)->default('whatsapp');
            $table->boolean('order_updates_email')->default(true);
            $table->boolean('order_updates_sms')->default(true);
            $table->boolean('order_updates_whatsapp')->default(true);
            $table->boolean('marketing_email_consent')->default(false);
            $table->boolean('marketing_sms_consent')->default(false);
            $table->boolean('marketing_whatsapp_consent')->default(false);
            $table->timestamp('marketing_consent_updated_at')->nullable();
            $table->string('default_delivery_instructions', 500)->nullable();
            $table->json('preferences_meta')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_preferences');
    }
};
