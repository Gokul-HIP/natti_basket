<?php

namespace App\Policies;

use App\Models\ServiceArea;
use App\Models\User;

class ServiceAreaPolicy
{
    public function viewAny(User $actor): bool
    {
        return ! $actor->isCustomer() && $actor->can('service-areas.view');
    }

    public function view(User $actor, ServiceArea $serviceArea): bool
    {
        return $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return ! $actor->isCustomer() && $actor->can('service-areas.create');
    }

    public function update(User $actor, ServiceArea $serviceArea): bool
    {
        return ! $actor->isCustomer() && $actor->can('service-areas.update');
    }

    public function activate(User $actor, ServiceArea $serviceArea): bool
    {
        return ! $actor->isCustomer() && $actor->can('service-areas.activate');
    }

    public function deactivate(User $actor, ServiceArea $serviceArea): bool
    {
        return ! $actor->isCustomer() && $actor->can('service-areas.deactivate');
    }

    public function testPincode(User $actor): bool
    {
        return ! $actor->isCustomer() && $actor->can('service-areas.test-pincode');
    }
}
