<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agronomists', function (Blueprint $table): void {
            $table->id();
            $table->string('agronomist_code', 32)->unique();
            $table->string('name', 150);
            $table->string('qualification', 180);
            $table->text('short_bio')->nullable();
            $table->string('credentials', 255)->nullable();
            $table->string('photo_disk', 30)->nullable();
            $table->string('photo_path', 255)->nullable();
            $table->string('photo_original_name', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'name'], 'agronomists_active_name_idx');
        });

        Schema::create('product_verifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('agronomist_id')->constrained('agronomists')->restrictOnDelete();
            $table->string('status', 32)->default('pending');
            $table->date('verified_at')->nullable();
            $table->text('verification_note')->nullable();
            $table->string('document_disk', 30)->nullable();
            $table->string('document_path', 255)->nullable();
            $table->string('document_original_name', 255)->nullable();
            $table->boolean('is_current')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['product_id', 'is_current'], 'product_verifications_current_idx');
            $table->index(['agronomist_id', 'status'], 'product_verifications_agronomist_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_verifications');
        Schema::dropIfExists('agronomists');
    }
};
