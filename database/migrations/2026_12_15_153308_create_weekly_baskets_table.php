<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin-managed Weekly Vegetable Baskets (catalogue bundles with schedule + prices).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('weekly_baskets', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 180);
            $table->text('description')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('display_order')->default(0);
            $table->unsignedBigInteger('calculated_mrp_paise')->default(0);
            $table->unsignedBigInteger('calculated_selling_paise')->default(0);
            $table->unsignedBigInteger('mrp_paise')->default(0);
            $table->unsignedBigInteger('selling_price_paise')->default(0);
            $table->boolean('prices_manual')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(
                ['is_active', 'starts_at', 'ends_at', 'display_order'],
                'weekly_baskets_visibility_idx',
            );
        });

        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE weekly_baskets ADD CONSTRAINT weekly_baskets_ends_after_starts_check CHECK (ends_at >= starts_at)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('weekly_baskets');
    }
};
