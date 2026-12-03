<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Models\LocalStore;
use App\Models\StaffProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StoreStaffService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function create(User $actor, LocalStore $store, array $data): User
    {
        Gate::forUser($actor)->authorize('manageStaff', $store);

        $email = strtolower(trim((string) $data['email']));
        $mobile = trim((string) ($data['mobile_number'] ?? '')) ?: null;

        $staffUser = DB::transaction(function () use ($store, $data, $email, $mobile): User {
            if (User::query()->where('email', $email)->exists()) {
                throw ValidationException::withMessages(['email' => 'This email address is already registered.']);
            }
            if ($mobile !== null && User::query()->where('mobile_number', $mobile)->exists()) {
                throw ValidationException::withMessages(['mobile_number' => 'This mobile number is already registered.']);
            }

            $user = User::create([
                'name' => trim((string) $data['name']),
                'email' => $email,
                'mobile_number' => $mobile,
                'password' => Hash::make((string) ($data['password'] ?? Str::random(16))),
                'account_status' => AccountStatus::Active->value,
                'email_verified_at' => now(),
            ]);

            $user->assignRole(AdminRole::LocalStoreManager->value);

            StaffProfile::create([
                'user_id' => $user->id,
                'employee_code' => 'NB-STF-'.str_pad((string) $user->id, 4, '0', STR_PAD_LEFT),
                'designation' => trim((string) ($data['designation'] ?? 'Store Manager')),
                'department' => 'Local Store Operations',
                'joining_date' => $data['joining_date'] ?? now()->toDateString(),
                'contact_number' => $mobile,
                'employment_status' => 'active',
                'assigned_store_id' => $store->id,
            ]);

            return $user->load('staffProfile');
        });

        $this->auditLogger->log(
            action: 'local_store.staff_created',
            subject: $staffUser,
            targetLabel: "{$staffUser->name} ({$store->store_code})",
            newState: ['assigned_store_id' => $store->id, 'email' => $staffUser->email],
        );

        return $staffUser;
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function update(User $actor, LocalStore $store, User $staffUser, array $data): User
    {
        Gate::forUser($actor)->authorize('manageStaff', $store);

        $profile = $staffUser->staffProfile;
        if ($profile === null || $profile->assigned_store_id !== $store->id) {
            throw ValidationException::withMessages(['staff' => 'This staff member is not assigned to the selected store.']);
        }

        $email = strtolower(trim((string) $data['email']));
        $mobile = trim((string) ($data['mobile_number'] ?? '')) ?: null;

        $updated = DB::transaction(function () use ($staffUser, $profile, $data, $email, $mobile): User {
            if (User::query()->where('email', $email)->whereKeyNot($staffUser->id)->exists()) {
                throw ValidationException::withMessages(['email' => 'This email address is already registered.']);
            }
            if ($mobile !== null && User::query()->where('mobile_number', $mobile)->whereKeyNot($staffUser->id)->exists()) {
                throw ValidationException::withMessages(['mobile_number' => 'This mobile number is already registered.']);
            }

            $staffUser->update([
                'name' => trim((string) $data['name']),
                'email' => $email,
                'mobile_number' => $mobile,
            ]);

            $profile->update([
                'designation' => trim((string) ($data['designation'] ?? $profile->designation)),
                'contact_number' => $mobile,
            ]);

            return $staffUser->fresh('staffProfile');
        });

        $this->auditLogger->log(
            action: 'local_store.staff_updated',
            subject: $updated,
            targetLabel: "{$updated->name} ({$store->store_code})",
            newState: ['name' => $updated->name, 'email' => $updated->email, 'mobile_number' => $updated->mobile_number],
        );

        return $updated;
    }

    /**
     * @throws ValidationException
     */
    public function toggleStatus(User $actor, LocalStore $store, User $staffUser): User
    {
        Gate::forUser($actor)->authorize('manageStaff', $store);

        $profile = $staffUser->staffProfile;
        if ($profile === null || $profile->assigned_store_id !== $store->id) {
            throw ValidationException::withMessages(['staff' => 'This staff member is not assigned to the selected store.']);
        }

        $nextStatus = $staffUser->account_status === AccountStatus::Active
            ? AccountStatus::Inactive
            : AccountStatus::Active;

        $staffUser->update(['account_status' => $nextStatus->value]);
        $profile->update(['employment_status' => $nextStatus === AccountStatus::Active ? 'active' : 'inactive']);

        $this->auditLogger->log(
            action: $nextStatus === AccountStatus::Active ? 'local_store.staff_activated' : 'local_store.staff_deactivated',
            subject: $staffUser,
            targetLabel: "{$staffUser->name} ({$store->store_code})",
            newState: ['account_status' => $nextStatus->value],
        );

        return $staffUser->fresh('staffProfile');
    }

    /**
     * @throws ValidationException
     */
    public function resetPassword(User $actor, LocalStore $store, User $staffUser, string $newPassword): void
    {
        Gate::forUser($actor)->authorize('manageStaff', $store);

        $profile = $staffUser->staffProfile;
        if ($profile === null || $profile->assigned_store_id !== $store->id) {
            throw ValidationException::withMessages(['staff' => 'This staff member is not assigned to the selected store.']);
        }

        $staffUser->update([
            'password' => Hash::make($newPassword),
            'password_changed_at' => now(),
        ]);

        $this->auditLogger->log(
            action: 'local_store.staff_password_reset',
            subject: $staffUser,
            targetLabel: "{$staffUser->name} ({$store->store_code})",
        );
    }
}
