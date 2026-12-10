<?php

namespace App\Livewire\Admin\Recipes;

use App\Enums\RecipeStatus;
use App\Models\Recipe;
use App\Services\RecipeService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class Show extends Component
{
    public Recipe $recipe;

    public function mount(Recipe $recipe): void
    {
        Gate::authorize('view', $recipe);
        $this->recipe = $recipe->load(['products', 'createdBy', 'updatedBy']);
    }

    public function publish(RecipeService $service): void
    {
        $this->recipe = $service->setStatus(auth()->user(), $this->recipe, RecipeStatus::Published)
            ->load(['products', 'createdBy', 'updatedBy']);
        $this->dispatch('naati-toast', type: 'success', title: 'Recipe Published', message: "{$this->recipe->title} is now Published.");
    }

    public function unpublish(RecipeService $service): void
    {
        $this->recipe = $service->setStatus(auth()->user(), $this->recipe, RecipeStatus::Draft)
            ->load(['products', 'createdBy', 'updatedBy']);
        $this->dispatch('naati-toast', type: 'info', title: 'Recipe Unpublished', message: "{$this->recipe->title} moved to Draft.");
    }

    public function archive(RecipeService $service): void
    {
        $this->recipe = $service->setStatus(auth()->user(), $this->recipe, RecipeStatus::Archived)
            ->load(['products', 'createdBy', 'updatedBy']);
        $this->dispatch('naati-toast', type: 'warning', title: 'Recipe Archived', message: "{$this->recipe->title} archived.");
    }

    public function render(): View
    {
        return view('livewire.admin.recipes.show')->layout('layouts.admin', [
            'title' => $this->recipe->title,
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => route('admin.dashboard')],
                ['label' => 'Catalogue'],
                ['label' => 'Recipes', 'url' => route('admin.recipes.index')],
                ['label' => $this->recipe->recipe_code],
            ],
        ]);
    }
}
