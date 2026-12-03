<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\PartnerAvailabilityStatus;
use App\Enums\VehicleType;
use App\Models\DeliveryPartner;
use App\Models\LocalStore;
use App\Models\LocalStoreDeliveryPartner;
use App\Models\ServiceArea;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DeliveryPartnerService
{
    public function __construct(
        private readonly CodeSequenceService $sequences,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $serviceAreaIds
     *
     * @throws ValidationException
     */
    public function create(User $actor, array $data, array $serviceAreaIds = [], ?int $initialStoreId = null): DeliveryPartner
    {
        Gate::forUser($actor)->authorize('create', DeliveryPartner::class);

        $email = strtolower(trim((string) $data['email']));
        $mobile = trim((string) $data['mobile_number']);
        $vehicleType = $this->resolveVehicleType((string) $data['vehicle_type']);
        $availability = $this->resolveAvailability((string) ($data['availability_status'] ?? PartnerAvailabilityStatus::Unavailable->value));
        $isActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true;
        $autoAssign = array_key_exists('auto_assign_enabled', $data) ? (bool) $data['auto_assign_enabled'] : false;
        $cleanServiceAreaIds = $this->normalizeServiceAreaIds($serviceAreaIds);

        if (! $isActive) {
            $availability = PartnerAvailabilityStatus::Unavailable;
        }

        $partner = $this->sequences->withRetry(function () use (
            $actor,
            $data,
            $email,
            $mobile,
            $vehicleType,
            $availability,
            $isActive,
            $autoAssign,
            $cleanServiceAreaIds,
            $initialStoreId,
        ): DeliveryPartner {
            return DB::transaction(function () use (
                $actor,
                $data,
                $email,
                $mobile,
                $vehicleType,
                $availability,
                $isActive,
                $autoAssign,
                $cleanServiceAreaIds,
                $initialStoreId,
            ): DeliveryPartner {
                if (User::query()->where('email', $email)->exists()) {
                    throw ValidationException::withMessages(['email' => 'This email address is already registered.']);
                }
                if (User::query()->where('mobile_number', $mobile)->exists()) {
                    throw ValidationException::withMessages(['mobile_number' => 'This mobile number is already registered.']);
                }

                $this->assertActiveServiceAreas($cleanServiceAreaIds);

                $partnerCode = ! empty($data['partner_code'])
                    ? strtoupper(trim((string) $data['partner_code']))
                    : $this->sequences->nextCode('delivery_partner_code', 'NB-DLP-');

                if (DeliveryPartner::query()->where('partner_code', $partnerCode)->exists()) {
                    throw ValidationException::withMessages(['partner_code' => 'This Partner ID is already in use.']);
                }

                $user = User::create([
                    'name' => trim((string) $data['name']),
                    'email' => $email,
                    'mobile_number' => $mobile,
                    'password' => Hash::make((string) ($data['password'] ?? Str::random(16))),
                    'account_status' => AccountStatus::Active->value,
                    'email_verified_at' => now(),
                ]);
                $user->assignRole(AdminRole::DeliveryPartner->value);

                $partner = DeliveryPartner::create([
                    'user_id' => $user->id,
                    'partner_code' => $partnerCode,
                    'address' => trim((string) ($data['address'] ?? '')) ?: null,
                    'profile_photo_path' => $data['profile_photo_path'] ?? null,
                    'vehicle_type' => $vehicleType->value,
                    'vehicle_registration_number' => strtoupper(trim((string) $data['vehicle_registration_number'])),
                    'joining_date' => ($data['joining_date'] ?? null) ?: null,
                    'availability_status' => $availability->value,
                    'auto_assign_enabled' => $autoAssign,
                    'is_active' => $isActive,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);

                if ($cleanServiceAreaIds !== []) {
                    $pivotData = [];
                    foreach ($cleanServiceAreaIds as $saId) {
                        $pivotData[$saId] = ['assigned_by' => $actor->id];
                    }
                    $partner->serviceAreas()->sync($pivotData);
                }

                if ($initialStoreId !== null) {
                    $store = LocalStore::query()->lockForUpdate()->findOrFail($initialStoreId);
                    $this->linkToStoreInternal($actor, $store, $partner);
                }

                return $partner->load(['user', 'serviceAreas', 'activeStoreLink.localStore']);
            });
        });

        $this->auditLogger->log(
            action: 'delivery_partner.created',
            subject: $partner,
            targetLabel: "{$partner->partner_code} — {$partner->user->name}",
            newState: [
                'vehicle_type' => $partner->vehicle_type?->value,
                'availability_status' => $partner->availability_status?->value,
                'auto_assign_enabled' => $partner->auto_assign_enabled,
                'is_active' => $partner->is_active,
            ],
        );

        return $partner;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>|null  $serviceAreaIds
     *
     * @throws ValidationException
     */
    public function update(User $actor, DeliveryPartner $partner, array $data, ?array $serviceAreaIds = null): DeliveryPartner
    {
        Gate::forUser($actor)->authorize('update', $partner);

        $email = strtolower(trim((string) $data['email']));
        $mobile = trim((string) $data['mobile_number']);
        $vehicleType = $this->resolveVehicleType((string) $data['vehicle_type']);

        $updated = DB::transaction(function () use ($actor, $partner, $data, $email, $mobile, $vehicleType, $serviceAreaIds): DeliveryPartner {
            $locked = DeliveryPartner::query()->with('user')->lockForUpdate()->findOrFail($partner->id);
            $user = $locked->user;

            if (User::query()->where('email', $email)->whereKeyNot($user->id)->exists()) {
                throw ValidationException::withMessages(['email' => 'This email address is already registered.']);
            }
            if (User::query()->where('mobile_number', $mobile)->whereKeyNot($user->id)->exists()) {
                throw ValidationException::withMessages(['mobile_number' => 'This mobile number is already registered.']);
            }

            $user->update([
                'name' => trim((string) $data['name']),
                'email' => $email,
                'mobile_number' => $mobile,
            ]);

            $locked->update([
                'address' => trim((string) ($data['address'] ?? '')) ?: null,
                'profile_photo_path' => array_key_exists('profile_photo_path', $data) ? $data['profile_photo_path'] : $locked->profile_photo_path,
                'vehicle_type' => $vehicleType->value,
                'vehicle_registration_number' => strtoupper(trim((string) $data['vehicle_registration_number'])),
                'joining_date' => ($data['joining_date'] ?? null) ?: null,
                'updated_by' => $actor->id,
            ]);

            if ($serviceAreaIds !== null) {
                Gate::forUser($actor)->authorize('manageCoverage', $locked);
                $this->syncCoverageInternal($actor, $locked, $serviceAreaIds);
            }

            return $locked->fresh(['user', 'serviceAreas', 'activeStoreLink.localStore']);
        });

        $this->auditLogger->log(
            action: 'delivery_partner.updated',
            subject: $updated,
            targetLabel: "{$updated->partner_code} — {$updated->user->name}",
            newState: ['vehicle_type' => $updated->vehicle_type?->value, 'vehicle_registration_number' => $updated->vehicle_registration_number],
        );

        return $updated;
    }

    /**
     * Operational partner profile activation/deactivation.
     * NEVER modifies global users.account_status.
     */
    public function toggleStatus(User $actor, DeliveryPartner $partner, ?bool $isActive = null): DeliveryPartner
    {
        Gate::forUser($actor)->authorize('toggleStatus', $partner);

        $updated = DB::transaction(function () use ($actor, $partner, $isActive): DeliveryPartner {
            $locked = DeliveryPartner::query()->with('user')->lockForUpdate()->findOrFail($partner->id);
            $nextActive = $isActive ?? ! $locked->is_active;

            $payload = [
                'is_active' => $nextActive,
                'updated_by' => $actor->id,
            ];

            if (! $nextActive) {
                $payload['availability_status'] = PartnerAvailabilityStatus::Unavailable->value;
            }

            $locked->update($payload);

            return $locked->fresh(['user']);
        });

        $this->auditLogger->log(
            action: $updated->is_active ? 'delivery_partner.activated' : 'delivery_partner.deactivated',
            subject: $updated,
            targetLabel: "{$updated->partner_code} — {$updated->user->name}",
            previousState: ['is_active' => ! $updated->is_active],
            newState: ['is_active' => $updated->is_active, 'availability_status' => $updated->availability_status?->value],
        );

        return $updated;
    }

    /**
     * @throws ValidationException
     */
    public function updateAvailability(User $actor, DeliveryPartner $partner, string $statusValue): DeliveryPartner
    {
        Gate::forUser($actor)->authorize('manageAvailability', $partner);

        $nextStatus = $this->resolveAvailability($statusValue);
        $previous = $partner->availability_status?->value;

        $updated = DB::transaction(function () use ($actor, $partner, $nextStatus): DeliveryPartner {
            $locked = DeliveryPartner::query()->with('user')->lockForUpdate()->findOrFail($partner->id);

            if ($nextStatus === PartnerAvailabilityStatus::Available) {
                if (! $locked->is_active || $locked->user->account_status !== AccountStatus::Active) {
                    throw ValidationException::withMessages([
                        'availability_status' => 'An inactive partner or inactive user account cannot be set to Available.',
                    ]);
                }
            }

            $locked->update([
                'availability_status' => $nextStatus->value,
                'updated_by' => $actor->id,
            ]);

            return $locked->fresh(['user']);
        });

        $this->auditLogger->log(
            action: 'delivery_partner.availability_changed',
            subject: $updated,
            targetLabel: "{$updated->partner_code} — {$updated->user->name}",
            previousState: ['availability_status' => $previous],
            newState: ['availability_status' => $updated->availability_status?->value],
        );

        return $updated;
    }

    public function updateAssignmentSettings(User $actor, DeliveryPartner $partner, bool $autoAssignEnabled): DeliveryPartner
    {
        Gate::forUser($actor)->authorize('manageAssignmentSettings', $partner);

        $previous = $partner->auto_assign_enabled;

        $updated = DB::transaction(function () use ($actor, $partner, $autoAssignEnabled): DeliveryPartner {
            $locked = DeliveryPartner::query()->lockForUpdate()->findOrFail($partner->id);
            $locked->update([
                'auto_assign_enabled' => $autoAssignEnabled,
                'updated_by' => $actor->id,
            ]);

            return $locked->fresh(['user']);
        });

        $this->auditLogger->log(
            action: 'delivery_partner.assignment_settings_updated',
            subject: $updated,
            targetLabel: "{$updated->partner_code} — {$updated->user->name}",
            previousState: ['auto_assign_enabled' => $previous],
            newState: ['auto_assign_enabled' => $updated->auto_assign_enabled],
        );

        return $updated;
    }

    /**
     * @param  list<int>  $serviceAreaIds
     *
     * @throws ValidationException
     */
    public function syncCoverage(User $actor, DeliveryPartner $partner, array $serviceAreaIds): DeliveryPartner
    {
        Gate::forUser($actor)->authorize('manageCoverage', $partner);

        $updated = DB::transaction(function () use ($actor, $partner, $serviceAreaIds): DeliveryPartner {
            $locked = DeliveryPartner::query()->lockForUpdate()->findOrFail($partner->id);
            $this->syncCoverageInternal($actor, $locked, $serviceAreaIds);

            return $locked->fresh(['user', 'serviceAreas']);
        });

        $this->auditLogger->log(
            action: 'delivery_partner.coverage_updated',
            subject: $updated,
            targetLabel: "{$updated->partner_code} — {$updated->user->name}",
            newState: ['service_area_ids' => $this->normalizeServiceAreaIds($serviceAreaIds)],
        );

        return $updated;
    }

    /**
     * Link a delivery partner to a local store.
     * Rejects if the partner already has an active store link (must explicitly unlink first).
     *
     * @throws ValidationException
     */
    public function linkToStore(User $actor, LocalStore $store, DeliveryPartner $partner): LocalStoreDeliveryPartner
    {
        Gate::forUser($actor)->authorize('managePartners', $store);

        $link = DB::transaction(function () use ($actor, $store, $partner): LocalStoreDeliveryPartner {
            $lockedStore = LocalStore::query()->lockForUpdate()->findOrFail($store->id);
            $lockedPartner = DeliveryPartner::query()->with('user')->lockForUpdate()->findOrFail($partner->id);

            return $this->linkToStoreInternal($actor, $lockedStore, $lockedPartner);
        });

        $this->auditLogger->log(
            action: 'local_store.partner_linked',
            subject: $store,
            targetLabel: "{$store->store_code} ← {$partner->partner_code}",
            newState: ['local_store_id' => $store->id, 'delivery_partner_id' => $partner->id],
        );

        return $link;
    }

    /**
     * Explicitly unlink a delivery partner from a store, preserving history, service areas, and auto_assign_enabled.
     *
     * @throws ValidationException
     */
    public function unlinkFromStore(User $actor, LocalStore $store, DeliveryPartner $partner, ?string $reason = null): LocalStoreDeliveryPartner
    {
        Gate::forUser($actor)->authorize('managePartners', $store);

        $unlinked = DB::transaction(function () use ($actor, $store, $partner, $reason): LocalStoreDeliveryPartner {
            DeliveryPartner::query()->lockForUpdate()->findOrFail($partner->id);

            $activeLink = LocalStoreDeliveryPartner::query()
                ->where('local_store_id', $store->id)
                ->where('delivery_partner_id', $partner->id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if ($activeLink === null) {
                throw ValidationException::withMessages([
                    'partner' => 'This delivery partner is not currently actively linked to this store.',
                ]);
            }

            $activeLink->update([
                'is_active' => false,
                'unlinked_by' => $actor->id,
                'unlinked_at' => now(),
                'unlink_reason' => trim((string) $reason) ?: null,
            ]);

            return $activeLink->fresh();
        });

        $this->auditLogger->log(
            action: 'local_store.partner_unlinked',
            subject: $store,
            targetLabel: "{$store->store_code} ✕ {$partner->partner_code}",
            newState: ['local_store_id' => $store->id, 'delivery_partner_id' => $partner->id, 'is_active' => false],
            reason: $reason,
        );

        return $unlinked;
    }

    /**
     * @throws ValidationException
     */
    private function linkToStoreInternal(User $actor, LocalStore $lockedStore, DeliveryPartner $lockedPartner): LocalStoreDeliveryPartner
    {
        if (! $lockedStore->is_active) {
            throw ValidationException::withMessages([
                'store' => 'Cannot link delivery partners to an inactive local store.',
            ]);
        }

        if (! $lockedPartner->is_active || $lockedPartner->user->account_status !== AccountStatus::Active) {
            throw ValidationException::withMessages([
                'partner' => 'Only active delivery partners with active user accounts can be linked to a store.',
            ]);
        }

        $existingActive = LocalStoreDeliveryPartner::query()
            ->with('localStore')
            ->where('delivery_partner_id', $lockedPartner->id)
            ->where('is_active', true)
            ->lockForUpdate()
            ->first();

        if ($existingActive !== null) {
            $currentStoreName = $existingActive->localStore?->name ?? 'another store';
            throw ValidationException::withMessages([
                'partner' => "This delivery partner is already actively linked to {$currentStoreName}. Unlink them from that store first.",
            ]);
        }

        return LocalStoreDeliveryPartner::create([
            'local_store_id' => $lockedStore->id,
            'delivery_partner_id' => $lockedPartner->id,
            'is_active' => true,
            'linked_by' => $actor->id,
            'linked_at' => now(),
        ]);
    }

    /**
     * @param  list<int>  $serviceAreaIds
     *
     * @throws ValidationException
     */
    private function syncCoverageInternal(User $actor, DeliveryPartner $locked, array $serviceAreaIds): void
    {
        $cleanIds = $this->normalizeServiceAreaIds($serviceAreaIds);
        $existingIds = $locked->serviceAreas()->pluck('service_areas.id')->map(static fn ($id): int => (int) $id)->all();
        $newlyAddedIds = array_values(array_diff($cleanIds, $existingIds));

        $this->assertActiveServiceAreas($newlyAddedIds);

        $pivotData = [];
        foreach ($cleanIds as $saId) {
            $pivotData[$saId] = ['assigned_by' => $actor->id];
        }
        $locked->serviceAreas()->sync($pivotData);
    }

    /**
     * @param  list<int>  $serviceAreaIds
     *
     * @throws ValidationException
     */
    private function assertActiveServiceAreas(array $serviceAreaIds): void
    {
        if ($serviceAreaIds === []) {
            return;
        }

        $serviceableCount = ServiceArea::query()
            ->whereIn('service_areas.id', $serviceAreaIds)
            ->serviceable()
            ->count();

        if ($serviceableCount !== count($serviceAreaIds)) {
            throw ValidationException::withMessages([
                'service_area_ids' => 'One or more selected service areas are inactive or belong to an inactive city/area.',
            ]);
        }
    }

    /**
     * @param  list<int|string>  $ids
     * @return list<int>
     */
    private function normalizeServiceAreaIds(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
    }

    /**
     * @throws ValidationException
     */
    private function resolveVehicleType(string $value): VehicleType
    {
        $type = VehicleType::tryFrom($value);
        if ($type === null) {
            throw ValidationException::withMessages(['vehicle_type' => 'Invalid vehicle type selected.']);
        }

        return $type;
    }

    /**
     * @throws ValidationException
     */
    private function resolveAvailability(string $value): PartnerAvailabilityStatus
    {
        $status = PartnerAvailabilityStatus::tryFrom($value);
        if ($status === null) {
            throw ValidationException::withMessages(['availability_status' => 'Invalid availability status selected.']);
        }

        return $status;
    }
}
