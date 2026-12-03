<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->string('sku', 64)->unique();
            $table->string('name', 160);
            $table->string('name_kn', 200)->nullable();
            $table->string('slug', 180)->unique();
            $table->string('short_description', 300)->nullable();
            $table->text('description')->nullable();
            $table->decimal('unit_quantity', 10, 3);
            $table->string('unit_of_measure', 24);
            $table->unsignedBigInteger('selling_price_paise');
            $table->unsignedBigInteger('actual_price_paise');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['category_id', 'is_active'], 'products_category_active_idx');
            $table->index(['is_active', 'is_featured'], 'products_active_featured_idx');
            $table->index('name', 'products_name_idx');
        });

        DB::statement('ALTER TABLE products ADD CONSTRAINT products_unit_quantity_check CHECK (unit_quantity > 0)');
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_price_order_check CHECK (selling_price_paise <= actual_price_paise)');
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
