<?php

namespace App\Policies;

use App\Models\CustomerAddress;
use App\Models\User;

class CustomerAddressPolicy
{
    public function view(User $actor, CustomerAddress $address): bool
    {
        if ($address->customerProfile?->user_id === $actor->id) {
            return true;
        }

        return ! $actor->isCustomer() && ($actor->can('customers.view') || $actor->can('customers.manage-addresses'));
    }

    public function update(User $actor, CustomerAddress $address): bool
    {
        if ($address->customerProfile?->user_id === $actor->id) {
            return true;
        }

        return ! $actor->isCustomer() && $actor->can('customers.manage-addresses');
    }

    public function delete(User $actor, CustomerAddress $address): bool
    {
        return $this->update($actor, $address);
    }
}
