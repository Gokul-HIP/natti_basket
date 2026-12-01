<?php

namespace Database\Seeders;

use App\Enums\AdminRole;
use App\Support\PermissionRegistry;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    /**
     * Seed the canonical Naatibasket operational roles, permissions, and baseline mappings idempotently.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (AdminRole::cases() as $role) {
            Role::findOrCreate($role->value, 'web');
        }

        foreach (PermissionRegistry::allNames() as $permissionName) {
            Permission::findOrCreate($permissionName, 'web');
        }

        foreach (PermissionRegistry::defaultRolePermissions() as $roleName => $permissionNames) {
            $role = Role::findByName($roleName, 'web');

            if ($role->permissions()->count() === 0) {
                $role->syncPermissions($permissionNames);
            }
        }
    }
}
