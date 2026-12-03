<?php

namespace App\Services;

use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Models\User;
use App\Support\PermissionRegistry;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleManagementService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Create a new custom operational role.
     *
     * @throws AuthorizationException
     */
    public function createRole(User $actor, string $name): Role
    {
        Gate::forUser($actor)->authorize('create', Role::class);

        $role = Role::create([
            'name' => trim($name),
            'guard_name' => 'web',
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->auditLogger->log(
            action: 'role.created',
            subject: $role,
            targetLabel: $role->name,
            newState: ['name' => $role->name],
        );

        return $role;
    }

    /**
     * Rename an existing non-protected role.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function updateRole(User $actor, Role $role, string $name): Role
    {
        Gate::forUser($actor)->authorize('update', $role);

        if (in_array($role->name, [AdminRole::SuperAdmin->value, CustomerRole::Customer->value], true)) {
            throw new AuthorizationException('This system role cannot be modified.');
        }

        if (in_array($role->name, AdminRole::values(), true) && trim($name) !== $role->name) {
            throw ValidationException::withMessages([
                'name' => 'Canonical system role names cannot be renamed.',
            ]);
        }

        $previous = $role->name;
        $role->update(['name' => trim($name)]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->auditLogger->log(
            action: 'role.updated',
            subject: $role,
            targetLabel: $role->name,
            previousState: ['name' => $previous],
            newState: ['name' => $role->name],
        );

        return $role->fresh();
    }

    /**
     * Synchronize permissions on a role while preventing privilege escalation.
     *
     * @param  list<string>  $permissionNames
     *
     * @throws AuthorizationException
     */
    public function syncPermissions(User $actor, Role $role, array $permissionNames): Role
    {
        Gate::forUser($actor)->authorize('assignPermissions', $role);

        if ($role->name === AdminRole::SuperAdmin->value) {
            throw new AuthorizationException('Super Admin permissions cannot be modified.');
        }

        if ($role->name === CustomerRole::Customer->value) {
            throw new AuthorizationException('Customer role cannot receive administrative permissions.');
        }

        $registered = PermissionRegistry::allNames();
        $unknown = array_values(array_diff($permissionNames, $registered));
        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'permissions' => 'Unknown permission(s): '.implode(', ', $unknown),
            ]);
        }

        if (! $actor->isSuperAdmin()) {
            foreach ($permissionNames as $permissionName) {
                if (! $actor->can($permissionName)) {
                    throw new AuthorizationException("You cannot grant permission [{$permissionName}] outside your own authorization scope.");
                }
            }
        }

        $previousPermissions = $role->permissions()->pluck('name')->sort()->values()->all();

        DB::transaction(function () use ($role, $permissionNames): void {
            $role->syncPermissions($permissionNames);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $updatedPermissions = $role->permissions()->pluck('name')->sort()->values()->all();

        $this->auditLogger->log(
            action: 'role.permissions_synced',
            subject: $role,
            targetLabel: $role->name,
            previousState: ['permissions' => $previousPermissions],
            newState: ['permissions' => $updatedPermissions],
        );

        return $role->fresh('permissions');
    }

    /**
     * Delete an unused custom role.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function deleteRole(User $actor, Role $role): void
    {
        Gate::forUser($actor)->authorize('delete', $role);

        if (in_array($role->name, [...AdminRole::values(), CustomerRole::Customer->value], true)) {
            throw new AuthorizationException('Canonical system roles cannot be deleted.');
        }

        if ($role->users()->count() > 0) {
            throw ValidationException::withMessages([
                'role' => 'Cannot delete a role that still has assigned users. Reassign users first.',
            ]);
        }

        $name = $role->name;
        $role->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->auditLogger->log(
            action: 'role.deleted',
            targetLabel: $name,
            previousState: ['name' => $name],
        );
    }
}
