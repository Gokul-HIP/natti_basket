<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_ticket_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained('support_tickets')->restrictOnDelete();
            $table->string('event_type', 32);
            $table->string('from_value', 64)->nullable();
            $table->string('to_value', 64)->nullable();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 500)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['support_ticket_id', 'created_at'], 'ste_ticket_created_idx');
            $table->index('event_type', 'ste_event_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_ticket_events');
    }
};
