<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CategoryService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function create(User $actor, array $data): Category
    {
        Gate::forUser($actor)->authorize('create', Category::class);

        $name = trim((string) $data['name']);
        $slug = Str::slug((string) (($data['slug'] ?? '') ?: $name));
        $parentId = ! empty($data['parent_id']) ? (int) $data['parent_id'] : null;

        if ($slug === '') {
            throw ValidationException::withMessages(['slug' => 'A valid category slug is required.']);
        }

        $category = DB::transaction(function () use ($actor, $data, $name, $slug, $parentId): Category {
            if (Category::query()->where('slug', $slug)->exists()) {
                throw ValidationException::withMessages(['slug' => 'This category slug is already in use.']);
            }

            $depth = 0;
            if ($parentId !== null) {
                $parent = Category::query()->lockForUpdate()->find($parentId);
                if ($parent === null) {
                    throw ValidationException::withMessages(['parent_id' => 'Selected parent category does not exist.']);
                }
                $depth = $parent->depth + 1;
                if ($depth > Category::MAX_DEPTH) {
                    throw ValidationException::withMessages(['parent_id' => 'Category hierarchy cannot exceed 10 levels.']);
                }
            }

            return Category::create([
                'parent_id' => $parentId,
                'depth' => $depth,
                'name' => $name,
                'name_kn' => trim((string) ($data['name_kn'] ?? '')) ?: null,
                'slug' => $slug,
                'description' => trim((string) ($data['description'] ?? '')) ?: null,
                'image_path' => $data['image_path'] ?? null,
                'display_order' => (int) ($data['display_order'] ?? (Category::query()->count() + 1)),
                'is_featured' => (bool) ($data['is_featured'] ?? false),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
        });

        $this->auditLogger->log(
            action: 'category.created',
            subject: $category,
            targetLabel: $category->name,
            newState: ['slug' => $category->slug, 'is_active' => $category->is_active, 'is_featured' => $category->is_featured],
        );

        return $category;
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function update(User $actor, Category $category, array $data): Category
    {
        Gate::forUser($actor)->authorize('update', $category);

        $name = trim((string) $data['name']);
        $slug = Str::slug((string) (($data['slug'] ?? '') ?: $name));
        $newParentId = ! empty($data['parent_id']) ? (int) $data['parent_id'] : null;

        if ($slug === '') {
            throw ValidationException::withMessages(['slug' => 'A valid category slug is required.']);
        }

        $previous = [
            'parent_id' => $category->parent_id,
            'name' => $category->name,
            'slug' => $category->slug,
            'is_active' => $category->is_active,
            'is_featured' => $category->is_featured,
        ];

        $updated = DB::transaction(function () use ($actor, $category, $data, $name, $slug, $newParentId): Category {
            $all = Category::query()->lockForUpdate()->get()->keyBy('id');
            $locked = $all->get($category->id);
            if (! $locked) {
                throw ValidationException::withMessages(['name' => 'Category not found.']);
            }

            if (Category::query()->where('slug', $slug)->whereKeyNot($locked->id)->exists()) {
                throw ValidationException::withMessages(['slug' => 'This category slug is already in use.']);
            }

            if ($newParentId === $locked->id) {
                throw ValidationException::withMessages(['parent_id' => 'A category cannot be its own parent.']);
            }

            $descendantIds = $this->collectDescendantIds($all, $locked->id);
            if ($newParentId !== null) {
                if (! $all->has($newParentId)) {
                    throw ValidationException::withMessages(['parent_id' => 'Selected parent category does not exist.']);
                }
                if (in_array($newParentId, $descendantIds, true)) {
                    throw ValidationException::withMessages(['parent_id' => 'Moving a category under its own descendant would create a cycle.']);
                }
            }

            $newDepth = $newParentId !== null ? ($all[$newParentId]->depth + 1) : 0;
            $subtreeHeight = $this->maxRelativeDescendantDepth($all, $locked->id);
            if ($newDepth + $subtreeHeight > Category::MAX_DEPTH) {
                throw ValidationException::withMessages(['parent_id' => 'Moving this category would exceed the maximum depth of 10 levels.']);
            }

            $nextActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $locked->is_active;
            if (! $nextActive && $locked->is_active) {
                $this->assertCanDeactivate($locked);
            }

            $locked->update([
                'parent_id' => $newParentId,
                'depth' => $newDepth,
                'name' => $name,
                'name_kn' => trim((string) ($data['name_kn'] ?? '')) ?: null,
                'slug' => $slug,
                'description' => trim((string) ($data['description'] ?? '')) ?: null,
                'image_path' => array_key_exists('image_path', $data) ? $data['image_path'] : $locked->image_path,
                'display_order' => (int) ($data['display_order'] ?? $locked->display_order),
                'is_featured' => (bool) ($data['is_featured'] ?? $locked->is_featured),
                'is_active' => $nextActive,
                'updated_by' => $actor->id,
            ]);

            $this->recalculateDescendantDepths($all, $locked->id, $newDepth, $actor->id);

            return $locked->fresh();
        });

        $this->auditLogger->log(
            action: 'category.updated',
            subject: $updated,
            targetLabel: $updated->name,
            previousState: $previous,
            newState: ['parent_id' => $updated->parent_id, 'name' => $updated->name, 'slug' => $updated->slug, 'is_active' => $updated->is_active, 'is_featured' => $updated->is_featured],
        );

        return $updated;
    }

    /**
     * @throws ValidationException
     */
    public function toggleStatus(User $actor, Category $category, ?bool $isActive = null): Category
    {
        Gate::forUser($actor)->authorize('toggleStatus', $category);

        $updated = DB::transaction(function () use ($actor, $category, $isActive): Category {
            $locked = Category::query()->lockForUpdate()->findOrFail($category->id);
            $nextActive = $isActive ?? ! $locked->is_active;

            if (! $nextActive) {
                $this->assertCanDeactivate($locked);
            }

            $locked->update([
                'is_active' => $nextActive,
                'updated_by' => $actor->id,
            ]);

            return $locked->fresh();
        });

        $this->auditLogger->log(
            action: $updated->is_active ? 'category.activated' : 'category.deactivated',
            subject: $updated,
            targetLabel: $updated->name,
            previousState: ['is_active' => ! $updated->is_active],
            newState: ['is_active' => $updated->is_active],
        );

        return $updated;
    }

    public function moveOrder(User $actor, int $categoryId, string $direction): void
    {
        Gate::forUser($actor)->authorize('reorder', Category::class);

        DB::transaction(function () use ($actor, $categoryId, $direction): void {
            $ordered = Category::query()
                ->orderBy('display_order')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->values();

            $index = $ordered->search(static fn (Category $c): bool => $c->id === $categoryId);
            if ($index === false) {
                return;
            }

            $swapIndex = $direction === 'up' ? $index - 1 : $index + 1;
            if (! isset($ordered[$swapIndex])) {
                return;
            }

            $items = $ordered->all();
            $temp = $items[$index];
            $items[$index] = $items[$swapIndex];
            $items[$swapIndex] = $temp;

            foreach ($items as $seq => $item) {
                $item->update([
                    'display_order' => $seq + 1,
                    'updated_by' => $actor->id,
                ]);
            }
        });
    }

    /**
     * @throws ValidationException
     */
    public function delete(User $actor, Category $category, CatalogueMediaService $media): void
    {
        Gate::forUser($actor)->authorize('delete', $category);

        $imagePath = DB::transaction(function () use ($category): ?string {
            $locked = Category::query()->lockForUpdate()->findOrFail($category->id);

            if ($locked->children()->exists()) {
                throw ValidationException::withMessages([
                    'delete' => 'Cannot delete a category that has child categories.',
                ]);
            }

            if ($locked->products()->exists()) {
                throw ValidationException::withMessages([
                    'delete' => 'Cannot delete a category while products are assigned to it.',
                ]);
            }

            $path = $locked->image_path;
            $locked->delete();

            return $path;
        });

        $this->auditLogger->log(
            action: 'category.deleted',
            subject: $category,
            targetLabel: $category->name,
        );

        if ($imagePath) {
            $media->deleteIfUnreferenced($imagePath, $this->allReferencedImagePaths());
        }
    }

    /**
     * Build depth-first pre-order active category options for hierarchical dropdowns.
     *
     * @return array<string, string>
     */
    public function activeHierarchyOptions(bool $includeKannada = false): array
    {
        $categories = Category::query()
            ->active()
            ->orderBy('display_order')
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'parent_id', 'depth', 'name', 'name_kn']);

        $byParent = [];
        $activeIds = [];
        foreach ($categories as $cat) {
            $activeIds[$cat->id] = true;
            $key = $cat->parent_id ?? 0;
            $byParent[$key][] = $cat;
        }

        $options = [];
        $visited = [];

        $walk = function (int $parentId, int $level) use (&$walk, &$options, &$visited, $byParent, $includeKannada): void {
            foreach ($byParent[$parentId] ?? [] as $cat) {
                if (isset($visited[$cat->id])) {
                    continue;
                }
                $visited[$cat->id] = true;
                $prefix = str_repeat('— ', $level);
                $label = $prefix.$cat->name;
                if ($includeKannada && ! empty($cat->name_kn)) {
                    $label .= " ({$cat->name_kn})";
                }
                $options[(string) $cat->id] = $label;
                $walk($cat->id, $level + 1);
            }
        };

        $walk(0, 0);

        // Include any active categories whose parent is inactive as top-level fallback nodes
        foreach ($categories as $cat) {
            if (! isset($visited[$cat->id]) && ($cat->parent_id === null || ! isset($activeIds[$cat->parent_id]))) {
                $walk($cat->id, 0);
            }
        }

        return $options;
    }

    /**
     * Collect the given category ID together with all descendant category IDs.
     *
     * @return list<int>
     */
    public function descendantIdsInclusive(int $categoryId, bool $activeOnly = true): array
    {
        $query = Category::query()->select(['id', 'parent_id']);
        if ($activeOnly) {
            $query->where('is_active', true);
        }

        $rows = $query->get();
        $childrenByParent = [];
        $exists = false;

        foreach ($rows as $row) {
            if ($row->id === $categoryId) {
                $exists = true;
            }
            if ($row->parent_id !== null) {
                $childrenByParent[$row->parent_id][] = $row->id;
            }
        }

        if (! $exists) {
            return [$categoryId];
        }

        $ids = [$categoryId];
        $queue = [$categoryId];
        $seen = [$categoryId => true];

        while ($queue !== []) {
            $current = array_shift($queue);
            foreach ($childrenByParent[$current] ?? [] as $childId) {
                if (! isset($seen[$childId])) {
                    $seen[$childId] = true;
                    $ids[] = $childId;
                    $queue[] = $childId;
                }
            }
        }

        return $ids;
    }

    /**
     * @return list<string>
     */
    public function allReferencedImagePaths(): array
    {
        return Category::query()
            ->whereNotNull('image_path')
            ->pluck('image_path')
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @throws ValidationException
     */
    private function assertCanDeactivate(Category $category): void
    {
        $activeProductCount = Product::query()
            ->where('category_id', $category->id)
            ->where('is_active', true)
            ->count();

        if ($activeProductCount > 0) {
            throw ValidationException::withMessages([
                'status' => "Cannot deactivate '{$category->name}' because {$activeProductCount} active product(s) are assigned to it. Reassign or deactivate those products first.",
            ]);
        }
    }

    /**
     * @param  Collection<int, Category>  $all
     * @return list<int>
     */
    private function collectDescendantIds(Collection $all, int $rootId): array
    {
        $descendants = [];
        $queue = [$rootId];

        while ($queue !== []) {
            $current = array_shift($queue);
            foreach ($all as $cat) {
                if ($cat->parent_id === $current) {
                    $descendants[] = $cat->id;
                    $queue[] = $cat->id;
                }
            }
        }

        return $descendants;
    }

    /**
     * @param  Collection<int, Category>  $all
     */
    private function maxRelativeDescendantDepth(Collection $all, int $rootId): int
    {
        $max = 0;
        foreach ($all as $cat) {
            if ($cat->parent_id === $rootId) {
                $max = max($max, 1 + $this->maxRelativeDescendantDepth($all, $cat->id));
            }
        }

        return $max;
    }

    /**
     * @param  Collection<int, Category>  $all
     */
    private function recalculateDescendantDepths(Collection $all, int $parentId, int $parentDepth, int $actorId): void
    {
        foreach ($all as $cat) {
            if ($cat->parent_id === $parentId) {
                $nextDepth = $parentDepth + 1;
                $cat->update(['depth' => $nextDepth, 'updated_by' => $actorId]);
                $this->recalculateDescendantDepths($all, $cat->id, $nextDepth, $actorId);
            }
        }
    }
}
