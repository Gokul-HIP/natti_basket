<?php

namespace App\Policies;

use App\Models\City;
use App\Models\User;

class CityPolicy
{
    public function viewAny(User $actor): bool
    {
        return ! $actor->isCustomer() && $actor->can('service-areas.view');
    }

    public function view(User $actor, City $city): bool
    {
        return $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return ! $actor->isCustomer() && $actor->can('service-areas.create');
    }

    public function update(User $actor, City $city): bool
    {
        return ! $actor->isCustomer() && $actor->can('service-areas.update');
    }

    public function activate(User $actor, City $city): bool
    {
        return ! $actor->isCustomer() && $actor->can('service-areas.activate');
    }

    public function deactivate(User $actor, City $city): bool
    {
        return ! $actor->isCustomer() && $actor->can('service-areas.deactivate');
    }
}
