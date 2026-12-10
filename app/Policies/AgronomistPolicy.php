<?php

namespace App\Policies;

use App\Models\Agronomist;
use App\Models\User;

class AgronomistPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('agronomists.view');
    }

    public function view(User $user, Agronomist $agronomist): bool
    {
        return $user->can('agronomists.view');
    }

    public function create(User $user): bool
    {
        return $user->can('agronomists.create');
    }

    public function update(User $user, Agronomist $agronomist): bool
    {
        return $user->can('agronomists.update');
    }

    public function toggleStatus(User $user, Agronomist $agronomist): bool
    {
        return $user->can('agronomists.toggle-status');
    }

    public function manageAccount(User $user, Agronomist $agronomist): bool
    {
        return $user->can('agronomists.manage-account');
    }
}
