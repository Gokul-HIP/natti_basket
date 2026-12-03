<?php

namespace App\Policies;

use App\Enums\AdminRole;
use App\Models\LocalStore;
use App\Models\User;

class LocalStorePolicy
{
    public function viewAny(User $actor): bool
    {
        if ($actor->isCustomer()) {
            return false;
        }

        return $actor->can('local-stores.view')
            || ($actor->hasRole(AdminRole::LocalStoreManager->value) && $actor->can('local-stores.view-own'));
    }

    public function view(User $actor, LocalStore $store): bool
    {
        if ($actor->isCustomer()) {
            return false;
        }

        if ($actor->can('local-stores.view')) {
            return true;
        }

        return $this->isOwnAssignedStore($actor, $store) && $actor->can('local-stores.view-own');
    }

    public function create(User $actor): bool
    {
        return ! $actor->isCustomer() && $actor->can('local-stores.create');
    }

    public function update(User $actor, LocalStore $store): bool
    {
        return ! $actor->isCustomer() && $actor->can('local-stores.update');
    }

    public function toggleStatus(User $actor, LocalStore $store): bool
    {
        return ! $actor->isCustomer() && $actor->can('local-stores.toggle-status');
    }

    public function manageStaff(User $actor, LocalStore $store): bool
    {
        return ! $actor->isCustomer() && $actor->can('local-stores.manage-staff');
    }

    public function managePartners(User $actor, LocalStore $store): bool
    {
        if ($actor->isCustomer() || ! $actor->can('local-stores.manage-partners')) {
            return false;
        }

        if ($actor->can('local-stores.view')) {
            return true;
        }

        return $this->isOwnAssignedStore($actor, $store);
    }

    public function manageCoverage(User $actor, LocalStore $store): bool
    {
        return ! $actor->isCustomer() && $actor->can('local-stores.manage-coverage');
    }

    public function manageAssignmentSettings(User $actor, LocalStore $store): bool
    {
        return ! $actor->isCustomer() && $actor->can('local-stores.manage-assignment-settings');
    }

    public function viewOrdersWorkspace(User $actor, LocalStore $store): bool
    {
        return $this->view($actor, $store);
    }

    private function isOwnAssignedStore(User $actor, LocalStore $store): bool
    {
        return $actor->hasRole(AdminRole::LocalStoreManager->value)
            && $actor->staffProfile?->assigned_store_id === $store->id;
    }
}
