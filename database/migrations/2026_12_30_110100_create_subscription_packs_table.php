<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_packs', function (Blueprint $table): void {
            $table->id();
            $table->date('delivery_date')->index();
            // Holds delivery_date while pack is non-cancelled (enforces one active pack per date).
            $table->date('active_delivery_date')->nullable()->unique();
            $table->string('name', 120);
            $table->string('status', 32)->default('draft')->index();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('orders_created_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_packs');
    }
};
