<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blog_images', function (Blueprint $table): void {
            $table->id();
            // Null while an image is uploaded but its blog has not been saved yet.
            $table->foreignId('blog_id')->nullable()->constrained('blogs')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 20)->default('featured');
            $table->string('disk', 40)->default('local');
            $table->string('path');
            $table->string('original_name')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->index(['blog_id', 'kind', 'sort_order']);
            $table->index('path');
        });

        $this->copyLegacyFeaturedImages();
    }

    /**
     * Copy each blog's old single featured image in as its primary featured image.
     * Idempotent: blogs that already have a featured image row are skipped.
     * The legacy blogs.featured_image_* columns are left untouched (no longer read).
     */
    public function copyLegacyFeaturedImages(): void
    {
        $now = now();

        DB::table('blogs')
            ->whereNotNull('featured_image_path')
            ->orderBy('id')
            ->each(function (object $blog) use ($now): void {
                $alreadyCopied = DB::table('blog_images')
                    ->where('blog_id', $blog->id)
                    ->where('kind', 'featured')
                    ->exists();

                if ($alreadyCopied) {
                    return;
                }

                DB::table('blog_images')->insert([
                    'blog_id' => $blog->id,
                    'uploaded_by' => $blog->created_by,
                    'kind' => 'featured',
                    'disk' => $blog->featured_image_disk ?: 'local',
                    'path' => $blog->featured_image_path,
                    'original_name' => $blog->featured_image_original_name,
                    'sort_order' => 0,
                    'is_primary' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_images');
    }
};
