<?php

namespace App\Livewire\Admin\Roles;

use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Services\RoleManagementService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Spatie\Permission\Models\Role;

class Index extends Component
{
    public string $search = '';

    public string $typeFilter = '';

    public string $newRoleName = '';

    public ?int $editingRoleId = null;

    public string $editingRoleName = '';

    public ?int $deletingRoleId = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', Role::class);
    }

    public function createRole(RoleManagementService $service): void
    {
        Gate::authorize('create', Role::class);

        $validated = $this->validate([
            'newRoleName' => ['required', 'string', 'min:2', 'max:60', 'unique:roles,name'],
        ]);

        $role = $service->createRole(auth()->user(), $validated['newRoleName']);

        $this->newRoleName = '';
        $this->dispatch('close-modal', 'create-role-modal');
        $this->dispatch('naati-toast',
            type: 'success',
            title: 'Role Created',
            message: "Custom role [{$role->name}] has been created.",
        );
    }

    public function startEdit(int $roleId): void
    {
        $role = Role::findOrFail($roleId);
        Gate::authorize('update', $role);

        $this->editingRoleId = $role->id;
        $this->editingRoleName = $role->name;
        $this->dispatch('open-modal', 'edit-role-modal');
    }

    public function updateRole(RoleManagementService $service): void
    {
        if (! $this->editingRoleId) {
            return;
        }

        $role = Role::findOrFail($this->editingRoleId);
        Gate::authorize('update', $role);

        $validated = $this->validate([
            'editingRoleName' => [
                'required',
                'string',
                'min:2',
                'max:60',
                Rule::unique('roles', 'name')->ignore($role->id),
            ],
        ]);

        $service->updateRole(auth()->user(), $role, $validated['editingRoleName']);

        $this->editingRoleId = null;
        $this->editingRoleName = '';
        $this->dispatch('close-modal', 'edit-role-modal');
        $this->dispatch('naati-toast',
            type: 'success',
            title: 'Role Updated',
            message: 'Role details updated successfully.',
        );
    }

    public function prepareDelete(int $roleId): void
    {
        $role = Role::findOrFail($roleId);
        Gate::authorize('delete', $role);

        $this->deletingRoleId = $role->id;
        $this->dispatch('open-modal', 'delete-role-modal');
    }

    public function deleteRole(RoleManagementService $service): void
    {
        if (! $this->deletingRoleId) {
            return;
        }

        $role = Role::findOrFail($this->deletingRoleId);
        $service->deleteRole(auth()->user(), $role);

        $this->deletingRoleId = null;
        $this->dispatch('close-modal', 'delete-role-modal');
        $this->dispatch('naati-toast',
            type: 'success',
            title: 'Role Deleted',
            message: 'Custom role deleted successfully.',
        );
    }

    public function render(): View
    {
        $canonicalNames = [...AdminRole::values(), CustomerRole::Customer->value];

        $roles = Role::query()
            ->withCount(['users', 'permissions'])
            ->when($this->search !== '', fn ($q) => $q->where('name', 'like', '%'.trim($this->search).'%'))
            ->when($this->typeFilter === 'canonical', fn ($q) => $q->whereIn('name', $canonicalNames))
            ->when($this->typeFilter === 'custom', fn ($q) => $q->whereNotIn('name', $canonicalNames))
            ->orderBy('id')
            ->get();

        $descriptions = [];
        foreach (AdminRole::cases() as $enumRole) {
            $descriptions[$enumRole->value] = $enumRole->description();
        }

        return view('livewire.admin.roles.index', [
            'roles' => $roles,
            'canonicalNames' => $canonicalNames,
            'descriptions' => $descriptions,
            'superAdminName' => AdminRole::SuperAdmin->value,
        ])->layout('layouts.admin', [
            'title' => 'Roles & Permissions',
            'breadcrumbs' => [
                ['label' => 'Administration'],
                ['label' => 'Roles & Permissions'],
            ],
        ]);
    }
}
