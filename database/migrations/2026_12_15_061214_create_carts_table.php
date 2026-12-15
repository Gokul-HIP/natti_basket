<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One active storefront cart per authenticated customer user.
 *
 * Rollback drops carts. Cart items are created in a follow-up migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('carts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique('user_id', 'carts_user_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('carts');
    }
};
