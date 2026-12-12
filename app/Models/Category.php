<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'parent_id',
    'depth',
    'name',
    'name_kn',
    'slug',
    'description',
    'image_path',
    'display_order',
    'is_featured',
    'is_active',
    'created_by',
    'updated_by',
])]
class Category extends Model
{
    use HasFactory;

    public const MAX_DEPTH = 9;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'parent_id' => 'integer',
            'depth' => 'integer',
            'display_order' => 'integer',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('display_order')->orderBy('id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'category_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        // qualifyColumn keeps self-referential withCount/with constraints on the related row,
        // not the parent categories alias (hardcoded `categories.is_active` breaks those).
        return $query->where($query->qualifyColumn('is_active'), true);
    }

    /**
     * Active category id plus all active descendant ids (breadth-first, no N+1).
     *
     * @return list<int>
     */
    public function descendantIdsIncludingSelf(): array
    {
        $ids = [(int) $this->id];
        $frontier = [(int) $this->id];

        while ($frontier !== []) {
            $children = self::query()
                ->active()
                ->whereIn('parent_id', $frontier)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $frontier = [];

            foreach ($children as $childId) {
                if (! in_array($childId, $ids, true)) {
                    $ids[] = $childId;
                    $frontier[] = $childId;
                }
            }
        }

        return $ids;
    }
}
