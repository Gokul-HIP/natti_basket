<?php

namespace App\Livewire\Admin\Recipes;

use App\Enums\RecipeDifficulty;
use App\Enums\RecipeStatus;
use App\Models\Product;
use App\Models\Recipe;
use App\Services\CatalogueMediaService;
use App\Services\RecipeService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class Form extends Component
{
    use WithFileUploads;

    public ?int $recipeId = null;

    public string $title = '';

    public string $short_description = '';

    public string $prep_time_minutes = '';

    public string $cook_time_minutes = '';

    public string $servings = '';

    public string $difficulty = '';

    public string $tagsInput = '';

    public string $status = 'draft';

    /** @var list<array{name: string, quantity: string, unit: string}> */
    public array $ingredients = [
        ['name' => '', 'quantity' => '', 'unit' => ''],
    ];

    /** @var list<string> */
    public array $preparationSteps = [''];

    /** @var list<int|string> */
    public array $selectedProductIds = [];

    public ?string $existingThumbnailPath = null;

    public bool $removeExistingThumbnail = false;

    public ?TemporaryUploadedFile $thumbnailUpload = null;

    public function mount(?Recipe $recipe = null): void
    {
        if ($recipe !== null && $recipe->exists) {
            Gate::authorize('update', $recipe);
            $recipe->load('products');

            $this->recipeId = $recipe->id;
            $this->title = $recipe->title;
            $this->short_description = (string) ($recipe->short_description ?? '');
            $this->prep_time_minutes = $recipe->prep_time_minutes !== null ? (string) $recipe->prep_time_minutes : '';
            $this->cook_time_minutes = $recipe->cook_time_minutes !== null ? (string) $recipe->cook_time_minutes : '';
            $this->servings = $recipe->servings !== null ? (string) $recipe->servings : '';
            $this->difficulty = (string) ($recipe->difficulty?->value ?? '');
            $this->tagsInput = implode(', ', is_array($recipe->tags) ? $recipe->tags : []);
            $this->status = $recipe->status->value;
            $this->ingredients = $this->normalizeIngredients($recipe->ingredients);
            $this->preparationSteps = $this->normalizeSteps($recipe->preparation_steps);
            $this->selectedProductIds = $recipe->products->pluck('id')->map(static fn ($id): int => (int) $id)->all();
            $this->existingThumbnailPath = $recipe->thumbnail_path;
        } else {
            Gate::authorize('create', Recipe::class);
        }
    }

    /**
     * @return list<array{name: string, quantity: string, unit: string}>
     */
    private function normalizeIngredients(mixed $raw): array
    {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : preg_split('/\r\n|\r|\n/', $raw);
        }

        if (! is_array($raw) || $raw === []) {
            return [['name' => '', 'quantity' => '', 'unit' => '']];
        }

        $rows = [];
        foreach ($raw as $entry) {
            if (is_array($entry)) {
                $rows[] = [
                    'name' => trim((string) ($entry['name'] ?? $entry['item'] ?? '')),
                    'quantity' => trim((string) ($entry['quantity'] ?? '')),
                    'unit' => trim((string) ($entry['unit'] ?? '')),
                ];
            } else {
                $line = trim((string) $entry);
                if ($line !== '') {
                    $rows[] = ['name' => $line, 'quantity' => '', 'unit' => ''];
                }
            }
        }

        return $rows !== [] ? $rows : [['name' => '', 'quantity' => '', 'unit' => '']];
    }

    /**
     * @return list<string>
     */
    private function normalizeSteps(mixed $raw): array
    {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : preg_split('/\r\n|\r|\n/', $raw);
        }

        if (! is_array($raw) || $raw === []) {
            return [''];
        }

        $steps = [];
        foreach ($raw as $entry) {
            $text = is_array($entry)
                ? trim((string) ($entry['step'] ?? $entry['text'] ?? $entry['instruction'] ?? ''))
                : trim((string) $entry);
            if ($text !== '') {
                $steps[] = $text;
            }
        }

        return $steps !== [] ? $steps : [''];
    }

    public function addIngredient(): void
    {
        $this->ingredients[] = ['name' => '', 'quantity' => '', 'unit' => ''];
    }

    public function removeIngredient(int $index): void
    {
        if (count($this->ingredients) <= 1) {
            $this->ingredients = [['name' => '', 'quantity' => '', 'unit' => '']];

            return;
        }
        unset($this->ingredients[$index]);
        $this->ingredients = array_values($this->ingredients);
    }

    public function addStep(): void
    {
        $this->preparationSteps[] = '';
    }

    public function removeStep(int $index): void
    {
        if (count($this->preparationSteps) <= 1) {
            $this->preparationSteps = [''];

            return;
        }
        unset($this->preparationSteps[$index]);
        $this->preparationSteps = array_values($this->preparationSteps);
    }

    public function removeThumbnail(): void
    {
        $this->thumbnailUpload = null;
        $this->removeExistingThumbnail = true;
    }

    public function save(RecipeService $service, CatalogueMediaService $media): void
    {
        $this->validate([
            'title' => ['required', 'string', 'max:180'],
            'short_description' => ['nullable', 'string', 'max:400'],
            'prep_time_minutes' => ['nullable', 'integer', 'min:0'],
            'cook_time_minutes' => ['nullable', 'integer', 'min:0'],
            'servings' => ['nullable', 'integer', 'min:1'],
            'difficulty' => ['nullable', 'in:,easy,medium,hard'],
            'status' => ['required', 'in:draft,published,archived'],
            'thumbnailUpload' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:2048'],
        ]);

        $newThumbPath = null;
        $thumbSpec = null;

        try {
            if ($this->thumbnailUpload instanceof UploadedFile) {
                $stored = $media->storeImage($this->thumbnailUpload, CatalogueMediaService::DIRECTORY_RECIPES, 'thumbnailUpload');
                $newThumbPath = $stored['path'];
                $thumbSpec = ['path' => $stored['path'], 'original_name' => $stored['original_name']];
            }

            $payload = [
                'title' => $this->title,
                'short_description' => $this->short_description,
                'ingredients' => $this->ingredients,
                'preparation_steps' => $this->preparationSteps,
                'prep_time_minutes' => $this->prep_time_minutes,
                'cook_time_minutes' => $this->cook_time_minutes,
                'servings' => $this->servings,
                'difficulty' => $this->difficulty,
                'tags' => $this->tagsInput,
                'status' => $this->status,
                'product_ids' => $this->selectedProductIds,
            ];

            $oldPath = $this->existingThumbnailPath;

            if ($this->recipeId !== null) {
                $recipe = Recipe::query()->findOrFail($this->recipeId);
                $saved = $service->update(auth()->user(), $recipe, $payload, $thumbSpec, $this->removeExistingThumbnail);
            } else {
                $saved = $service->create(auth()->user(), $payload, $thumbSpec);
            }

            if ($oldPath !== null && ($thumbSpec !== null || $this->removeExistingThumbnail)) {
                $media->deleteIfUnreferenced($oldPath, $service->allReferencedThumbnailPaths());
            }
        } catch (ValidationException $e) {
            if ($newThumbPath !== null) {
                $media->deleteIfUnreferenced($newThumbPath, $service->allReferencedThumbnailPaths());
            }
            $this->dispatch('naati-toast', type: 'error', title: 'Save Failed', message: collect($e->errors())->flatten()->first() ?? 'Please fix validation errors.');

            throw $e;
        }

        session()->flash('naati_toast', [
            'type' => 'success',
            'title' => $this->recipeId ? 'Recipe Updated' : 'Recipe Created',
            'message' => "{$saved->title} ({$saved->recipe_code}) saved.",
        ]);

        $this->redirectRoute('admin.recipes.show', ['recipe' => $saved->id], navigate: true);
    }

    public function render(): View
    {
        return view('livewire.admin.recipes.form', [
            'products' => Product::query()->orderBy('name')->get(['id', 'name', 'sku']),
            'difficultyOptions' => RecipeDifficulty::options(),
            'statusOptions' => RecipeStatus::options(),
        ])->layout('layouts.admin', [
            'title' => $this->recipeId ? 'Edit Recipe' : 'Add Recipe',
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => route('admin.dashboard')],
                ['label' => 'Catalogue'],
                ['label' => 'Recipes', 'url' => route('admin.recipes.index')],
                ['label' => $this->recipeId ? 'Edit' : 'Add Recipe'],
            ],
        ]);
    }
}
