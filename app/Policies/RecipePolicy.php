<?php

namespace App\Policies;

use App\Models\Recipe;
use App\Models\User;

class RecipePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('recipes.view');
    }

    public function view(User $user, Recipe $recipe): bool
    {
        return $user->can('recipes.view');
    }

    public function create(User $user): bool
    {
        return $user->can('recipes.create');
    }

    public function update(User $user, Recipe $recipe): bool
    {
        return $user->can('recipes.update');
    }

    public function publish(User $user, Recipe $recipe): bool
    {
        return $user->can('recipes.publish');
    }

    public function archive(User $user, Recipe $recipe): bool
    {
        return $user->can('recipes.archive');
    }
}
