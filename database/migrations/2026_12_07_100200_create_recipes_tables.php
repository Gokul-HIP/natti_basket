<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recipes', function (Blueprint $table): void {
            $table->id();
            $table->string('recipe_code', 32)->unique();
            $table->string('title', 180);
            $table->string('slug', 200)->unique();
            $table->string('thumbnail_disk', 30)->nullable();
            $table->string('thumbnail_path', 255)->nullable();
            $table->string('thumbnail_original_name', 255)->nullable();
            $table->string('short_description', 400)->nullable();
            $table->json('ingredients')->nullable();
            $table->json('preparation_steps')->nullable();
            $table->unsignedInteger('prep_time_minutes')->nullable();
            $table->unsignedInteger('cook_time_minutes')->nullable();
            $table->unsignedInteger('servings')->nullable();
            $table->string('difficulty', 32)->nullable();
            $table->json('tags')->nullable();
            $table->string('status', 32)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'published_at'], 'recipes_status_published_idx');
        });

        Schema::create('product_recipe', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('recipe_id')->constrained('recipes')->cascadeOnDelete();
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();

            $table->unique(['product_id', 'recipe_id'], 'product_recipe_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_recipe');
        Schema::dropIfExists('recipes');
    }
};
