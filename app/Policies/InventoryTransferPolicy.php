<?php

namespace App\Policies;

use App\Enums\AdminRole;
use App\Models\InventoryTransfer;
use App\Models\LocalStore;
use App\Models\User;

class InventoryTransferPolicy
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

    public function view(User $actor, InventoryTransfer $transfer): bool
    {
        if ($actor->isCustomer() || ! $actor->can('inventory.view')) {
            return false;
        }

        if ($actor->hasAnyRole([AdminRole::Admin->value, AdminRole::OrderManager->value])) {
            return true;
        }

        if ($actor->hasAnyRole([AdminRole::LocalStoreManager->value, AdminRole::PackingStaff->value])) {
            $assignedStoreId = $actor->staffProfile?->assigned_store_id;

            return $assignedStoreId !== null
                && ($transfer->from_store_id === $assignedStoreId || $transfer->to_store_id === $assignedStoreId);
        }

        return false;
    }

    public function create(User $actor, ?LocalStore $fromStore = null): bool
    {
        if ($actor->isCustomer() || ! $actor->can('inventory.transfer')) {
            return false;
        }

        if ($actor->hasRole(AdminRole::Admin->value)) {
            return true;
        }

        if ($actor->hasRole(AdminRole::LocalStoreManager->value)) {
            $assignedStoreId = $actor->staffProfile?->assigned_store_id;

            if ($assignedStoreId === null) {
                return false;
            }

            return $fromStore === null || $fromStore->id === $assignedStoreId;
        }

        return false;
    }

    public function approve(User $actor, InventoryTransfer $transfer): bool
    {
        return ! $actor->isCustomer() && $actor->can('inventory.approve-transfer');
    }

    public function reject(User $actor, InventoryTransfer $transfer): bool
    {
        return ! $actor->isCustomer() && $actor->can('inventory.approve-transfer');
    }

    public function dispatch(User $actor, InventoryTransfer $transfer): bool
    {
        if ($actor->isCustomer() || ! $actor->can('inventory.transfer')) {
            return false;
        }

        if ($actor->hasRole(AdminRole::Admin->value)) {
            return true;
        }

        if ($actor->hasRole(AdminRole::LocalStoreManager->value)) {
            return $actor->staffProfile?->assigned_store_id === $transfer->from_store_id;
        }

        return false;
    }

    public function receive(User $actor, InventoryTransfer $transfer): bool
    {
        if ($actor->isCustomer() || ! $actor->can('inventory.transfer')) {
            return false;
        }

        if ($actor->hasRole(AdminRole::Admin->value)) {
            return true;
        }

        if ($actor->hasRole(AdminRole::LocalStoreManager->value)) {
            return $actor->staffProfile?->assigned_store_id === $transfer->to_store_id;
        }

        return false;
    }

    public function reconcile(User $actor, InventoryTransfer $transfer): bool
    {
        return ! $actor->isCustomer() && $actor->can('inventory.approve-transfer');
    }

    public function cancel(User $actor, InventoryTransfer $transfer): bool
    {
        if ($actor->isCustomer()) {
            return false;
        }

        if ($actor->hasRole(AdminRole::Admin->value) && ($actor->can('inventory.approve-transfer') || $actor->can('inventory.transfer'))) {
            return true;
        }

        if ($actor->hasRole(AdminRole::LocalStoreManager->value) && $actor->can('inventory.transfer')) {
            return $actor->staffProfile?->assigned_store_id === $transfer->from_store_id;
        }

        return false;
    }
}
