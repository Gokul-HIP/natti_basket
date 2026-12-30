<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_price_tiers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('members')->unique();
            $table->unsignedBigInteger('price_paise');
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_price_tiers');
    }
};
