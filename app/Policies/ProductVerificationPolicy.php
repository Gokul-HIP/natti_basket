<?php

namespace App\Policies;

use App\Models\ProductVerification;
use App\Models\User;

class ProductVerificationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('product-verifications.view');
    }

    public function view(User $user, ProductVerification $verification): bool
    {
        return $user->can('product-verifications.view');
    }

    public function create(User $user): bool
    {
        return $user->can('product-verifications.create');
    }

    public function update(User $user, ProductVerification $verification): bool
    {
        return $user->can('product-verifications.update');
    }
}
