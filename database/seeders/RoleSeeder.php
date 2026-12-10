<?php

namespace Database\Seeders;

use App\Enums\AdminRole;
use App\Enums\AgronomistRole;
use App\Enums\CustomerRole;
use App\Support\PermissionRegistry;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    /**
     * Seed the canonical staff roles, Customer role, permissions, and additive default grants idempotently.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (AdminRole::cases() as $role) {
            Role::findOrCreate($role->value, 'web');
        }

        // Dedicated Customer role with zero administrative permissions
        $customerRole = Role::findOrCreate(CustomerRole::Customer->value, 'web');
        if ($customerRole->permissions()->count() > 0) {
            $customerRole->syncPermissions([]);
        }

        $newlyCreatedPermissions = [];

        foreach (PermissionRegistry::allNames() as $permissionName) {
            $permission = Permission::findOrCreate($permissionName, 'web');

            if ($permission->wasRecentlyCreated) {
                $newlyCreatedPermissions[] = $permissionName;
            }
        }

        // Dedicated Agronomist role with isolated Agronomist Portal permissions only
        $agronomistRole = Role::findOrCreate(AgronomistRole::Agronomist->value, 'web');
        $agronomistRole->syncPermissions([
            'agronomist.portal',
            'agronomist.view-assigned',
            'agronomist.submit-review',
            'agronomist.view-history',
        ]);

        foreach (PermissionRegistry::defaultRolePermissions() as $roleName => $permissionNames) {
            $role = Role::findByName($roleName, 'web');

            if ($role->permissions()->count() === 0) {
                $role->syncPermissions($permissionNames);

                continue;
            }

            if ($newlyCreatedPermissions !== []) {
                $newDefaults = array_values(array_intersect($permissionNames, $newlyCreatedPermissions));
                if ($newDefaults !== []) {
                    $role->givePermissionTo($newDefaults);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
