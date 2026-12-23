<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A customer can be referred only once (unique referred_user_id). Reward amounts are snapshotted from the settings
 * when the referral qualifies, so later setting changes never alter what was promised or paid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referrals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('referrer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('referred_user_id')->constrained('users')->restrictOnDelete();
            $table->string('code_used', 16);
            $table->string('status', 16)->default('pending');
            $table->foreignId('first_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->unsignedBigInteger('referrer_reward_paise')->default(0);
            $table->unsignedBigInteger('referred_reward_paise')->default(0);
            $table->string('rejected_reason', 255)->nullable();
            $table->timestamp('qualified_at')->nullable();
            $table->timestamp('rewarded_at')->nullable();
            $table->timestamps();

            $table->unique('referred_user_id', 'referrals_referred_unique');
            $table->index('referrer_id', 'referrals_referrer_idx');
            $table->index('status', 'referrals_status_idx');
        });

        DB::statement("ALTER TABLE referrals ADD CONSTRAINT chk_referrals_status CHECK (status IN ('pending', 'qualified', 'rewarded', 'reversed', 'rejected'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('referrals');
    }
};
