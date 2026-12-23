<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One stable referral code per customer (NB-REF-XXXXXX), created the first time they open or share it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referral_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('code', 16);
            $table->timestamp('created_at')->useCurrent();

            $table->unique('user_id', 'referral_codes_user_unique');
            $table->unique('code', 'referral_codes_code_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referral_codes');
    }
};
