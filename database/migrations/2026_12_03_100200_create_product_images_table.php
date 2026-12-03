<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_images', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('disk', 32)->default('local');
            $table->string('path', 255);
            $table->string('original_name', 160)->nullable();
            $table->string('mime_type', 64);
            $table->unsignedInteger('size_bytes');
            $table->boolean('is_primary')->default(false);
            $table->tinyInteger('primary_flag')->storedAs('CASE WHEN is_primary = 1 THEN 1 ELSE NULL END');
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();

            $table->unique(['product_id', 'primary_flag'], 'product_images_single_primary_unique');
            $table->index(['product_id', 'display_order'], 'product_images_product_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_images');
    }
};
