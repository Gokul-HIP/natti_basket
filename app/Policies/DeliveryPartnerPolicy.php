<?php

namespace App\Policies;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Models\DeliveryPartner;
use App\Models\User;

class DeliveryPartnerPolicy
{
    public function viewAny(User $actor): bool
    {
        return ! $actor->isCustomer() && $actor->can('delivery-partners.view');
    }

    public function view(User $actor, DeliveryPartner $partner): bool
    {
        if ($actor->isCustomer()) {
            return false;
        }

        if ($actor->hasRole(AdminRole::LocalStoreManager->value) && ! $actor->hasAnyRole([AdminRole::Admin->value, AdminRole::DeliveryManager->value])) {
            $assignedStoreId = $actor->staffProfile?->assigned_store_id;

            return $assignedStoreId !== null
                && $actor->can('delivery-partners.view')
                && $partner->activeStoreLink()->where('local_store_id', $assignedStoreId)->exists();
        }

        if ($actor->can('delivery-partners.view')) {
            return true;
        }

        return $this->accessWorkspace($actor, $partner);
    }

    public function create(User $actor): bool
    {
        return ! $actor->isCustomer() && $actor->can('delivery-partners.create');
    }

    public function update(User $actor, DeliveryPartner $partner): bool
    {
        return ! $actor->isCustomer() && $actor->can('delivery-partners.update');
    }

    public function toggleStatus(User $actor, DeliveryPartner $partner): bool
    {
        return ! $actor->isCustomer() && $actor->can('delivery-partners.toggle-status');
    }

    public function manageAvailability(User $actor, DeliveryPartner $partner): bool
    {
        if ($actor->isCustomer() || ! $actor->can('delivery-partners.manage-availability')) {
            return false;
        }

        if ($actor->can('delivery-partners.update')) {
            return true;
        }

        return $partner->user_id === $actor->id;
    }

    public function manageCoverage(User $actor, DeliveryPartner $partner): bool
    {
        return ! $actor->isCustomer() && $actor->can('delivery-partners.manage-coverage');
    }

    public function manageAssignmentSettings(User $actor, DeliveryPartner $partner): bool
    {
        return ! $actor->isCustomer() && $actor->can('delivery-partners.manage-assignment-settings');
    }

    public function viewWorkspace(User $actor): bool
    {
        if ($actor->isCustomer() || $actor->account_status !== AccountStatus::Active) {
            return false;
        }

        $partner = $actor->deliveryPartnerProfile;

        return $partner !== null && $this->accessWorkspace($actor, $partner);
    }

    public function accessWorkspace(User $actor, DeliveryPartner $partner): bool
    {
        return ! $actor->isCustomer()
            && $actor->account_status === AccountStatus::Active
            && $partner->is_active
            && $actor->can('delivery-partners.workspace')
            && $partner->user_id === $actor->id;
    }
}
