<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;

class CategoryPolicy
{
    public function viewAny(User $actor): bool
    {
        return ! $actor->isCustomer() && $actor->can('categories.view');
    }

    public function view(User $actor, Category $category): bool
    {
        return $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return ! $actor->isCustomer() && $actor->can('categories.create');
    }

    public function update(User $actor, Category $category): bool
    {
        return ! $actor->isCustomer() && $actor->can('categories.update');
    }

    public function reorder(User $actor): bool
    {
        return ! $actor->isCustomer() && $actor->can('categories.reorder');
    }

    public function toggleStatus(User $actor, Category $category): bool
    {
        return ! $actor->isCustomer() && $actor->can('categories.toggle-status');
    }

    public function delete(User $actor, Category $category): bool
    {
        return ! $actor->isCustomer() && $actor->can('categories.delete');
    }
}
