<?php

namespace App\Policies;

use App\Enums\AdminRole;
use App\Models\LocalStore;
use App\Models\StoreInventory;
use App\Models\User;

class StoreInventoryPolicy
{
    public function viewAny(User $actor): bool
    {
        if ($actor->isCustomer() || ! $actor->can('inventory.view')) {
            return false;
        }

        if ($actor->hasAnyRole([AdminRole::Admin->value, AdminRole::OrderManager->value])) {
            return true;
        }

        if ($actor->hasAnyRole([AdminRole::LocalStoreManager->value, AdminRole::PackingStaff->value])) {
            return $actor->staffProfile?->assigned_store_id !== null;
        }

        return false;
    }

    public function view(User $actor, StoreInventory $inventory): bool
    {
        return $this->viewStore($actor, $inventory->localStore);
    }

    public function viewStore(User $actor, LocalStore $store): bool
    {
        if ($actor->isCustomer() || ! $actor->can('inventory.view')) {
            return false;
        }

        if ($actor->hasAnyRole([AdminRole::Admin->value, AdminRole::OrderManager->value])) {
            return true;
        }

        if ($actor->hasAnyRole([AdminRole::LocalStoreManager->value, AdminRole::PackingStaff->value])) {
            $assignedStoreId = $actor->staffProfile?->assigned_store_id;

            return $assignedStoreId !== null && $assignedStoreId === $store->id;
        }

        return false;
    }

    public function adjustStore(User $actor, LocalStore $store): bool
    {
        if ($actor->isCustomer() || ! $actor->can('inventory.adjust')) {
            return false;
        }

        if ($actor->hasRole(AdminRole::Admin->value)) {
            return true;
        }

        if ($actor->hasRole(AdminRole::LocalStoreManager->value)) {
            $assignedStoreId = $actor->staffProfile?->assigned_store_id;

            return $assignedStoreId !== null && $assignedStoreId === $store->id;
        }

        return false;
    }
}
