<?php

namespace App\Services;

use App\Models\Area;
use App\Models\ServiceArea;
use App\Models\User;
use App\Support\ServiceabilityQuery;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ServiceAreaService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Create a new serviceable pincode mapping under an area.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException|ValidationException
     */
    public function create(User $actor, Area $area, array $data): ServiceArea
    {
        Gate::forUser($actor)->authorize('create', ServiceArea::class);

        $pincode = $this->validatePincode((string) ($data['pincode'] ?? ''));
        $chargePaise = $this->normalizeDeliveryCharge($data['delivery_charge_paise'] ?? null);
        $dailyCapacity = $this->normalizeDailyCapacity($data['daily_capacity'] ?? null);
        $isActive = (bool) ($data['is_active'] ?? true);

        $this->assertUniqueAreaPincode($area->id, $pincode);

        $serviceArea = ServiceArea::create([
            'area_id' => $area->id,
            'pincode' => $pincode,
            'delivery_charge_paise' => $chargePaise,
            'daily_capacity' => $dailyCapacity,
            'is_active' => $isActive,
        ]);

        $serviceArea->load('area.city');

        $this->auditLogger->log(
            action: 'service_area.created',
            subject: $serviceArea,
            targetLabel: "{$serviceArea->area?->city?->name} — {$serviceArea->area?->name} ({$serviceArea->pincode})",
            newState: [
                'area_id' => $serviceArea->area_id,
                'pincode' => $serviceArea->pincode,
                'delivery_charge_paise' => $serviceArea->delivery_charge_paise,
                'daily_capacity' => $serviceArea->daily_capacity,
                'is_active' => $serviceArea->is_active,
            ],
        );

        return $serviceArea;
    }

    /**
     * Update an existing service area, recording audit entries for general, charge, and capacity changes.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException|ValidationException
     */
    public function update(User $actor, ServiceArea $serviceArea, Area $area, array $data): ServiceArea
    {
        Gate::forUser($actor)->authorize('update', $serviceArea);

        $pincode = $this->validatePincode((string) ($data['pincode'] ?? ''));
        $chargePaise = $this->normalizeDeliveryCharge($data['delivery_charge_paise'] ?? null);
        $dailyCapacity = $this->normalizeDailyCapacity($data['daily_capacity'] ?? null);

        $this->assertUniqueAreaPincode($area->id, $pincode, $serviceArea->id);

        $previous = [
            'area_id' => $serviceArea->area_id,
            'pincode' => $serviceArea->pincode,
            'delivery_charge_paise' => $serviceArea->delivery_charge_paise,
            'daily_capacity' => $serviceArea->daily_capacity,
        ];

        $serviceArea->update([
            'area_id' => $area->id,
            'pincode' => $pincode,
            'delivery_charge_paise' => $chargePaise,
            'daily_capacity' => $dailyCapacity,
        ]);

        $updated = $serviceArea->fresh('area.city');
        $targetLabel = "{$updated->area?->city?->name} — {$updated->area?->name} ({$updated->pincode})";

        $this->auditLogger->log(
            action: 'service_area.updated',
            subject: $updated,
            targetLabel: $targetLabel,
            previousState: $previous,
            newState: [
                'area_id' => $updated->area_id,
                'pincode' => $updated->pincode,
                'delivery_charge_paise' => $updated->delivery_charge_paise,
                'daily_capacity' => $updated->daily_capacity,
            ],
        );

        if ($previous['delivery_charge_paise'] !== $updated->delivery_charge_paise) {
            $this->auditLogger->log(
                action: 'service_area.delivery_charge_changed',
                subject: $updated,
                targetLabel: $targetLabel,
                previousState: ['delivery_charge_paise' => $previous['delivery_charge_paise']],
                newState: ['delivery_charge_paise' => $updated->delivery_charge_paise],
            );
        }

        if ($previous['daily_capacity'] !== $updated->daily_capacity) {
            $this->auditLogger->log(
                action: 'service_area.capacity_changed',
                subject: $updated,
                targetLabel: $targetLabel,
                previousState: ['daily_capacity' => $previous['daily_capacity']],
                newState: ['daily_capacity' => $updated->daily_capacity],
            );
        }

        return $updated;
    }

    /**
     * Count customer addresses currently linked to this service area.
     *
     * @return array{affected_customer_addresses_count: int}
     */
    public function deactivationImpact(ServiceArea $serviceArea): array
    {
        return [
            'affected_customer_addresses_count' => ServiceabilityQuery::countLinkedCustomerAddresses([$serviceArea->id]),
        ];
    }

    /**
     * Activate a service area.
     *
     * @throws AuthorizationException
     */
    public function activate(User $actor, ServiceArea $serviceArea): ServiceArea
    {
        Gate::forUser($actor)->authorize('activate', $serviceArea);

        $previousActive = $serviceArea->is_active;
        $serviceArea->update(['is_active' => true]);
        $updated = $serviceArea->fresh('area.city');

        $this->auditLogger->log(
            action: 'service_area.activated',
            subject: $updated,
            targetLabel: "{$updated->area?->city?->name} — {$updated->area?->name} ({$updated->pincode})",
            previousState: ['is_active' => $previousActive],
            newState: ['is_active' => true],
        );

        return $updated;
    }

    /**
     * Deactivate a service area after impact review, preserving any linked addresses while marking them unserviceable.
     *
     * @throws AuthorizationException
     */
    public function deactivate(User $actor, ServiceArea $serviceArea, ?string $reason = null): ServiceArea
    {
        Gate::forUser($actor)->authorize('deactivate', $serviceArea);

        $previousActive = $serviceArea->is_active;

        [$updated, $impact] = DB::transaction(function () use ($serviceArea): array {
            $locked = ServiceArea::query()->lockForUpdate()->findOrFail($serviceArea->id);
            $impact = $this->deactivationImpact($locked);

            $locked->update(['is_active' => false]);

            return [$locked->fresh('area.city'), $impact];
        });

        $cleanReason = trim((string) ($reason ?? '')) ?: null;

        $this->auditLogger->log(
            action: 'service_area.deactivated',
            subject: $updated,
            targetLabel: "{$updated->area?->city?->name} — {$updated->area?->name} ({$updated->pincode})",
            previousState: ['is_active' => $previousActive],
            newState: [
                'is_active' => false,
                ...$impact,
            ],
            reason: $cleanReason,
        );

        return $updated;
    }

    private function validatePincode(string $rawPincode): string
    {
        $pincode = trim($rawPincode);

        if (preg_match(ServiceabilityQuery::PINCODE_REGEX, $pincode) !== 1) {
            throw ValidationException::withMessages([
                'pincode' => 'Pincode must be a 6-digit string not beginning with 0.',
            ]);
        }

        return $pincode;
    }

    private function normalizeDeliveryCharge(mixed $raw): ?int
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        $value = (int) $raw;

        if ($value < 0) {
            throw ValidationException::withMessages([
                'delivery_charge_paise' => 'Delivery charge cannot be negative.',
            ]);
        }

        return $value;
    }

    private function normalizeDailyCapacity(mixed $raw): ?int
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        $value = (int) $raw;

        if ($value === 0) {
            throw ValidationException::withMessages([
                'daily_capacity' => 'Daily capacity cannot be zero. Leave blank for unlimited capacity or enter at least 1.',
            ]);
        }

        if ($value < 1) {
            throw ValidationException::withMessages([
                'daily_capacity' => 'Daily capacity must be at least 1 when configured.',
            ]);
        }

        return $value;
    }

    private function assertUniqueAreaPincode(int $areaId, string $pincode, ?int $ignoreId = null): void
    {
        $exists = ServiceArea::query()
            ->where('area_id', $areaId)
            ->where('pincode', $pincode)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'pincode' => "Pincode {$pincode} is already configured for this area.",
            ]);
        }
    }
}
