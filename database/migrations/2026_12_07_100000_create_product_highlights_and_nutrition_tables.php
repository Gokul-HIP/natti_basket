<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('nutrition_serving_basis', 40)->nullable()->after('is_featured');
            $table->text('nutrition_source_note')->nullable()->after('nutrition_serving_basis');
        });

        Schema::create('product_highlights', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('title', 120);
            $table->string('description', 300)->nullable();
            $table->string('icon_disk', 30)->nullable();
            $table->string('icon_path', 255)->nullable();
            $table->string('icon_original_name', 255)->nullable();
            $table->unsignedInteger('display_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['product_id', 'title'], 'product_highlights_product_title_unique');
            $table->index(['product_id', 'is_active', 'display_order'], 'product_highlights_active_order_idx');
        });

        Schema::create('product_nutrition_facts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('nutrition_type', 40);
            $table->decimal('value', 10, 3);
            $table->string('unit', 16);
            $table->timestamps();

            $table->unique(['product_id', 'nutrition_type'], 'product_nutrition_facts_product_type_unique');
        });

        DB::statement('ALTER TABLE product_nutrition_facts ADD CONSTRAINT chk_product_nutrition_non_negative CHECK (value >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('product_nutrition_facts');
        Schema::dropIfExists('product_highlights');

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(['nutrition_serving_basis', 'nutrition_source_note']);
        });
    }
};
