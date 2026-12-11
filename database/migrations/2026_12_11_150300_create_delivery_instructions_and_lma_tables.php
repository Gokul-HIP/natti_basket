<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_instruction_options', function (Blueprint $table): void {
            $table->id();
            $table->string('label', 180);
            $table->string('code', 64)->unique();
            $table->unsignedInteger('display_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('allows_custom_text')->default(false);
            $table->timestamps();

            $table->index(['is_active', 'display_order'], 'dio_active_order_idx');
        });

        Schema::create('last_minute_additions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->unsignedInteger('display_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique('product_id', 'lma_product_unique');
            $table->index(['is_active', 'starts_at', 'ends_at', 'display_order'], 'lma_window_idx');
        });

        DB::statement('ALTER TABLE last_minute_additions ADD CONSTRAINT chk_lma_window CHECK (ends_at > starts_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('last_minute_additions');
        Schema::dropIfExists('delivery_instruction_options');
    }
};
