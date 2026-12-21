<?php

namespace App\Livewire\Admin\Staff;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Models\StaffProfile;
use App\Models\User;
use App\Services\Auth\MobileNumberNormalizer;
use App\Services\StaffManagementService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Role;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $roleFilter = '';

    public string $statusFilter = '';

    public string $departmentFilter = '';

    public string $sortField = 'created_at';

    public string $sortDirection = 'desc';

    public ?int $pendingStatusUserId = null;

    public string $pendingStatusAction = '';

    public string $statusReason = '';

    public ?string $devSetupLink = null;

    public ?string $devSetupRecipient = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', User::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedRoleFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedDepartmentFilter(): void
    {
        $this->resetPage();
    }

    public function sortBy(string $field): void
    {
        $allowed = ['name', 'created_at', 'last_login_at'];

        if (! in_array($field, $allowed, true)) {
            return;
        }

        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'asc';
        }
    }

    public function prepareStatusChange(int $userId, string $statusValue): void
    {
        $target = User::findOrFail($userId);
        Gate::authorize('changeStatus', $target);

        $this->pendingStatusUserId = $userId;
        $this->pendingStatusAction = $statusValue;
        $this->statusReason = '';

        $this->dispatch('open-modal', 'confirm-staff-status');
    }

    public function confirmStatusChange(StaffManagementService $service): void
    {
        if (! $this->pendingStatusUserId || $this->pendingStatusAction === '') {
            return;
        }

        $target = User::findOrFail($this->pendingStatusUserId);
        $newStatus = AccountStatus::from($this->pendingStatusAction);

        $service->changeStatus(auth()->user(), $target, $newStatus, $this->statusReason ?: null);

        $this->pendingStatusUserId = null;
        $this->pendingStatusAction = '';
        $this->statusReason = '';

        $this->dispatch('close-modal', 'confirm-staff-status');
        $this->dispatch('naati-toast',
            type: 'success',
            title: 'Account Status Updated',
            message: "{$target->name} is now {$newStatus->label()}.",
        );
    }

    public function sendPasswordReset(int $userId, StaffManagementService $service): void
    {
        $target = User::findOrFail($userId);
        $setupUrl = $service->initiatePasswordReset(auth()->user(), $target);

        if (app()->environment('local') && config('mail.default') === 'log') {
            $this->devSetupLink = $setupUrl;
            $this->devSetupRecipient = $target->email;
        }

        $this->dispatch('naati-toast',
            type: 'success',
            title: 'Password Reset Link Issued',
            message: "A secure password reset notification has been dispatched for {$target->email}.",
        );
    }

    public function render(): View
    {
        $query = User::query()
            ->operationalStaff()
            ->with(['staffProfile', 'roles'])
            ->when($this->search !== '', function ($q): void {
                $term = '%'.trim($this->search).'%';
                $mobilePattern = app(MobileNumberNormalizer::class)->searchPattern($this->search);
                $q->where(function ($sub) use ($term, $mobilePattern): void {
                    $sub->where('name', 'like', $term)
                        ->orWhere('email', 'like', $term)
                        ->orWhere('mobile_number', 'like', $term)
                        ->when($mobilePattern !== null, fn ($mobile) => $mobile->orWhere('mobile_number', 'like', $mobilePattern))
                        ->orWhereHas('staffProfile', function ($profileQuery) use ($term): void {
                            $profileQuery->where('employee_code', 'like', $term)
                                ->orWhere('designation', 'like', $term)
                                ->orWhere('department', 'like', $term);
                        });
                });
            })
            ->when($this->roleFilter !== '', function ($q): void {
                $q->whereHas('roles', fn ($roleQuery) => $roleQuery->where('name', $this->roleFilter));
            })
            ->when($this->statusFilter !== '', function ($q): void {
                $q->where('account_status', $this->statusFilter);
            })
            ->when($this->departmentFilter !== '', function ($q): void {
                $q->whereHas('staffProfile', fn ($profileQuery) => $profileQuery->where('department', $this->departmentFilter));
            })
            ->orderBy($this->sortField, $this->sortDirection);

        $staffMembers = $query->paginate(12);

        $roleOptions = Role::query()->orderBy('name')->pluck('name', 'name')->all();
        $departments = StaffProfile::query()
            ->whereNotNull('department')
            ->distinct()
            ->orderBy('department')
            ->pluck('department', 'department')
            ->all();

        $totalStaff = User::operationalStaff()->count();
        $activeCount = User::operationalStaff()->where('account_status', AccountStatus::Active->value)->count();
        $pendingCount = User::operationalStaff()->where('account_status', AccountStatus::PendingActivation->value)->count();
        $restrictedCount = User::operationalStaff()->whereIn('account_status', [
            AccountStatus::Inactive->value,
            AccountStatus::Suspended->value,
        ])->count();

        return view('livewire.admin.staff.index', [
            'staffMembers' => $staffMembers,
            'roleOptions' => $roleOptions,
            'statusOptions' => AccountStatus::options(),
            'departmentOptions' => $departments,
            'stats' => [
                'total' => $totalStaff,
                'active' => $activeCount,
                'pending' => $pendingCount,
                'restricted' => $restrictedCount,
            ],
            'superAdminRoleName' => AdminRole::SuperAdmin->value,
        ])->layout('layouts.admin', [
            'title' => 'Staff Management',
            'breadcrumbs' => [
                ['label' => 'Administration'],
                ['label' => 'Staff Management'],
            ],
        ]);
    }
}
