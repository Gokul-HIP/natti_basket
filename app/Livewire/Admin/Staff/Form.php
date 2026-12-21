<?php

namespace App\Livewire\Admin\Staff;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Models\StaffProfile;
use App\Models\User;
use App\Services\Auth\UserMobileDirectory;
use App\Services\StaffManagementService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Spatie\Permission\Models\Role;

class Form extends Component
{
    public ?User $staffUser = null;

    public bool $isEditing = false;

    public string $name = '';

    public string $email = '';

    public string $mobile_number = '';

    public string $employee_code = '';

    public string $designation = '';

    public string $department = '';

    public string $joining_date = '';

    public string $contact_number = '';

    public string $alternate_contact_number = '';

    public string $address = '';

    public string $role = '';

    public string $account_status = '';

    public function mount(?User $user = null): void
    {
        if ($user && $user->exists) {
            Gate::authorize('update', $user);
            $this->staffUser = $user->loadMissing(['staffProfile', 'roles']);
            $this->isEditing = true;

            $profile = $this->staffUser->staffProfile;
            $this->name = $this->staffUser->name;
            $this->email = $this->staffUser->email;
            $this->mobile_number = (string) ($this->staffUser->mobile_number ?? '');
            $this->employee_code = (string) ($profile?->employee_code ?? '');
            $this->designation = (string) ($profile?->designation ?? '');
            $this->department = (string) ($profile?->department ?? '');
            $this->joining_date = $profile?->joining_date?->format('Y-m-d') ?? '';
            $this->contact_number = (string) ($profile?->contact_number ?? '');
            $this->alternate_contact_number = (string) ($profile?->alternate_contact_number ?? '');
            $this->address = (string) ($profile?->address ?? '');
            $this->role = (string) ($this->staffUser->getRoleNames()->first() ?? '');
            $this->account_status = $this->staffUser->resolvedStatus()->value;
        } else {
            Gate::authorize('create', User::class);
            $this->account_status = AccountStatus::PendingActivation->value;
            $this->joining_date = now()->format('Y-m-d');
        }
    }

    public function save(StaffManagementService $service): mixed
    {
        $userId = $this->staffUser?->id;
        $profileId = $this->staffUser?->staffProfile?->id;

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class, 'email')->ignore($userId),
            ],
            'mobile_number' => [
                'required',
                'string',
                'max:20',
                app(UserMobileDirectory::class)->rule($userId),
            ],
            'employee_code' => [
                'required',
                'string',
                'max:40',
                Rule::unique(StaffProfile::class, 'employee_code')->ignore($profileId),
            ],
            'designation' => ['required', 'string', 'max:100'],
            'department' => ['required', 'string', 'max:100'],
            'joining_date' => ['nullable', 'date'],
            'contact_number' => ['nullable', 'string', 'max:20'],
            'alternate_contact_number' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:1000'],
            'role' => ['required', 'string', 'exists:roles,name'],
            'account_status' => ['required', Rule::in(AccountStatus::values())],
        ];

        $validated = $this->validate($rules);

        if ($this->isEditing && $this->staffUser) {
            $updated = $service->updateStaff(auth()->user(), $this->staffUser, $validated);

            session()->flash('toast', [
                'type' => 'success',
                'title' => 'Staff Updated',
                'message' => "{$updated->name} has been updated.",
            ]);

            return $this->redirectRoute('admin.staff.show', $updated, navigate: true);
        }

        $result = $service->createStaff(auth()->user(), $validated);
        $created = $result['user'];

        if (app()->environment('local') && config('mail.default') === 'log') {
            session()->flash('staff_setup_url', $result['setup_url']);
            session()->flash('staff_setup_email', $created->email);
        }

        session()->flash('toast', [
            'type' => 'success',
            'title' => 'Staff Account Created',
            'message' => "Secure password setup link sent to {$created->email}.",
        ]);

        return $this->redirectRoute('admin.staff.index', navigate: true);
    }

    public function render(): View
    {
        $actor = auth()->user();

        $availableRoles = Role::query()
            ->where('name', '!=', CustomerRole::Customer->value)
            ->when(! $actor->isSuperAdmin(), fn ($q) => $q->where('name', '!=', AdminRole::SuperAdmin->value))
            ->orderBy('name')
            ->pluck('name', 'name')
            ->all();

        $canAssignRole = $actor->can('staff.assign-role');
        $canChangeStatus = $this->isEditing && $this->staffUser
            ? Gate::forUser($actor)->allows('changeStatus', $this->staffUser)
            : true;

        return view('livewire.admin.staff.form', [
            'roleOptions' => $availableRoles,
            'statusOptions' => AccountStatus::options(),
            'canAssignRole' => $canAssignRole,
            'canChangeStatus' => $canChangeStatus,
        ])->layout('layouts.admin', [
            'title' => $this->isEditing ? 'Edit Staff Member' : 'Add Staff Member',
            'breadcrumbs' => [
                ['label' => 'Administration'],
                ['label' => 'Staff Management', 'url' => route('admin.staff.index')],
                ['label' => $this->isEditing ? 'Edit Staff' : 'Add Staff'],
            ],
        ]);
    }
}
