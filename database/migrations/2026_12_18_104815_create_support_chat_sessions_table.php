<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Additive only: one new table, no change to existing support tables.
     *
     * A ticket has many sessions over time but at most ONE open session
     * (ended_at IS NULL). The generated column active_ticket_key is the ticket id
     * while the session is open and NULL once ended; its UNIQUE index makes the
     * database itself reject a second open session for the same ticket
     * (MySQL allows many NULLs in a unique index).
     */
    public function up(): void
    {
        Schema::create('support_chat_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained('support_tickets')->restrictOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('expires_at');
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('extension_count')->default(0);
            $table->foreignId('last_extended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_extended_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('ended_reason', 32)->nullable();
            $table->timestamps();

            $table->unsignedBigInteger('active_ticket_key')
                ->nullable()
                ->virtualAs('IF(ended_at IS NULL, support_ticket_id, NULL)');
            $table->unique('active_ticket_key', 'scs_one_open_session_per_ticket');
            $table->index(['support_ticket_id', 'started_at'], 'scs_ticket_started_idx');
            $table->index(['ended_at', 'expires_at'], 'scs_sweep_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_chat_sessions');
    }
};
