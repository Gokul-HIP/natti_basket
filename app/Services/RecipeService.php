<?php

namespace App\Services;

use App\Enums\RecipeDifficulty;
use App\Enums\RecipeStatus;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RecipeService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function generateNextCode(): string
    {
        $nextId = ((int) Recipe::query()->max('id')) + 1;

        do {
            $candidate = 'NB-RCP-'.str_pad((string) $nextId, 4, '0', STR_PAD_LEFT);
            $nextId++;
        } while (Recipe::query()->where('recipe_code', $candidate)->exists());

        return $candidate;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{path: string, original_name: string}|null  $thumbnailSpec
     *
     * @throws ValidationException
     */
    public function create(User $actor, array $data, ?array $thumbnailSpec = null): Recipe
    {
        Gate::forUser($actor)->authorize('create', Recipe::class);

        $validated = $this->validateRecipeData($data);
        $status = RecipeStatus::tryFrom((string) ($data['status'] ?? RecipeStatus::Draft->value)) ?? RecipeStatus::Draft;

        if ($status === RecipeStatus::Published && ! $actor->can('recipes.publish')) {
            throw ValidationException::withMessages(['status' => 'You do not have permission to publish recipes directly.']);
        }

        $slug = $this->uniqueSlug(Str::slug((string) (($data['slug'] ?? '') ?: $validated['title'])));

        $recipe = DB::transaction(function () use ($actor, $validated, $status, $slug, $thumbnailSpec): Recipe {
            $recipe = Recipe::query()->create([
                'recipe_code' => $this->generateNextCode(),
                'title' => $validated['title'],
                'slug' => $slug,
                'thumbnail_disk' => $thumbnailSpec !== null ? CatalogueMediaService::DISK : null,
                'thumbnail_path' => $thumbnailSpec['path'] ?? null,
                'thumbnail_original_name' => $thumbnailSpec['original_name'] ?? null,
                'short_description' => $validated['short_description'],
                'ingredients' => $validated['ingredients'],
                'preparation_steps' => $validated['preparation_steps'],
                'prep_time_minutes' => $validated['prep_time_minutes'],
                'cook_time_minutes' => $validated['cook_time_minutes'],
                'servings' => $validated['servings'],
                'difficulty' => $validated['difficulty'],
                'tags' => $validated['tags'],
                'status' => $status,
                'published_at' => $status === RecipeStatus::Published ? now() : null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->syncProducts($recipe, $validated['product_ids']);

            return $recipe->load(['products']);
        });

        $this->auditLogger->log(
            action: 'recipe.created',
            subject: $recipe,
            targetLabel: "{$recipe->recipe_code} — {$recipe->title}",
            newState: ['status' => $recipe->status->value, 'product_count' => $recipe->products->count()],
        );

        return $recipe;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{path: string, original_name: string}|null  $thumbnailSpec
     *
     * @throws ValidationException
     */
    public function update(User $actor, Recipe $recipe, array $data, ?array $thumbnailSpec = null, bool $removeThumbnail = false): Recipe
    {
        Gate::forUser($actor)->authorize('update', $recipe);

        $validated = $this->validateRecipeData($data);
        $requestedStatus = RecipeStatus::tryFrom((string) ($data['status'] ?? $recipe->status->value)) ?? $recipe->status;

        if ($requestedStatus === RecipeStatus::Published && $recipe->status !== RecipeStatus::Published && ! $actor->can('recipes.publish')) {
            throw ValidationException::withMessages(['status' => 'You do not have permission to publish recipes.']);
        }
        if ($requestedStatus === RecipeStatus::Archived && $recipe->status !== RecipeStatus::Archived && ! $actor->can('recipes.archive')) {
            throw ValidationException::withMessages(['status' => 'You do not have permission to archive recipes.']);
        }

        $previousStatus = $recipe->status->value;

        $updated = DB::transaction(function () use ($actor, $recipe, $validated, $requestedStatus, $thumbnailSpec, $removeThumbnail): Recipe {
            $locked = Recipe::query()->lockForUpdate()->findOrFail($recipe->id);

            $thumbDisk = $locked->thumbnail_disk;
            $thumbPath = $locked->thumbnail_path;
            $thumbName = $locked->thumbnail_original_name;

            if ($thumbnailSpec !== null) {
                $thumbDisk = CatalogueMediaService::DISK;
                $thumbPath = $thumbnailSpec['path'];
                $thumbName = $thumbnailSpec['original_name'];
            } elseif ($removeThumbnail) {
                $thumbDisk = null;
                $thumbPath = null;
                $thumbName = null;
            }

            $locked->update([
                'title' => $validated['title'],
                'thumbnail_disk' => $thumbDisk,
                'thumbnail_path' => $thumbPath,
                'thumbnail_original_name' => $thumbName,
                'short_description' => $validated['short_description'],
                'ingredients' => $validated['ingredients'],
                'preparation_steps' => $validated['preparation_steps'],
                'prep_time_minutes' => $validated['prep_time_minutes'],
                'cook_time_minutes' => $validated['cook_time_minutes'],
                'servings' => $validated['servings'],
                'difficulty' => $validated['difficulty'],
                'tags' => $validated['tags'],
                'status' => $requestedStatus,
                'published_at' => $requestedStatus === RecipeStatus::Published ? ($locked->published_at ?? now()) : null,
                'updated_by' => $actor->id,
            ]);

            $this->syncProducts($locked, $validated['product_ids']);

            return $locked->fresh(['products']);
        });

        $this->auditLogger->log(
            action: 'recipe.updated',
            subject: $updated,
            targetLabel: "{$updated->recipe_code} — {$updated->title}",
            previousState: ['status' => $previousStatus],
            newState: ['status' => $updated->status->value, 'product_count' => $updated->products->count()],
        );

        return $updated;
    }

    public function setStatus(User $actor, Recipe $recipe, RecipeStatus $targetStatus): Recipe
    {
        if ($targetStatus === RecipeStatus::Archived) {
            Gate::forUser($actor)->authorize('archive', $recipe);
        } else {
            Gate::forUser($actor)->authorize('publish', $recipe);
        }

        $previousStatus = $recipe->status->value;

        $updated = DB::transaction(function () use ($actor, $recipe, $targetStatus): Recipe {
            $locked = Recipe::query()->lockForUpdate()->findOrFail($recipe->id);
            $locked->update([
                'status' => $targetStatus,
                'published_at' => $targetStatus === RecipeStatus::Published ? ($locked->published_at ?? now()) : null,
                'updated_by' => $actor->id,
            ]);

            return $locked->fresh();
        });

        $this->auditLogger->log(
            action: 'recipe.status_updated',
            subject: $updated,
            targetLabel: "{$updated->recipe_code} — {$updated->title}",
            previousState: ['status' => $previousStatus],
            newState: ['status' => $updated->status->value],
        );

        return $updated;
    }

    /**
     * @return list<string>
     */
    public function allReferencedThumbnailPaths(): array
    {
        return Recipe::query()
            ->whereNotNull('thumbnail_path')
            ->pluck('thumbnail_path')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{
     *     title: string,
     *     short_description: ?string,
     *     ingredients: list<array{name: string, quantity: string, unit: string}>,
     *     preparation_steps: list<string>,
     *     prep_time_minutes: ?int,
     *     cook_time_minutes: ?int,
     *     servings: ?int,
     *     difficulty: ?string,
     *     tags: list<string>,
     *     product_ids: list<int>
     * }
     *
     * @throws ValidationException
     */
    private function validateRecipeData(array $data): array
    {
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            throw ValidationException::withMessages(['title' => 'Recipe title is required.']);
        }

        $ingredients = [];
        foreach (array_values((array) ($data['ingredients'] ?? [])) as $idx => $row) {
            $ingName = trim((string) ($row['name'] ?? ''));
            $ingQty = trim((string) ($row['quantity'] ?? ''));
            $ingUnit = trim((string) ($row['unit'] ?? ''));

            if ($ingName === '' && $ingQty === '' && $ingUnit === '') {
                continue;
            }
            if ($ingName === '') {
                throw ValidationException::withMessages(["ingredients.{$idx}.name" => 'Ingredient name is required.']);
            }
            $ingredients[] = [
                'name' => $ingName,
                'quantity' => $ingQty,
                'unit' => $ingUnit,
            ];
        }

        $steps = [];
        foreach (array_values((array) ($data['preparation_steps'] ?? [])) as $step) {
            $clean = trim((string) $step);
            if ($clean !== '') {
                $steps[] = $clean;
            }
        }

        $difficulty = trim((string) ($data['difficulty'] ?? '')) ?: null;
        if ($difficulty !== null && RecipeDifficulty::tryFrom($difficulty) === null) {
            throw ValidationException::withMessages(['difficulty' => 'Invalid recipe difficulty selected.']);
        }

        $tags = [];
        $rawTags = is_array($data['tags'] ?? null)
            ? $data['tags']
            : explode(',', (string) ($data['tags'] ?? ''));
        foreach ($rawTags as $tag) {
            $cleanTag = trim((string) $tag);
            if ($cleanTag !== '' && ! in_array($cleanTag, $tags, true)) {
                $tags[] = $cleanTag;
            }
        }

        $productIds = array_values(array_unique(array_filter(array_map('intval', (array) ($data['product_ids'] ?? [])))));
        if ($productIds !== []) {
            $existingCount = Product::query()->whereIn('id', $productIds)->count();
            if ($existingCount !== count($productIds)) {
                throw ValidationException::withMessages(['product_ids' => 'One or more selected products do not exist.']);
            }
        }

        return [
            'title' => $title,
            'short_description' => trim((string) ($data['short_description'] ?? '')) ?: null,
            'ingredients' => $ingredients,
            'preparation_steps' => $steps,
            'prep_time_minutes' => isset($data['prep_time_minutes']) && $data['prep_time_minutes'] !== '' ? max(0, (int) $data['prep_time_minutes']) : null,
            'cook_time_minutes' => isset($data['cook_time_minutes']) && $data['cook_time_minutes'] !== '' ? max(0, (int) $data['cook_time_minutes']) : null,
            'servings' => isset($data['servings']) && $data['servings'] !== '' ? max(1, (int) $data['servings']) : null,
            'difficulty' => $difficulty,
            'tags' => $tags,
            'product_ids' => $productIds,
        ];
    }

    /**
     * @param  list<int>  $productIds
     */
    private function syncProducts(Recipe $recipe, array $productIds): void
    {
        $syncPayload = [];
        foreach (array_values($productIds) as $index => $productId) {
            $syncPayload[$productId] = ['display_order' => $index + 1];
        }
        $recipe->products()->sync($syncPayload);
    }

    private function uniqueSlug(string $baseSlug): string
    {
        $slug = $baseSlug !== '' ? $baseSlug : 'recipe';
        $candidate = $slug;
        $counter = 2;

        while (Recipe::query()->where('slug', $candidate)->exists()) {
            $candidate = "{$slug}-{$counter}";
            $counter++;
        }

        return $candidate;
    }
}
