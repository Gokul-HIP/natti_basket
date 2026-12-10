<?php

namespace App\Models;

use App\Enums\RecipeDifficulty;
use App\Enums\RecipeStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'recipe_code',
    'title',
    'slug',
    'thumbnail_disk',
    'thumbnail_path',
    'thumbnail_original_name',
    'short_description',
    'ingredients',
    'preparation_steps',
    'prep_time_minutes',
    'cook_time_minutes',
    'servings',
    'difficulty',
    'tags',
    'status',
    'published_at',
    'created_by',
    'updated_by',
])]
class Recipe extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ingredients' => 'array',
            'preparation_steps' => 'array',
            'prep_time_minutes' => 'integer',
            'cook_time_minutes' => 'integer',
            'servings' => 'integer',
            'difficulty' => RecipeDifficulty::class,
            'tags' => 'array',
            'status' => RecipeStatus::class,
            'published_at' => 'datetime',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_recipe')
            ->withPivot(['display_order'])
            ->withTimestamps()
            ->orderBy('product_recipe.display_order')
            ->orderBy('products.name');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('recipes.status', RecipeStatus::Published->value);
    }
}
