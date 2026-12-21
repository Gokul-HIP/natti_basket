<?php

namespace Database\Factories;

use App\Models\Blog;
use App\Models\BlogImage;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Blog>
 */
class BlogFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = fake()->unique()->sentence(5);

        return [
            'title' => rtrim($title, '.'),
            'slug' => Str::slug($title).'-'.fake()->unique()->numberBetween(100, 99999),
            'content' => '<p>'.fake()->paragraph().'</p><p>'.fake()->paragraph().'</p>',
            'is_enabled' => true,
            'published_at' => now()->subDay(),
        ];
    }

    public function withPrimaryImage(): static
    {
        return $this->afterCreating(function (Blog $blog): void {
            BlogImage::factory()->primary()->create(['blog_id' => $blog->id]);
        });
    }

    public function disabled(): static
    {
        return $this->state(fn (): array => ['is_enabled' => false]);
    }

    public function scheduled(): static
    {
        return $this->state(fn (): array => ['published_at' => now()->addDays(3)]);
    }
}
