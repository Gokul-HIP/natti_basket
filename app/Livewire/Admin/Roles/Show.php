<?php

namespace App\Livewire\Admin\Roles;

use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Services\RoleManagementService;
use App\Support\PermissionRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Spatie\Permission\Models\Role;

class Show extends Component
{
    public Role $role;

    /** @var list<string> */
    public array $selectedPermissions = [];

    public function mount(Role $role): void
    {
        Gate::authorize('view', $role);
        $this->role = $role->load(['permissions', 'users.staffProfile']);
        $this->selectedPermissions = $this->role->permissions->pluck('name')->values()->all();
    }

    public function savePermissions(RoleManagementService $service): void
    {
        $this->role = $service->syncPermissions(auth()->user(), $this->role, $this->selectedPermissions);
        $this->role->load(['permissions', 'users.staffProfile']);
        $this->selectedPermissions = $this->role->permissions->pluck('name')->values()->all();

        $this->dispatch('naati-toast',
            type: 'success',
            title: 'Permissions Updated',
            message: "Permissions synced for [{$this->role->name}].",
        );
    }

    public function render(): View
    {
        $actor = auth()->user();
        $isSuperAdminRole = $this->role->name === AdminRole::SuperAdmin->value;
        $isCustomerRole = $this->role->name === CustomerRole::Customer->value;
        $canAssignPermissions = Gate::forUser($actor)->allows('assignPermissions', $this->role);

        return view('livewire.admin.roles.show', [
            'isSuperAdminRole' => $isSuperAdminRole,
            'isCustomerRole' => $isCustomerRole,
            'canAssignPermissions' => $canAssignPermissions,
            'modules' => PermissionRegistry::modules(),
            'assignedUsers' => $this->role->users,
        ])->layout('layouts.admin', [
            'title' => "Role: {$this->role->name}",
            'breadcrumbs' => [
                ['label' => 'Administration'],
                ['label' => 'Roles & Permissions', 'url' => route('admin.roles.index')],
                ['label' => $this->role->name],
            ],
        ]);
    }
}
