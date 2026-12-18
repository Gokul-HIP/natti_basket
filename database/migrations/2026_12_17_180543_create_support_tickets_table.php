<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $table): void {
            $table->id();
            $table->string('ticket_code', 32);
            $table->foreignId('customer_profile_id')->constrained('customer_profiles')->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->string('category', 32);
            $table->string('subject', 180);
            $table->string('priority', 16)->default('normal');
            $table->string('status', 32)->default('open');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('last_customer_reply_at')->nullable();
            $table->timestamp('last_staff_reply_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique('ticket_code', 'st_ticket_code_unique');
            $table->index(['customer_profile_id', 'status', 'updated_at'], 'st_customer_status_updated_idx');
            $table->index(['assigned_to', 'status'], 'st_assignee_status_idx');
            $table->index(['status', 'priority', 'updated_at'], 'st_status_priority_updated_idx');
            $table->index('order_id', 'st_order_idx');
        });

        DB::table('sequence_counters')->insertOrIgnore([
            'sequence_key' => 'support_ticket_code',
            'current_value' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('support_tickets');
        DB::table('sequence_counters')->where('sequence_key', 'support_ticket_code')->delete();
    }
};
