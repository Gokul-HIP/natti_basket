<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per paid webview order: the unique order_id is what makes the
     * WhatsApp confirmation send-once, and the row records the send outcome.
     */
    public function up(): void
    {
        Schema::create('whatsapp_order_confirmations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained('orders')->cascadeOnDelete();
            $table->foreignId('customer_profile_id')->constrained('customer_profiles')->restrictOnDelete();
            $table->string('phone', 20)->nullable();
            $table->string('status', 24);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('failure_reason', 191)->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_order_confirmations');
    }
};
