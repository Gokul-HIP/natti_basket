<?php

namespace App\Models;

use App\Enums\BlogImageKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'blog_id',
    'uploaded_by',
    'kind',
    'disk',
    'path',
    'original_name',
    'sort_order',
    'is_primary',
])]
class BlogImage extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'blog_id' => 'integer',
            'uploaded_by' => 'integer',
            'kind' => BlogImageKind::class,
            'sort_order' => 'integer',
            'is_primary' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Blog, $this>
     */
    public function blog(): BelongsTo
    {
        return $this->belongsTo(Blog::class);
    }

    public function adminUrl(): string
    {
        return route('admin.blogs.images.show', ['image' => $this->id], false);
    }

    public function storefrontUrl(): string
    {
        return route('storefront.blog.image', ['image' => $this->id], false);
    }
}
