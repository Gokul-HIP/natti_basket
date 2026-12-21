<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Models\StaffProfile;
use App\Models\User;
use App\Notifications\StaffAccountInvitationNotification;
use App\Services\Auth\UserMobileDirectory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StaffManagementService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly UserMobileDirectory $mobileDirectory,
    ) {}

    /**
     * Create a new staff user, profile, role assignment, and secure password setup link.
     *
     * @param  array<string, mixed>  $data
     * @return array{user: User, setup_url: string}
     *
     * @throws AuthorizationException|ValidationException
     */
    public function createStaff(User $actor, array $data): array
    {
        Gate::forUser($actor)->authorize('create', User::class);

        $roleName = (string) $data['role'];
        $this->guardRoleAssignment($actor, new User, $roleName);

        $status = AccountStatus::from((string) ($data['account_status'] ?? AccountStatus::PendingActivation->value));

        $mobileNumber = $this->mobileDirectory->assertAvailable((string) $data['mobile_number']);

        $user = DB::transaction(function () use ($data, $roleName, $status, $mobileNumber): User {
            $user = User::create([
                'name' => trim((string) $data['name']),
                'email' => mb_strtolower(trim((string) $data['email'])),
                'mobile_number' => $mobileNumber,
                // Random high-entropy password until the staff member completes activation link
                'password' => Str::random(48),
                'account_status' => $status,
                'email_verified_at' => $status === AccountStatus::Active ? now() : null,
            ]);

            StaffProfile::create([
                'user_id' => $user->id,
                'employee_code' => mb_strtoupper(trim((string) $data['employee_code'])),
                'designation' => trim((string) $data['designation']),
                'department' => trim((string) $data['department']),
                'joining_date' => $data['joining_date'] ?: null,
                'contact_number' => $data['contact_number'] ?? $mobileNumber,
                'alternate_contact_number' => $data['alternate_contact_number'] ?? null,
                'address' => $data['address'] ?? null,
                'employment_status' => $status->value,
            ]);

            $user->syncRoles([$roleName]);

            return $user;
        });

        $setupUrl = $this->issuePasswordSetupLink($user, isInitialSetup: true);

        $this->auditLogger->log(
            action: 'staff.created',
            subject: $user,
            targetLabel: "{$user->name} ({$user->email})",
            newState: [
                'role' => $roleName,
                'account_status' => $status->value,
                'employee_code' => $user->staffProfile?->employee_code,
                'designation' => $user->staffProfile?->designation,
                'department' => $user->staffProfile?->department,
            ],
        );

        return [
            'user' => $user->fresh(['staffProfile', 'roles']),
            'setup_url' => $setupUrl,
        ];
    }

    /**
     * Update an existing staff account, profile, and role assignment.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException|ValidationException
     */
    public function updateStaff(User $actor, User $target, array $data): User
    {
        Gate::forUser($actor)->authorize('update', $target);

        $previousRole = $target->getRoleNames()->first();
        $newRole = (string) ($data['role'] ?? $previousRole);
        $previousStatus = $target->resolvedStatus();
        $newStatus = AccountStatus::from((string) ($data['account_status'] ?? $previousStatus->value));

        if ($newRole !== $previousRole) {
            $this->guardRoleAssignment($actor, $target, $newRole);
            $this->guardLastSuperAdmin($target, $newRole, $newStatus);
        }

        if ($newStatus !== $previousStatus) {
            Gate::forUser($actor)->authorize('changeStatus', $target);
            $this->guardLastSuperAdmin($target, $newRole, $newStatus);
        }

        $previousSnapshot = [
            'name' => $target->name,
            'email' => $target->email,
            'mobile_number' => $target->mobile_number,
            'account_status' => $previousStatus->value,
            'role' => $previousRole,
            'employee_code' => $target->staffProfile?->employee_code,
            'designation' => $target->staffProfile?->designation,
            'department' => $target->staffProfile?->department,
        ];

        $mobileNumber = $this->mobileDirectory->assertAvailable((string) $data['mobile_number'], $target->id);

        DB::transaction(function () use ($target, $data, $newRole, $newStatus, $mobileNumber): void {
            $target->forceFill([
                'name' => trim((string) $data['name']),
                'email' => mb_strtolower(trim((string) $data['email'])),
                'mobile_number' => $mobileNumber,
                'account_status' => $newStatus,
            ])->save();

            $target->staffProfile()->updateOrCreate(
                ['user_id' => $target->id],
                [
                    'employee_code' => mb_strtoupper(trim((string) $data['employee_code'])),
                    'designation' => trim((string) $data['designation']),
                    'department' => trim((string) $data['department']),
                    'joining_date' => $data['joining_date'] ?: null,
                    'contact_number' => $data['contact_number'] ?? $mobileNumber,
                    'alternate_contact_number' => $data['alternate_contact_number'] ?? null,
                    'address' => $data['address'] ?? null,
                    'employment_status' => $newStatus->value,
                ],
            );

            if ($newRole !== '') {
                $target->syncRoles([$newRole]);
            }
        });

        $updated = $target->fresh(['staffProfile', 'roles']);

        $this->auditLogger->log(
            action: $newRole !== $previousRole ? 'staff.role_assigned' : 'staff.updated',
            subject: $updated,
            targetLabel: "{$updated->name} ({$updated->email})",
            previousState: $previousSnapshot,
            newState: [
                'name' => $updated->name,
                'email' => $updated->email,
                'mobile_number' => $updated->mobile_number,
                'account_status' => $newStatus->value,
                'role' => $newRole,
                'employee_code' => $updated->staffProfile?->employee_code,
                'designation' => $updated->staffProfile?->designation,
                'department' => $updated->staffProfile?->department,
            ],
        );

        return $updated;
    }

    /**
     * Transition a staff account's status (Active, Inactive, Suspended).
     *
     * @throws AuthorizationException|ValidationException
     */
    public function changeStatus(User $actor, User $target, AccountStatus $newStatus, ?string $reason = null): User
    {
        Gate::forUser($actor)->authorize('changeStatus', $target);

        if ($actor->id === $target->id) {
            throw new AuthorizationException('You cannot change the status of your own account.');
        }

        $previousStatus = $target->resolvedStatus();
        $currentRole = (string) ($target->getRoleNames()->first() ?? '');

        $this->guardLastSuperAdmin($target, $currentRole, $newStatus);

        DB::transaction(function () use ($target, $newStatus): void {
            $target->forceFill(['account_status' => $newStatus])->save();

            if ($target->staffProfile) {
                $target->staffProfile->update(['employment_status' => $newStatus->value]);
            }
        });

        $action = match ($newStatus) {
            AccountStatus::Active => 'staff.activated',
            AccountStatus::Inactive => 'staff.deactivated',
            AccountStatus::Suspended => 'staff.suspended',
            AccountStatus::PendingActivation => 'staff.status_changed',
        };

        $this->auditLogger->log(
            action: $action,
            subject: $target,
            targetLabel: "{$target->name} ({$target->email})",
            previousState: ['account_status' => $previousStatus->value],
            newState: ['account_status' => $newStatus->value],
            reason: $reason,
        );

        return $target->fresh(['staffProfile', 'roles']);
    }

    /**
     * Initiate a secure password setup / reset email link without ever exposing plaintext passwords.
     *
     * @throws AuthorizationException
     */
    public function initiatePasswordReset(User $actor, User $target): string
    {
        Gate::forUser($actor)->authorize('resetPassword', $target);

        $url = $this->issuePasswordSetupLink($target, isInitialSetup: false);

        $this->auditLogger->log(
            action: 'staff.password_reset_initiated',
            subject: $target,
            targetLabel: "{$target->name} ({$target->email})",
        );

        return $url;
    }

    /**
     * Generate a secure one-time password setup token and dispatch notification.
     */
    private function issuePasswordSetupLink(User $user, bool $isInitialSetup): string
    {
        $token = Password::broker()->createToken($user);

        $user->notify(new StaffAccountInvitationNotification($token, $isInitialSetup));

        return url(route('password.reset', [
            'token' => $token,
            'email' => $user->email,
        ], false));
    }

    /**
     * Ensure actor is authorized to assign the requested role.
     *
     * @throws AuthorizationException|ValidationException
     */
    private function guardRoleAssignment(User $actor, User $target, string $roleName): void
    {
        if (! Gate::forUser($actor)->allows('assignRole', [$target, $roleName])) {
            throw new AuthorizationException('You are not authorized to assign this role.');
        }

        if ($roleName === '') {
            throw ValidationException::withMessages(['role' => 'Please select a valid operational role.']);
        }
    }

    /**
     * Prevent demoting, deactivating, or suspending the last active Super Admin.
     *
     * @throws ValidationException
     */
    private function guardLastSuperAdmin(User $target, string $nextRole, AccountStatus $nextStatus): void
    {
        if (! $target->isSuperAdmin()) {
            return;
        }

        $stillActiveSuperAdmin = $nextRole === AdminRole::SuperAdmin->value
            && $nextStatus === AccountStatus::Active;

        if ($stillActiveSuperAdmin) {
            return;
        }

        $activeSuperAdmins = User::role(AdminRole::SuperAdmin->value)
            ->where('account_status', AccountStatus::Active->value)
            ->where('id', '!=', $target->id)
            ->count();

        if ($activeSuperAdmins === 0) {
            throw ValidationException::withMessages([
                'role' => 'The last active Super Admin account cannot be demoted, deactivated, or suspended.',
            ]);
        }
    }
}
