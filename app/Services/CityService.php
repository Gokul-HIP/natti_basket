<?php

namespace App\Services;

use App\Models\City;
use App\Models\User;
use App\Support\ServiceabilityQuery;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CityService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Create a new operational city.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function create(User $actor, string $name, bool $isActive = true): City
    {
        Gate::forUser($actor)->authorize('create', City::class);

        $normalized = $this->normalizeName($name);
        $this->assertUniqueName($normalized);

        $city = City::create([
            'name' => $normalized,
            'is_active' => $isActive,
        ]);

        $this->auditLogger->log(
            action: 'city.created',
            subject: $city,
            targetLabel: $city->name,
            newState: [
                'name' => $city->name,
                'is_active' => $city->is_active,
            ],
        );

        return $city;
    }

    /**
     * Update an existing city name.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function update(User $actor, City $city, string $name): City
    {
        Gate::forUser($actor)->authorize('update', $city);

        $normalized = $this->normalizeName($name);
        $this->assertUniqueName($normalized, $city->id);

        $previous = [
            'name' => $city->name,
        ];

        $city->update(['name' => $normalized]);
        $updated = $city->fresh();

        $this->auditLogger->log(
            action: 'city.updated',
            subject: $updated,
            targetLabel: $updated->name,
            previousState: $previous,
            newState: ['name' => $updated->name],
        );

        return $updated;
    }

    /**
     * Compute downstream impact counts before deactivating a city.
     *
     * @return array{affected_areas_count: int, affected_service_areas_count: int, affected_customer_addresses_count: int}
     */
    public function deactivationImpact(City $city): array
    {
        $areaCount = $city->areas()->count();
        $serviceAreaIds = $city->serviceAreas()
            ->pluck('service_areas.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        return [
            'affected_areas_count' => $areaCount,
            'affected_service_areas_count' => count($serviceAreaIds),
            'affected_customer_addresses_count' => ServiceabilityQuery::countLinkedCustomerAddresses($serviceAreaIds),
        ];
    }

    /**
     * Activate a city without modifying child areas or service areas.
     *
     * @throws AuthorizationException
     */
    public function activate(User $actor, City $city): City
    {
        Gate::forUser($actor)->authorize('activate', $city);

        $previousActive = $city->is_active;
        $city->update(['is_active' => true]);
        $updated = $city->fresh();

        $this->auditLogger->log(
            action: 'city.activated',
            subject: $updated,
            targetLabel: $updated->name,
            previousState: ['is_active' => $previousActive],
            newState: ['is_active' => true],
        );

        return $updated;
    }

    /**
     * Deactivate a city and record impacted downstream areas, service areas, and customer addresses.
     *
     * @throws AuthorizationException
     */
    public function deactivate(User $actor, City $city, ?string $reason = null): City
    {
        Gate::forUser($actor)->authorize('deactivate', $city);

        $previousActive = $city->is_active;

        [$updated, $impact] = DB::transaction(function () use ($city): array {
            $locked = City::query()->lockForUpdate()->findOrFail($city->id);
            $impact = $this->deactivationImpact($locked);

            $locked->update(['is_active' => false]);

            return [$locked->fresh(), $impact];
        });

        $cleanReason = trim((string) ($reason ?? '')) ?: null;

        $this->auditLogger->log(
            action: 'city.deactivated',
            subject: $updated,
            targetLabel: $updated->name,
            previousState: ['is_active' => $previousActive],
            newState: [
                'is_active' => false,
                ...$impact,
            ],
            reason: $cleanReason,
        );

        return $updated;
    }

    private function normalizeName(string $name): string
    {
        return (string) preg_replace('/\s+/', ' ', trim($name));
    }

    private function assertUniqueName(string $name, ?int $ignoreId = null): void
    {
        $exists = City::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'name' => "City '{$name}' already exists.",
            ]);
        }
    }
}
