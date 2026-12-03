<?php

namespace App\Livewire\Admin\LocalStores;

use App\Models\LocalStore;
use App\Models\User;
use App\Services\StoreStaffService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Staff extends Component
{
    public LocalStore $store;

    public ?int $editingUserId = null;

    public string $name = '';

    public string $email = '';

    public string $mobile_number = '';

    public string $designation = 'Store Manager';

    public string $password = '';

    public ?int $resetUserId = null;

    public string $resetUserName = '';

    public string $new_password = '';

    public function mount(LocalStore $store): void
    {
        Gate::authorize('manageStaff', $store);
        $this->store = $store;
    }

    public function openCreateModal(): void
    {
        Gate::authorize('manageStaff', $this->store);
        $this->resetForm();
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'store-staff-modal');
    }

    public function openEditModal(int $userId): void
    {
        Gate::authorize('manageStaff', $this->store);
        $staffUser = User::query()
            ->with('staffProfile')
            ->whereHas('staffProfile', fn ($q) => $q->where('assigned_store_id', $this->store->id))
            ->findOrFail($userId);

        $this->resetValidation();
        $this->editingUserId = $staffUser->id;
        $this->name = $staffUser->name;
        $this->email = $staffUser->email;
        $this->mobile_number = (string) ($staffUser->mobile_number ?? '');
        $this->designation = (string) ($staffUser->staffProfile?->designation ?? 'Store Manager');
        $this->password = '';

        $this->dispatch('open-modal', name: 'store-staff-modal');
    }

    public function save(StoreStaffService $service): void
    {
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:160'],
            'mobile_number' => ['nullable', 'string', 'max:20'],
            'designation' => ['required', 'string', 'max:100'],
        ];

        if ($this->editingUserId === null) {
            $rules['password'] = ['required', 'string', 'min:8'];
        }

        $this->validate($rules);

        try {
            if ($this->editingUserId !== null) {
                $staffUser = User::query()->findOrFail($this->editingUserId);
                $service->update(auth()->user(), $this->store, $staffUser, [
                    'name' => $this->name,
                    'email' => $this->email,
                    'mobile_number' => $this->mobile_number,
                    'designation' => $this->designation,
                ]);
                $msg = 'Store staff updated.';
            } else {
                $service->create(auth()->user(), $this->store, [
                    'name' => $this->name,
                    'email' => $this->email,
                    'mobile_number' => $this->mobile_number,
                    'designation' => $this->designation,
                    'password' => $this->password,
                ]);
                $msg = 'Store staff account created.';
            }
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError($field, $messages[0]);
            }

            return;
        }

        $this->resetForm();
        $this->dispatch('close-modal', name: 'store-staff-modal');
        $this->dispatch('naati-toast', type: 'success', title: 'Store Staff', message: $msg);
    }

    public function toggleStatus(int $userId, StoreStaffService $service): void
    {
        $staffUser = User::query()->findOrFail($userId);
        $updated = $service->toggleStatus(auth()->user(), $this->store, $staffUser);

        $this->dispatch('naati-toast', type: 'success', title: 'Access Updated', message: "{$updated->name} access updated.");
    }

    public function openResetPasswordModal(int $userId): void
    {
        Gate::authorize('manageStaff', $this->store);
        $staffUser = User::query()
            ->whereHas('staffProfile', fn ($q) => $q->where('assigned_store_id', $this->store->id))
            ->findOrFail($userId);

        $this->resetUserId = $staffUser->id;
        $this->resetUserName = $staffUser->name;
        $this->new_password = '';
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'store-staff-reset-modal');
    }

    public function confirmResetPassword(StoreStaffService $service): void
    {
        $this->validate([
            'new_password' => ['required', 'string', 'min:8'],
        ]);

        if (! $this->resetUserId) {
            return;
        }

        $staffUser = User::query()->findOrFail($this->resetUserId);
        $service->resetPassword(auth()->user(), $this->store, $staffUser, $this->new_password);

        $this->resetUserId = null;
        $this->new_password = '';
        $this->dispatch('close-modal', name: 'store-staff-reset-modal');
        $this->dispatch('naati-toast', type: 'success', title: 'Password Reset', message: 'Store staff password updated.');
    }

    public function render(): View
    {
        $staffProfiles = $this->store->staffProfiles()
            ->with('user')
            ->orderByDesc('id')
            ->get();

        return view('livewire.admin.local-stores.staff', [
            'staffProfiles' => $staffProfiles,
        ])->layout('layouts.admin', [
            'title' => "Staff — {$this->store->name}",
            'breadcrumbs' => [
                ['label' => 'Delivery Operations'],
                ['label' => 'Local Stores', 'url' => route('admin.local-stores.index')],
                ['label' => $this->store->store_code, 'url' => route('admin.local-stores.show', $this->store)],
                ['label' => 'Staff'],
            ],
        ]);
    }

    private function resetForm(): void
    {
        $this->editingUserId = null;
        $this->name = '';
        $this->email = '';
        $this->mobile_number = '';
        $this->designation = 'Store Manager';
        $this->password = '';
    }
}
