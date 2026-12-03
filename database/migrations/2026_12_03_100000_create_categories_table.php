<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->unsignedTinyInteger('depth')->default(0);
            $table->string('name', 120);
            $table->string('name_kn', 160)->nullable();
            $table->string('slug', 140)->unique();
            $table->text('description')->nullable();
            $table->string('image_path', 255)->nullable();
            $table->unsignedInteger('display_order')->default(0);
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'display_order'], 'categories_active_order_idx');
            $table->index(['parent_id', 'display_order'], 'categories_parent_order_idx');
        });

        DB::statement('ALTER TABLE categories ADD CONSTRAINT categories_depth_check CHECK (depth <= 9)');
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
