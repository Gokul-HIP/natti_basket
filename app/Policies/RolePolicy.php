<?php

namespace App\Policies;

use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Models\User;
use Spatie\Permission\Models\Role;

class RolePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('roles.view');
    }

    public function view(User $actor, Role $role): bool
    {
        return $actor->can('roles.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('roles.create');
    }

    public function update(User $actor, Role $role): bool
    {
        if (! $actor->can('roles.update')) {
            return false;
        }

        return ! in_array($role->name, [AdminRole::SuperAdmin->value, CustomerRole::Customer->value], true);
    }

    public function delete(User $actor, Role $role): bool
    {
        if (! $actor->can('roles.delete')) {
            return false;
        }

        return ! in_array($role->name, [...AdminRole::values(), CustomerRole::Customer->value], true);
    }

    public function assignPermissions(User $actor, Role $role): bool
    {
        if (! $actor->can('roles.assign-permissions')) {
            return false;
        }

        return ! in_array($role->name, [AdminRole::SuperAdmin->value, CustomerRole::Customer->value], true);
    }
}
