<?php

namespace App\Livewire\Admin;

use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Services\AuditLogger;
use App\Support\PermissionRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Profile extends Component
{
    public string $name = '';

    public string $email = '';

    public string $mobile_number = '';

    public string $contact_number = '';

    public string $alternate_contact_number = '';

    public string $address = '';

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(): void
    {
        $user = auth()->user()->loadMissing(['staffProfile', 'roles.permissions', 'permissions']);
        $profile = $user->staffProfile;

        $this->name = $user->name;
        $this->email = $user->email;
        $this->mobile_number = (string) ($user->mobile_number ?? '');
        $this->contact_number = (string) ($profile?->contact_number ?? '');
        $this->alternate_contact_number = (string) ($profile?->alternate_contact_number ?? '');
        $this->address = (string) ($profile?->address ?? '');
    }

    public function updateProfile(UpdateUserProfileInformation $updater, AuditLogger $auditLogger): void
    {
        $user = auth()->user();

        try {
            $updater->update($user, [
                'name' => $this->name,
                'email' => $this->email,
                'mobile_number' => $this->mobile_number,
            ]);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages($exception->errors());
        }

        $this->validate([
            'contact_number' => ['nullable', 'string', 'max:20'],
            'alternate_contact_number' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($user->staffProfile) {
            $user->staffProfile->update([
                'contact_number' => $this->contact_number ?: null,
                'alternate_contact_number' => $this->alternate_contact_number ?: null,
                'address' => $this->address ?: null,
            ]);
        }

        $auditLogger->log(
            action: 'profile.updated',
            subject: $user,
            targetLabel: "{$user->name} ({$user->email})",
        );

        $this->dispatch('naati-toast',
            type: 'success',
            title: 'Profile Updated',
            message: 'Your personal information has been saved.',
        );
    }

    public function updatePassword(UpdateUserPassword $updater, AuditLogger $auditLogger): void
    {
        $user = auth()->user();

        try {
            $updater->update($user, [
                'current_password' => $this->current_password,
                'password' => $this->password,
                'password_confirmation' => $this->password_confirmation,
            ]);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages($exception->errors());
        }

        $this->reset(['current_password', 'password', 'password_confirmation']);

        $auditLogger->log(
            action: 'profile.password_changed',
            subject: $user,
            targetLabel: "{$user->name} ({$user->email})",
        );

        $this->dispatch('naati-toast',
            type: 'success',
            title: 'Password Updated',
            message: 'Your password has been changed securely.',
        );
    }

    public function render(): View
    {
        $user = auth()->user()->loadMissing(['staffProfile', 'roles.permissions', 'permissions']);

        $effectivePermissions = $user->isSuperAdmin()
            ? PermissionRegistry::allNames()
            : $user->getAllPermissions()->pluck('name')->all();

        return view('livewire.admin.profile', [
            'user' => $user,
            'profile' => $user->staffProfile,
            'roleName' => $user->primaryRoleLabel(),
            'status' => $user->resolvedStatus(),
            'effectivePermissions' => $effectivePermissions,
        ])->layout('layouts.admin', [
            'title' => 'My Profile',
            'breadcrumbs' => [
                ['label' => 'Administration'],
                ['label' => 'My Profile'],
            ],
        ]);
    }
}
