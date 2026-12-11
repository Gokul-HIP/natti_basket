<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deal_campaigns', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('display_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'starts_at', 'ends_at', 'display_order'], 'deal_campaigns_window_idx');
        });

        DB::statement('ALTER TABLE deal_campaigns ADD CONSTRAINT chk_deal_campaigns_window CHECK (ends_at > starts_at)');

        Schema::create('deal_campaign_products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('deal_campaign_id')->constrained('deal_campaigns')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->unsignedBigInteger('regular_price_paise');
            $table->unsignedBigInteger('deal_price_paise');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('display_order')->default(0);
            $table->unsignedTinyInteger('active_product_guard')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['deal_campaign_id', 'product_id'], 'dcp_campaign_product_unique');
            $table->unique(['product_id', 'active_product_guard'], 'dcp_product_active_guard_unique');
            $table->index(['product_id', 'is_active'], 'dcp_product_active_idx');
        });

        DB::statement('ALTER TABLE deal_campaign_products ADD CONSTRAINT chk_dcp_deal_price CHECK (deal_price_paise > 0 AND deal_price_paise < regular_price_paise)');
        DB::statement('ALTER TABLE deal_campaign_products ADD CONSTRAINT chk_dcp_active_guard CHECK (active_product_guard IS NULL OR active_product_guard = 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('deal_campaign_products');
        Schema::dropIfExists('deal_campaigns');
    }
};
