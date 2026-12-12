<?php

namespace App\Services\Auth;

use App\Enums\AdminRole;
use App\Enums\AgronomistRole;
use App\Enums\CustomerRole;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

/**
 * Deterministic post-login destination resolver.
 * Priority: Super Admin → Delivery Partner workspace → Agronomist → other staff → Customer → home.
 */
class PostAuthenticationRedirector
{
    public function url(?User $user): string
    {
        if ($user === null) {
            return route('storefront.home');
        }

        if ($user->hasRole(AdminRole::SuperAdmin->value)) {
            return route('admin.dashboard');
        }

        // Delivery Partner workspace when that is the only admin role on the account.
        if ($user->hasRole(AdminRole::DeliveryPartner->value)) {
            $otherAdminRoles = array_values(array_filter(
                AdminRole::values(),
                static fn (string $role): bool => $role !== AdminRole::DeliveryPartner->value
            ));

            if (! $user->hasAnyRole($otherAdminRoles)) {
                return route('admin.partner.dashboard');
            }
        }

        if ($user->hasRole(AgronomistRole::Agronomist->value)) {
            return route('agronomist.dashboard');
        }

        if ($user->hasAnyRole(AdminRole::values()) || $user->can('dashboard.view')) {
            return route('admin.dashboard');
        }

        if ($user->hasRole(CustomerRole::Customer->value)) {
            return route('storefront.home');
        }

        return route('storefront.home');
    }

    public function redirect(?User $user): RedirectResponse
    {
        return redirect()->intended($this->url($user));
    }
}
