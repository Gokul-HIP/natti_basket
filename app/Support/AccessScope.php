<?php

namespace App\Support;

use App\Enums\AdminRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Data Access Scope Foundation for future multi-store, delivery-partner,
 * support, and customer isolation across Naatibasket modules.
 */
class AccessScope
{
    /**
     * Determine if a user bypasses row-level operational scoping.
     */
    public static function hasUnrestrictedOperationalScope(User $user): bool
    {
        return $user->hasAnyRole([
            AdminRole::SuperAdmin->value,
            AdminRole::Admin->value,
        ]);
    }

    /**
     * Resolve the authorized local store ID for a Local Store Manager.
     */
    public static function authorizedStoreId(User $user): ?int
    {
        return $user->staffProfile?->assigned_store_id;
    }

    /**
     * Apply store-level scoping to queries with a store_id column.
     */
    public static function scopeByAuthorizedStore(Builder $query, User $user, string $storeColumn = 'store_id'): Builder
    {
        if (self::hasUnrestrictedOperationalScope($user)) {
            return $query;
        }

        if ($user->hasRole(AdminRole::LocalStoreManager->value)) {
            $storeId = self::authorizedStoreId($user);

            return $storeId !== null
                ? $query->where($storeColumn, $storeId)
                : $query->whereRaw('1 = 0');
        }

        return $query;
    }

    /**
     * Apply delivery-partner scoping to queries with a delivery_partner_id column.
     */
    public static function scopeByDeliveryPartner(Builder $query, User $user, string $partnerColumn = 'delivery_partner_id'): Builder
    {
        if (self::hasUnrestrictedOperationalScope($user) || $user->hasRole(AdminRole::DeliveryManager->value)) {
            return $query;
        }

        if ($user->hasRole(AdminRole::DeliveryPartner->value)) {
            return $query->where($partnerColumn, $user->id);
        }

        return $query;
    }

    /**
     * Apply customer self-service isolation to queries with a user_id / customer_id column.
     */
    public static function scopeOwnedByUser(Builder $query, User $user, string $ownerColumn = 'user_id'): Builder
    {
        return $query->where($ownerColumn, $user->id);
    }
}
