<?php

namespace Database\Factories;

use App\Enums\BlogImageKind;
use App\Models\Blog;
use App\Models\BlogImage;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BlogImage>
 */
class BlogImageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'blog_id' => Blog::factory(),
            'kind' => BlogImageKind::Featured,
            'disk' => 'local',
            'path' => 'catalogue/blogs/'.Str::uuid().'.jpg',
            'original_name' => 'photo.jpg',
            'sort_order' => 0,
            'is_primary' => false,
        ];
    }

    public function primary(): static
    {
        return $this->state(fn (): array => ['is_primary' => true]);
    }

    public function content(): static
    {
        return $this->state(fn (): array => ['kind' => BlogImageKind::Content]);
    }

    public function pending(): static
    {
        return $this->state(fn (): array => ['blog_id' => null]);
    }
}
