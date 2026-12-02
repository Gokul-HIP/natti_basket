<?php

namespace App\Policies;

use App\Models\Area;
use App\Models\User;

class AreaPolicy
{
    public function viewAny(User $actor): bool
    {
        return ! $actor->isCustomer() && $actor->can('service-areas.view');
    }

    public function view(User $actor, Area $area): bool
    {
        return $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return ! $actor->isCustomer() && $actor->can('service-areas.create');
    }

    public function update(User $actor, Area $area): bool
    {
        return ! $actor->isCustomer() && $actor->can('service-areas.update');
    }

    public function activate(User $actor, Area $area): bool
    {
        return ! $actor->isCustomer() && $actor->can('service-areas.activate');
    }

    public function deactivate(User $actor, Area $area): bool
    {
        return ! $actor->isCustomer() && $actor->can('service-areas.deactivate');
    }
}
