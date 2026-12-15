<?php

namespace App\Policies;

use App\Enums\AdminRole;
use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('orders.view')
            || $user->can('deliveries.view')
            || $user->can('payments.view')
            || $user->can('refunds.view');
    }

    public function view(User $user, Order $order): bool
    {
        $profileId = $user->customerProfile?->id;
        if ($profileId !== null && (int) $order->customer_profile_id === (int) $profileId) {
            return true;
        }

        if (! $this->viewAny($user)) {
            return false;
        }

        if ($user->hasRole(AdminRole::DeliveryPartner->value)) {
            return $order->assignedDeliveryPartner?->user_id === $user->id;
        }

        if ($this->isStoreScopedRole($user)) {
            return $this->belongsToUsersStore($user, $order);
        }

        return true;
    }

    public function create(User $user): bool
    {
        return $user->can('orders.create');
    }

    public function update(User $user, Order $order): bool
    {
        if (! $user->can('orders.update')) {
            return false;
        }

        if ($this->isStoreScopedRole($user)) {
            return $this->belongsToUsersStore($user, $order);
        }

        return true;
    }

    public function cancel(User $user, Order $order): bool
    {
        if (! $user->can('orders.cancel')) {
            return false;
        }

        if ($this->isStoreScopedRole($user)) {
            return $this->belongsToUsersStore($user, $order);
        }

        return true;
    }

    public function assignDelivery(User $user, Order $order): bool
    {
        return $user->can('orders.assign-delivery') || $user->can('deliveries.assign');
    }

    public function reassignDelivery(User $user, Order $order): bool
    {
        return $user->can('deliveries.reassign') || $user->can('orders.assign-delivery');
    }

    public function manageReturns(User $user, Order $order): bool
    {
        if (! $user->can('orders.manage-returns')) {
            return false;
        }

        if ($this->isStoreScopedRole($user)) {
            return $this->belongsToUsersStore($user, $order);
        }

        return true;
    }

    public function manageRefundPolicy(User $user): bool
    {
        return $user->can('orders.manage-refund-policy');
    }

    public function createRefund(User $user, Order $order): bool
    {
        return $user->can('refunds.create');
    }

    public function approveRefund(User $user, Order $order): bool
    {
        return $user->can('refunds.approve');
    }

    public function reconcilePayment(User $user, Order $order): bool
    {
        return $user->can('payments.reconcile');
    }

    public function actAsAssignedPartner(User $user, Order $order): bool
    {
        if (! $user->hasRole(AdminRole::DeliveryPartner->value)) {
            return false;
        }

        return $order->assignedDeliveryPartner?->user_id === $user->id;
    }

    private function isStoreScopedRole(User $user): bool
    {
        return $user->hasAnyRole([
            AdminRole::LocalStoreManager->value,
            AdminRole::PackingStaff->value,
        ]) && ! $user->hasAnyRole([
            AdminRole::SuperAdmin->value,
            AdminRole::Admin->value,
            AdminRole::OrderManager->value,
            AdminRole::DeliveryManager->value,
            AdminRole::AccountsStaff->value,
        ]);
    }

    private function belongsToUsersStore(User $user, Order $order): bool
    {
        $assignedStoreId = $user->staffProfile?->assigned_store_id;

        return $assignedStoreId !== null && (int) $order->assigned_store_id === (int) $assignedStoreId;
    }
}
