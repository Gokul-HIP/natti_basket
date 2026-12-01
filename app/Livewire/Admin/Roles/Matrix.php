<?php

namespace App\Livewire\Admin\Roles;

use App\Enums\AdminRole;
use App\Services\RoleManagementService;
use App\Support\PermissionRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Spatie\Permission\Models\Role;

class Matrix extends Component
{
    public string $moduleFilter = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Role::class);
    }

    public function togglePermission(int $roleId, string $permissionName, RoleManagementService $service): void
    {
        $role = Role::with('permissions')->findOrFail($roleId);
        Gate::authorize('assignPermissions', $role);

        $current = $role->permissions->pluck('name')->values()->all();

        if (in_array($permissionName, $current, true)) {
            $next = array_values(array_diff($current, [$permissionName]));
        } else {
            $next = array_values(array_unique([...$current, $permissionName]));
        }

        $service->syncPermissions(auth()->user(), $role, $next);

        $this->dispatch('naati-toast',
            type: 'success',
            title: 'Matrix Updated',
            message: "Updated [{$permissionName}] for {$role->name}.",
        );
    }

    public function render(): View
    {
        $roles = Role::query()->with('permissions')->orderBy('id')->get();
        $modules = PermissionRegistry::modules();

        $moduleOptions = [];
        foreach ($modules as $module) {
            $moduleOptions[$module['key']] = $module['module'];
        }

        $filteredModules = $this->moduleFilter !== ''
            ? array_values(array_filter($modules, fn (array $m): bool => $m['key'] === $this->moduleFilter))
            : $modules;

        return view('livewire.admin.roles.matrix', [
            'roles' => $roles,
            'modules' => $filteredModules,
            'moduleOptions' => $moduleOptions,
            'superAdminName' => AdminRole::SuperAdmin->value,
        ])->layout('layouts.admin', [
            'title' => 'Permission Matrix',
            'breadcrumbs' => [
                ['label' => 'Administration'],
                ['label' => 'Roles & Permissions', 'url' => route('admin.roles.index')],
                ['label' => 'Permission Matrix'],
            ],
        ]);
    }
}
