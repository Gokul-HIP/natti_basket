<?php

namespace App\Policies;

use App\Enums\AccountStatus;
use App\Models\CustomerProfile;
use App\Models\User;

class CustomerPolicy
{
    public function viewAny(User $actor): bool
    {
        return ! $actor->isCustomer() && $actor->can('customers.view');
    }

    public function view(User $actor, CustomerProfile $profile): bool
    {
        if ($actor->id === $profile->user_id) {
            return true;
        }

        return ! $actor->isCustomer() && $actor->can('customers.view');
    }

    public function create(User $actor): bool
    {
        return ! $actor->isCustomer() && $actor->can('customers.create');
    }

    public function update(User $actor, CustomerProfile $profile): bool
    {
        if ($actor->id === $profile->user_id) {
            return true;
        }

        return ! $actor->isCustomer() && $actor->can('customers.update');
    }

    public function changeStatus(User $actor, CustomerProfile $profile, AccountStatus $status): bool
    {
        if ($actor->isCustomer()) {
            return false;
        }

        return match ($status) {
            AccountStatus::Active => $actor->can('customers.activate'),
            AccountStatus::Inactive => $actor->can('customers.deactivate'),
            AccountStatus::Suspended => $actor->can('customers.suspend'),
            AccountStatus::PendingActivation => $actor->can('customers.update'),
        };
    }

    public function manageAddresses(User $actor, CustomerProfile $profile): bool
    {
        if ($actor->id === $profile->user_id) {
            return true;
        }

        return ! $actor->isCustomer() && $actor->can('customers.manage-addresses');
    }

    public function viewNotes(User $actor, CustomerProfile $profile): bool
    {
        if ($actor->isCustomer()) {
            return false;
        }

        return $actor->can('customers.view-notes');
    }

    public function createNotes(User $actor, CustomerProfile $profile): bool
    {
        if ($actor->isCustomer()) {
            return false;
        }

        return $actor->can('customers.create-notes');
    }

    public function managePreferences(User $actor, CustomerProfile $profile): bool
    {
        if ($actor->id === $profile->user_id) {
            return true;
        }

        return ! $actor->isCustomer() && $actor->can('customers.manage-preferences');
    }
}
