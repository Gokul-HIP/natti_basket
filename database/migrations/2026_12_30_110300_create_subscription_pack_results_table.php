<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_pack_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pack_id')->constrained('subscription_packs')->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $table->string('status', 24)->index(); // created | skipped | needs_attention
            $table->string('reason', 255)->nullable();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->unsignedInteger('attempts')->default(1);
            $table->timestamps();

            $table->unique(['pack_id', 'subscription_id']);
            $table->index(['pack_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_pack_results');
    }
};
