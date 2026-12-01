<?php

namespace App\Livewire\Admin\Staff;

use App\Enums\AccountStatus;
use App\Models\AdminAuditLog;
use App\Models\User;
use App\Services\StaffManagementService;
use App\Support\PermissionRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class Show extends Component
{
    public User $staffUser;

    public ?string $devSetupLink = null;

    public function mount(User $user): void
    {
        Gate::authorize('view', $user);
        $this->staffUser = $user->load(['staffProfile', 'roles.permissions', 'permissions']);
    }

    public function changeStatus(string $statusValue, StaffManagementService $service): void
    {
        $newStatus = AccountStatus::from($statusValue);
        $this->staffUser = $service->changeStatus(auth()->user(), $this->staffUser, $newStatus);
        $this->staffUser->load(['staffProfile', 'roles.permissions', 'permissions']);

        $this->dispatch('naati-toast',
            type: 'success',
            title: 'Status Updated',
            message: "{$this->staffUser->name} is now {$newStatus->label()}.",
        );
    }

    public function sendPasswordReset(StaffManagementService $service): void
    {
        $url = $service->initiatePasswordReset(auth()->user(), $this->staffUser);

        if (app()->environment('local') && config('mail.default') === 'log') {
            $this->devSetupLink = $url;
        }

        $this->dispatch('naati-toast',
            type: 'success',
            title: 'Password Reset Sent',
            message: "Password reset link issued for {$this->staffUser->email}.",
        );
    }

    public function render(): View
    {
        $effectivePermissions = $this->staffUser->isSuperAdmin()
            ? PermissionRegistry::allNames()
            : $this->staffUser->getAllPermissions()->pluck('name')->all();

        $auditLogs = AdminAuditLog::query()
            ->with('actor')
            ->where('subject_type', User::class)
            ->where('subject_id', $this->staffUser->id)
            ->latest('created_at')
            ->limit(15)
            ->get();

        return view('livewire.admin.staff.show', [
            'profile' => $this->staffUser->staffProfile,
            'status' => $this->staffUser->resolvedStatus(),
            'roleName' => $this->staffUser->getRoleNames()->first() ?? 'Unassigned',
            'effectivePermissions' => $effectivePermissions,
            'modules' => PermissionRegistry::modules(),
            'auditLogs' => $auditLogs,
        ])->layout('layouts.admin', [
            'title' => $this->staffUser->name,
            'breadcrumbs' => [
                ['label' => 'Administration'],
                ['label' => 'Staff Management', 'url' => route('admin.staff.index')],
                ['label' => $this->staffUser->name],
            ],
        ]);
    }
}
