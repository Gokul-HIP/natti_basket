<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\AgronomistRole;
use App\Models\Agronomist;
use App\Models\User;
use App\Services\Auth\UserMobileDirectory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AgronomistService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly UserMobileDirectory $mobileDirectory,
    ) {}

    public function generateNextCode(): string
    {
        $nextId = ((int) Agronomist::query()->max('id')) + 1;

        do {
            $candidate = 'NB-AGR-'.str_pad((string) $nextId, 4, '0', STR_PAD_LEFT);
            $nextId++;
        } while (Agronomist::query()->where('agronomist_code', $candidate)->exists());

        return $candidate;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{path: string, original_name: string}|null  $photoSpec
     *
     * @throws ValidationException
     */
    public function create(User $actor, array $data, ?array $photoSpec = null): Agronomist
    {
        Gate::forUser($actor)->authorize('create', Agronomist::class);

        $name = trim((string) ($data['name'] ?? ''));
        $qualification = trim((string) ($data['qualification'] ?? ''));

        if ($name === '' || $qualification === '') {
            throw ValidationException::withMessages([
                'name' => $name === '' ? 'Agronomist name is required.' : [],
                'qualification' => $qualification === '' ? 'Qualification/degree is required.' : [],
            ]);
        }

        $agronomist = DB::transaction(function () use ($actor, $data, $name, $qualification, $photoSpec): Agronomist {
            return Agronomist::query()->create([
                'agronomist_code' => $this->generateNextCode(),
                'name' => $name,
                'qualification' => $qualification,
                'short_bio' => trim((string) ($data['short_bio'] ?? '')) ?: null,
                'credentials' => trim((string) ($data['credentials'] ?? '')) ?: null,
                'photo_disk' => $photoSpec !== null ? CatalogueMediaService::DISK : null,
                'photo_path' => $photoSpec['path'] ?? null,
                'photo_original_name' => $photoSpec['original_name'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
        });

        $this->auditLogger->log(
            action: 'agronomist.created',
            subject: $agronomist,
            targetLabel: "{$agronomist->agronomist_code} — {$agronomist->name}",
            newState: ['is_active' => $agronomist->is_active, 'qualification' => $agronomist->qualification],
        );

        return $agronomist;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{path: string, original_name: string}|null  $photoSpec
     *
     * @throws ValidationException
     */
    public function update(User $actor, Agronomist $agronomist, array $data, ?array $photoSpec = null, bool $removePhoto = false): Agronomist
    {
        Gate::forUser($actor)->authorize('update', $agronomist);

        $name = trim((string) ($data['name'] ?? ''));
        $qualification = trim((string) ($data['qualification'] ?? ''));

        if ($name === '' || $qualification === '') {
            throw ValidationException::withMessages([
                'name' => $name === '' ? 'Agronomist name is required.' : [],
                'qualification' => $qualification === '' ? 'Qualification/degree is required.' : [],
            ]);
        }

        $previous = [
            'name' => $agronomist->name,
            'qualification' => $agronomist->qualification,
            'is_active' => $agronomist->is_active,
        ];

        $updated = DB::transaction(function () use ($actor, $agronomist, $data, $name, $qualification, $photoSpec, $removePhoto): Agronomist {
            $locked = Agronomist::query()->lockForUpdate()->findOrFail($agronomist->id);

            $photoDisk = $locked->photo_disk;
            $photoPath = $locked->photo_path;
            $photoName = $locked->photo_original_name;

            if ($photoSpec !== null) {
                $photoDisk = CatalogueMediaService::DISK;
                $photoPath = $photoSpec['path'];
                $photoName = $photoSpec['original_name'];
            } elseif ($removePhoto) {
                $photoDisk = null;
                $photoPath = null;
                $photoName = null;
            }

            $locked->update([
                'name' => $name,
                'qualification' => $qualification,
                'short_bio' => trim((string) ($data['short_bio'] ?? '')) ?: null,
                'credentials' => trim((string) ($data['credentials'] ?? '')) ?: null,
                'photo_disk' => $photoDisk,
                'photo_path' => $photoPath,
                'photo_original_name' => $photoName,
                'is_active' => (bool) ($data['is_active'] ?? $locked->is_active),
                'updated_by' => $actor->id,
            ]);

            return $locked->fresh();
        });

        $this->auditLogger->log(
            action: 'agronomist.updated',
            subject: $updated,
            targetLabel: "{$updated->agronomist_code} — {$updated->name}",
            previousState: $previous,
            newState: ['name' => $updated->name, 'qualification' => $updated->qualification, 'is_active' => $updated->is_active],
        );

        return $updated;
    }

    public function toggleStatus(User $actor, Agronomist $agronomist): Agronomist
    {
        Gate::forUser($actor)->authorize('toggleStatus', $agronomist);

        $updated = DB::transaction(function () use ($actor, $agronomist): Agronomist {
            $locked = Agronomist::query()->lockForUpdate()->findOrFail($agronomist->id);
            $locked->update([
                'is_active' => ! $locked->is_active,
                'updated_by' => $actor->id,
            ]);

            return $locked->fresh();
        });

        $this->auditLogger->log(
            action: $updated->is_active ? 'agronomist.activated' : 'agronomist.deactivated',
            subject: $updated,
            targetLabel: "{$updated->agronomist_code} — {$updated->name}",
            previousState: ['is_active' => ! $updated->is_active],
            newState: ['is_active' => $updated->is_active],
        );

        return $updated;
    }

    /**
     * Create and link a dedicated portal login account to an existing agronomist profile.
     *
     * @return array{agronomist: Agronomist, setup_url: ?string}
     *
     * @throws ValidationException
     */
    public function createPortalAccount(
        User $actor,
        Agronomist $agronomist,
        string $email,
        ?string $password = null,
        ?string $mobileNumber = null,
    ): array {
        Gate::forUser($actor)->authorize('manageAccount', $agronomist);

        $cleanEmail = Str::lower(trim($email));
        if ($cleanEmail === '' || ! filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['email' => 'Please enter a valid email address.']);
        }

        if ($agronomist->user_id !== null) {
            throw ValidationException::withMessages(['email' => 'This agronomist profile already has a linked portal account.']);
        }

        if (User::query()->where('email', $cleanEmail)->exists()) {
            throw ValidationException::withMessages(['email' => 'An account with this email address already exists.']);
        }

        $mobileNumber = $this->mobileDirectory->assertAvailableOrBlank($mobileNumber);

        $hasPassword = is_string($password) && trim($password) !== '';

        $linked = DB::transaction(function () use ($actor, $agronomist, $cleanEmail, $password, $mobileNumber, $hasPassword): Agronomist {
            $locked = Agronomist::query()->lockForUpdate()->findOrFail($agronomist->id);

            if ($locked->user_id !== null) {
                throw ValidationException::withMessages(['email' => 'This agronomist profile already has a linked portal account.']);
            }

            $user = User::query()->create([
                'name' => $locked->name,
                'email' => $cleanEmail,
                'mobile_number' => $mobileNumber,
                'password' => Hash::make($hasPassword ? $password : Str::random(40)),
                'account_status' => $hasPassword ? AccountStatus::Active : AccountStatus::PendingActivation,
            ]);

            $user->assignRole(AgronomistRole::Agronomist->value);

            $locked->update([
                'user_id' => $user->id,
                'portal_access_enabled' => $hasPassword,
                'account_invited_at' => now(),
                'account_suspended_at' => null,
                'updated_by' => $actor->id,
            ]);

            return $locked->fresh('user');
        }, 5);

        $setupUrl = null;
        if (! $hasPassword && $linked->user !== null) {
            $token = Password::broker()->createToken($linked->user);
            $setupUrl = url(route('password.reset', [
                'token' => $token,
                'email' => $linked->user->email,
            ], false));
        }

        $this->auditLogger->log(
            action: 'agronomist.account_created',
            subject: $linked,
            targetLabel: "{$linked->agronomist_code} — {$linked->name}",
            newState: [
                'user_id' => $linked->user_id,
                'email' => $linked->user?->email,
                'portal_access_enabled' => $linked->portal_access_enabled,
                'account_status' => $linked->user?->account_status?->value,
            ],
        );

        return [
            'agronomist' => $linked,
            'setup_url' => $setupUrl,
        ];
    }

    /**
     * Activate, deactivate, or suspend an agronomist's portal access without deleting the profile.
     *
     * @throws ValidationException
     */
    public function setPortalAccess(User $actor, Agronomist $agronomist, bool $enabled, ?string $reason = null): Agronomist
    {
        Gate::forUser($actor)->authorize('manageAccount', $agronomist);

        if ($agronomist->user_id === null) {
            throw ValidationException::withMessages(['portal_access' => 'Create and link a portal account first.']);
        }

        $previousPortal = $agronomist->portal_access_enabled;
        $previousStatus = $agronomist->user?->account_status?->value;

        $updated = DB::transaction(function () use ($actor, $agronomist, $enabled): Agronomist {
            $locked = Agronomist::query()->lockForUpdate()->with('user')->findOrFail($agronomist->id);

            $locked->update([
                'portal_access_enabled' => $enabled,
                'account_suspended_at' => $enabled ? null : now(),
                'updated_by' => $actor->id,
            ]);

            if ($locked->user !== null) {
                $locked->user->update([
                    'account_status' => $enabled ? AccountStatus::Active : AccountStatus::Suspended,
                ]);
            }

            return $locked->fresh('user');
        }, 5);

        $this->auditLogger->log(
            action: $enabled ? 'agronomist.portal_activated' : 'agronomist.portal_suspended',
            subject: $updated,
            targetLabel: "{$updated->agronomist_code} — {$updated->name}",
            previousState: ['portal_access_enabled' => $previousPortal, 'account_status' => $previousStatus],
            newState: ['portal_access_enabled' => $updated->portal_access_enabled, 'account_status' => $updated->user?->account_status?->value],
            reason: $reason,
        );

        return $updated;
    }

    /**
     * Issue a secure password setup/reset link for the linked agronomist portal account.
     *
     * @return array{setup_url: string}
     *
     * @throws ValidationException
     */
    public function initiatePasswordReset(User $actor, Agronomist $agronomist): array
    {
        Gate::forUser($actor)->authorize('manageAccount', $agronomist);

        $agronomist->loadMissing('user');
        if ($agronomist->user === null) {
            throw ValidationException::withMessages(['email' => 'No portal account is linked to this agronomist profile.']);
        }

        $token = Password::broker()->createToken($agronomist->user);
        $setupUrl = url(route('password.reset', [
            'token' => $token,
            'email' => $agronomist->user->email,
        ], false));

        $agronomist->update([
            'account_invited_at' => now(),
            'updated_by' => $actor->id,
        ]);

        $this->auditLogger->log(
            action: 'agronomist.password_reset_initiated',
            subject: $agronomist,
            targetLabel: "{$agronomist->agronomist_code} — {$agronomist->name}",
            newState: ['user_id' => $agronomist->user_id, 'email' => $agronomist->user->email],
        );

        return ['setup_url' => $setupUrl];
    }

    /**
     * @return list<string>
     */
    public function allReferencedPhotoPaths(): array
    {
        return Agronomist::query()
            ->whereNotNull('photo_path')
            ->pluck('photo_path')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
