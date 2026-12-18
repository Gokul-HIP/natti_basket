<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_logs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('notification_type', 64);
            $table->nullableMorphs('notifiable');
            $table->string('channel', 32);
            $table->string('status', 32);
            $table->string('provider_message_id')->nullable();
            $table->text('error')->nullable();
            $table->json('payload')->nullable();
            $table->nullableMorphs('related');
            $table->string('dedupe_key', 191)->nullable();
            $table->timestamps();

            $table->index('notification_type');
            $table->index('status');
            $table->index('dedupe_key');
            $table->index(['notification_type', 'dedupe_key', 'notifiable_id'], 'notification_logs_dedupe_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_logs');
    }
};
