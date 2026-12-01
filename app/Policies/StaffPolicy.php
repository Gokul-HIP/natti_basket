<?php

namespace App\Policies;

use App\Enums\AdminRole;
use App\Models\User;

class StaffPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('staff.view');
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->id === $target->id || $actor->can('staff.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('staff.create');
    }

    public function update(User $actor, User $target): bool
    {
        if (! $actor->can('staff.update')) {
            return false;
        }

        if ($target->isSuperAdmin() && ! $actor->isSuperAdmin()) {
            return false;
        }

        return true;
    }

    public function changeStatus(User $actor, User $target): bool
    {
        if (! $actor->can('staff.deactivate')) {
            return false;
        }

        if ($actor->id === $target->id) {
            return false;
        }

        if ($target->isSuperAdmin() && ! $actor->isSuperAdmin()) {
            return false;
        }

        return true;
    }

    public function assignRole(User $actor, User $target, string $newRoleName): bool
    {
        if (! $actor->can('staff.assign-role')) {
            return false;
        }

        if ($newRoleName === AdminRole::SuperAdmin->value && ! $actor->isSuperAdmin()) {
            return false;
        }

        if ($target->isSuperAdmin() && ! $actor->isSuperAdmin()) {
            return false;
        }

        return true;
    }

    public function resetPassword(User $actor, User $target): bool
    {
        if (! $actor->can('staff.reset-password')) {
            return false;
        }

        if ($target->isSuperAdmin() && ! $actor->isSuperAdmin()) {
            return false;
        }

        return true;
    }
}
