<?php

namespace App\Services;

use App\Enums\StorePartnerAssignmentMode;
use App\Models\Area;
use App\Models\LocalStore;
use App\Models\ServiceArea;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class LocalStoreService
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
    public function create(User $actor, array $data, array $serviceAreaIds = []): LocalStore
    {
        Gate::forUser($actor)->authorize('create', LocalStore::class);

        $cityId = (int) $data['city_id'];
        $areaId = (int) $data['area_id'];
        $this->assertCityAreaConsistency($cityId, $areaId);

        $mode = $this->resolveMode($data['partner_assignment_mode'] ?? StorePartnerAssignmentMode::Manual->value);
        $cleanServiceAreaIds = $this->normalizeServiceAreaIds($serviceAreaIds);

        $store = $this->sequences->withRetry(function () use ($actor, $data, $cityId, $areaId, $mode, $cleanServiceAreaIds): LocalStore {
            return DB::transaction(function () use ($actor, $data, $cityId, $areaId, $mode, $cleanServiceAreaIds): LocalStore {
                $this->assertActiveServiceAreas($cleanServiceAreaIds);

                $storeCode = ! empty($data['store_code'])
                    ? strtoupper(trim((string) $data['store_code']))
                    : $this->sequences->nextCode('local_store_code', 'NB-STR-');

                if (LocalStore::query()->where('store_code', $storeCode)->exists()) {
                    throw ValidationException::withMessages(['store_code' => 'This Store ID is already in use.']);
                }

                $store = LocalStore::create([
                    'store_code' => $storeCode,
                    'name' => trim((string) $data['name']),
                    'contact_person' => trim((string) $data['contact_person']),
                    'mobile_number' => trim((string) $data['mobile_number']),
                    'email' => trim((string) ($data['email'] ?? '')) ?: null,
                    'address' => trim((string) $data['address']),
                    'city_id' => $cityId,
                    'area_id' => $areaId,
                    'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                    'auto_assign_enabled' => array_key_exists('auto_assign_enabled', $data) ? (bool) $data['auto_assign_enabled'] : false,
                    'partner_assignment_mode' => $mode->value,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);

                if ($cleanServiceAreaIds !== []) {
                    $pivotData = [];
                    foreach ($cleanServiceAreaIds as $saId) {
                        $pivotData[$saId] = ['assigned_by' => $actor->id];
                    }
                    $store->serviceAreas()->sync($pivotData);
                }

                return $store->load(['city', 'area', 'serviceAreas']);
            });
        });

        $this->auditLogger->log(
            action: 'local_store.created',
            subject: $store,
            targetLabel: "{$store->store_code} — {$store->name}",
            newState: [
                'city_id' => $store->city_id,
                'area_id' => $store->area_id,
                'auto_assign_enabled' => $store->auto_assign_enabled,
                'partner_assignment_mode' => $store->partner_assignment_mode?->value,
                'service_area_ids' => $cleanServiceAreaIds,
            ],
        );

        return $store;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>|null  $serviceAreaIds
     *
     * @throws ValidationException
     */
    public function update(User $actor, LocalStore $store, array $data, ?array $serviceAreaIds = null): LocalStore
    {
        Gate::forUser($actor)->authorize('update', $store);

        $cityId = (int) $data['city_id'];
        $areaId = (int) $data['area_id'];
        $this->assertCityAreaConsistency($cityId, $areaId);

        $previous = [
            'name' => $store->name,
            'city_id' => $store->city_id,
            'area_id' => $store->area_id,
            'is_active' => $store->is_active,
            'auto_assign_enabled' => $store->auto_assign_enabled,
            'partner_assignment_mode' => $store->partner_assignment_mode?->value,
        ];

        $updated = DB::transaction(function () use ($actor, $store, $data, $cityId, $areaId, $serviceAreaIds): LocalStore {
            $locked = LocalStore::query()->lockForUpdate()->findOrFail($store->id);

            $locked->update([
                'name' => trim((string) $data['name']),
                'contact_person' => trim((string) $data['contact_person']),
                'mobile_number' => trim((string) $data['mobile_number']),
                'email' => trim((string) ($data['email'] ?? '')) ?: null,
                'address' => trim((string) $data['address']),
                'city_id' => $cityId,
                'area_id' => $areaId,
                'updated_by' => $actor->id,
            ]);

            if ($serviceAreaIds !== null) {
                Gate::forUser($actor)->authorize('manageCoverage', $locked);
                $this->syncCoverageInternal($actor, $locked, $serviceAreaIds);
            }

            return $locked->fresh(['city', 'area', 'serviceAreas']);
        });

        $this->auditLogger->log(
            action: 'local_store.updated',
            subject: $updated,
            targetLabel: "{$updated->store_code} — {$updated->name}",
            previousState: $previous,
            newState: ['name' => $updated->name, 'city_id' => $updated->city_id, 'area_id' => $updated->area_id],
        );

        return $updated;
    }

    /**
     * @param  list<int>  $serviceAreaIds
     *
     * @throws ValidationException
     */
    public function syncCoverage(User $actor, LocalStore $store, array $serviceAreaIds): LocalStore
    {
        Gate::forUser($actor)->authorize('manageCoverage', $store);

        $updated = DB::transaction(function () use ($actor, $store, $serviceAreaIds): LocalStore {
            $locked = LocalStore::query()->lockForUpdate()->findOrFail($store->id);
            $this->syncCoverageInternal($actor, $locked, $serviceAreaIds);

            return $locked->fresh(['serviceAreas']);
        });

        $this->auditLogger->log(
            action: 'local_store.coverage_updated',
            subject: $updated,
            targetLabel: "{$updated->store_code} — {$updated->name}",
            newState: ['service_area_ids' => $this->normalizeServiceAreaIds($serviceAreaIds)],
        );

        return $updated;
    }

    public function toggleStatus(User $actor, LocalStore $store, ?bool $isActive = null): LocalStore
    {
        Gate::forUser($actor)->authorize('toggleStatus', $store);

        $updated = DB::transaction(function () use ($actor, $store, $isActive): LocalStore {
            $locked = LocalStore::query()->lockForUpdate()->findOrFail($store->id);
            $nextActive = $isActive ?? ! $locked->is_active;

            $locked->update([
                'is_active' => $nextActive,
                'updated_by' => $actor->id,
            ]);

            return $locked->fresh();
        });

        $this->auditLogger->log(
            action: $updated->is_active ? 'local_store.activated' : 'local_store.deactivated',
            subject: $updated,
            targetLabel: "{$updated->store_code} — {$updated->name}",
            previousState: ['is_active' => ! $updated->is_active],
            newState: ['is_active' => $updated->is_active],
        );

        return $updated;
    }

    /**
     * @throws ValidationException
     */
    public function updateAssignmentSettings(
        User $actor,
        LocalStore $store,
        bool $autoAssignEnabled,
        string $partnerAssignmentMode,
    ): LocalStore {
        Gate::forUser($actor)->authorize('manageAssignmentSettings', $store);

        $mode = $this->resolveMode($partnerAssignmentMode);
        $previous = [
            'auto_assign_enabled' => $store->auto_assign_enabled,
            'partner_assignment_mode' => $store->partner_assignment_mode?->value,
        ];

        $updated = DB::transaction(function () use ($actor, $store, $autoAssignEnabled, $mode): LocalStore {
            $locked = LocalStore::query()->lockForUpdate()->findOrFail($store->id);
            $locked->update([
                'auto_assign_enabled' => $autoAssignEnabled,
                'partner_assignment_mode' => $mode->value,
                'updated_by' => $actor->id,
            ]);

            return $locked->fresh();
        });

        $this->auditLogger->log(
            action: 'local_store.assignment_settings_updated',
            subject: $updated,
            targetLabel: "{$updated->store_code} — {$updated->name}",
            previousState: $previous,
            newState: ['auto_assign_enabled' => $updated->auto_assign_enabled, 'partner_assignment_mode' => $updated->partner_assignment_mode?->value],
        );

        return $updated;
    }

    /**
     * @param  list<int>  $serviceAreaIds
     *
     * @throws ValidationException
     */
    private function syncCoverageInternal(User $actor, LocalStore $locked, array $serviceAreaIds): void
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
     * @throws ValidationException
     */
    private function assertCityAreaConsistency(int $cityId, int $areaId): void
    {
        $matches = Area::query()
            ->whereKey($areaId)
            ->where('city_id', $cityId)
            ->exists();

        if (! $matches) {
            throw ValidationException::withMessages([
                'area_id' => 'The selected area does not belong to the selected city.',
            ]);
        }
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
    private function resolveMode(string $value): StorePartnerAssignmentMode
    {
        $mode = StorePartnerAssignmentMode::tryFrom($value);
        if ($mode === null) {
            throw ValidationException::withMessages(['partner_assignment_mode' => 'Invalid partner assignment mode.']);
        }

        return $mode;
    }
}
