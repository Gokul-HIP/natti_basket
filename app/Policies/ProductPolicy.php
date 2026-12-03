<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function viewAny(User $actor): bool
    {
        return ! $actor->isCustomer() && $actor->can('products.view');
    }

    public function view(User $actor, Product $product): bool
    {
        return $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return ! $actor->isCustomer() && $actor->can('products.create');
    }

    public function update(User $actor, Product $product): bool
    {
        return ! $actor->isCustomer() && $actor->can('products.update');
    }

    public function toggleStatus(User $actor, Product $product): bool
    {
        return ! $actor->isCustomer() && $actor->can('products.toggle-status');
    }

    public function delete(User $actor, Product $product): bool
    {
        return ! $actor->isCustomer() && $actor->can('products.delete');
    }
}
