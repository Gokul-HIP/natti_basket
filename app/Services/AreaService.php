<?php

namespace App\Services;

use App\Models\Area;
use App\Models\City;
use App\Models\User;
use App\Support\ServiceabilityQuery;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AreaService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Create a new area within a city.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function create(User $actor, City $city, string $name, ?string $nameKn = null, bool $isActive = true): Area
    {
        Gate::forUser($actor)->authorize('create', Area::class);

        $normalized = $this->normalizeText($name);
        $normalizedKn = ($nameKn !== null && trim($nameKn) !== '') ? trim($nameKn) : null;

        $this->assertUniqueInCity($city->id, $normalized);

        $area = Area::create([
            'city_id' => $city->id,
            'name' => $normalized,
            'name_kn' => $normalizedKn,
            'is_active' => $isActive,
        ]);

        $this->auditLogger->log(
            action: 'area.created',
            subject: $area,
            targetLabel: "{$city->name} — {$area->name}",
            newState: [
                'city_id' => $city->id,
                'name' => $area->name,
                'name_kn' => $area->name_kn,
                'is_active' => $area->is_active,
            ],
        );

        return $area->load('city');
    }

    /**
     * Update an existing area's city, English name, or Kannada name.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function update(User $actor, Area $area, City $city, string $name, ?string $nameKn = null): Area
    {
        Gate::forUser($actor)->authorize('update', $area);

        $normalized = $this->normalizeText($name);
        $normalizedKn = ($nameKn !== null && trim($nameKn) !== '') ? trim($nameKn) : null;

        $this->assertUniqueInCity($city->id, $normalized, $area->id);

        $previous = [
            'city_id' => $area->city_id,
            'name' => $area->name,
            'name_kn' => $area->name_kn,
        ];

        $area->update([
            'city_id' => $city->id,
            'name' => $normalized,
            'name_kn' => $normalizedKn,
        ]);

        $updated = $area->fresh('city');

        $this->auditLogger->log(
            action: 'area.updated',
            subject: $updated,
            targetLabel: "{$updated->city?->name} — {$updated->name}",
            previousState: $previous,
            newState: [
                'city_id' => $updated->city_id,
                'name' => $updated->name,
                'name_kn' => $updated->name_kn,
            ],
        );

        return $updated;
    }

    /**
     * Compute downstream impact counts before deactivating an area.
     *
     * @return array{affected_service_areas_count: int, affected_customer_addresses_count: int}
     */
    public function deactivationImpact(Area $area): array
    {
        $serviceAreaIds = $area->serviceAreas()
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        return [
            'affected_service_areas_count' => count($serviceAreaIds),
            'affected_customer_addresses_count' => ServiceabilityQuery::countLinkedCustomerAddresses($serviceAreaIds),
        ];
    }

    /**
     * Activate an area without altering parent city or child service areas.
     *
     * @throws AuthorizationException
     */
    public function activate(User $actor, Area $area): Area
    {
        Gate::forUser($actor)->authorize('activate', $area);

        $previousActive = $area->is_active;
        $area->update(['is_active' => true]);
        $updated = $area->fresh('city');

        $this->auditLogger->log(
            action: 'area.activated',
            subject: $updated,
            targetLabel: "{$updated->city?->name} — {$updated->name}",
            previousState: ['is_active' => $previousActive],
            newState: ['is_active' => true],
        );

        return $updated;
    }

    /**
     * Deactivate an area and record downstream service area and customer address counts.
     *
     * @throws AuthorizationException
     */
    public function deactivate(User $actor, Area $area, ?string $reason = null): Area
    {
        Gate::forUser($actor)->authorize('deactivate', $area);

        $previousActive = $area->is_active;

        [$updated, $impact] = DB::transaction(function () use ($area): array {
            $locked = Area::query()->lockForUpdate()->findOrFail($area->id);
            $impact = $this->deactivationImpact($locked);

            $locked->update(['is_active' => false]);

            return [$locked->fresh('city'), $impact];
        });

        $cleanReason = trim((string) ($reason ?? '')) ?: null;

        $this->auditLogger->log(
            action: 'area.deactivated',
            subject: $updated,
            targetLabel: "{$updated->city?->name} — {$updated->name}",
            previousState: ['is_active' => $previousActive],
            newState: [
                'is_active' => false,
                ...$impact,
            ],
            reason: $cleanReason,
        );

        return $updated;
    }

    private function normalizeText(string $value): string
    {
        return (string) preg_replace('/\s+/', ' ', trim($value));
    }

    private function assertUniqueInCity(int $cityId, string $name, ?int $ignoreId = null): void
    {
        $exists = Area::query()
            ->where('city_id', $cityId)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'name' => "Area '{$name}' already exists in this city.",
            ]);
        }
    }
}
