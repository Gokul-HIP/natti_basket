<?php

namespace App\Livewire\Admin\Recipes;

use App\Enums\RecipeStatus;
use App\Models\Recipe;
use App\Services\RecipeService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $status = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Recipe::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function publish(int $recipeId, RecipeService $service): void
    {
        $recipe = Recipe::query()->findOrFail($recipeId);
        $updated = $service->setStatus(auth()->user(), $recipe, RecipeStatus::Published);
        $this->dispatch('naati-toast', type: 'success', title: 'Recipe Published', message: "{$updated->title} is now Published.");
    }

    public function unpublish(int $recipeId, RecipeService $service): void
    {
        $recipe = Recipe::query()->findOrFail($recipeId);
        $updated = $service->setStatus(auth()->user(), $recipe, RecipeStatus::Draft);
        $this->dispatch('naati-toast', type: 'info', title: 'Recipe Unpublished', message: "{$updated->title} moved to Draft.");
    }

    public function archive(int $recipeId, RecipeService $service): void
    {
        $recipe = Recipe::query()->findOrFail($recipeId);
        $updated = $service->setStatus(auth()->user(), $recipe, RecipeStatus::Archived);
        $this->dispatch('naati-toast', type: 'warning', title: 'Recipe Archived', message: "{$updated->title} archived.");
    }

    public function render(): View
    {
        $query = Recipe::query()
            ->withCount('products')
            ->orderByDesc('id');

        if ($this->search !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(static function ($q) use ($term): void {
                $q->where('title', 'like', $term)
                    ->orWhere('recipe_code', 'like', $term)
                    ->orWhere('slug', 'like', $term);
            });
        }

        if ($this->status !== '') {
            $query->where('status', $this->status);
        }

        return view('livewire.admin.recipes.index', [
            'recipes' => $query->paginate(15),
            'statusOptions' => RecipeStatus::options(),
        ])->layout('layouts.admin', [
            'title' => 'Recipes',
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => route('admin.dashboard')],
                ['label' => 'Catalogue'],
                ['label' => 'Recipes'],
            ],
        ]);
    }
}
