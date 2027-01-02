<?php

namespace App\Services;

use App\Enums\AddressType;
use App\Enums\ServiceAreaMatchType;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\ServiceArea;
use App\Models\User;
use App\Support\ServiceabilityQuery;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CustomerAddressService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Add a new address for a customer profile, enforcing the single-default-address rule
     * and validating any linked serviceable City -> Area -> Service Area relationship.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException|ValidationException
     */
    public function addAddress(User $actor, CustomerProfile $profile, array $data): CustomerAddress
    {
        Gate::forUser($actor)->authorize('manageAddresses', $profile);

        $serviceArea = null;
        if (! empty($data['service_area_id'])) {
            $serviceArea = $this->resolveValidatedServiceArea(
                actor: $actor,
                serviceAreaId: (int) $data['service_area_id'],
                cityId: $data['city_id'] ?? null,
                areaId: $data['area_id'] ?? null,
            );
        }

        $address = DB::transaction(function () use ($actor, $profile, $data, $serviceArea): CustomerAddress {
            $activeAddresses = CustomerAddress::query()
                ->where('customer_profile_id', $profile->id)
                ->lockForUpdate()
                ->get();

            $isActive = (bool) ($data['is_active'] ?? true);
            $hasActiveDefault = $activeAddresses->contains(
                static fn (CustomerAddress $item): bool => $item->is_default && $item->is_active,
            );

            $wantsDefault = (bool) ($data['is_default'] ?? false);
            $shouldBeDefault = $isActive && ($wantsDefault || ! $hasActiveDefault);

            if ($shouldBeDefault) {
                CustomerAddress::query()
                    ->where('customer_profile_id', $profile->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            $cityId = $serviceArea?->area?->city_id ?? ($data['city_id'] ?? null);
            $areaId = $serviceArea?->area_id ?? ($data['area_id'] ?? null);
            $citySnapshot = $serviceArea?->area?->city?->name ?? trim((string) ($data['city'] ?? ''));
            $areaSnapshot = $serviceArea?->area?->name ?? (($data['area'] ?? null) ?: null);
            $pincodeSnapshot = $serviceArea?->pincode ?? trim((string) ($data['pincode'] ?? ''));

            return CustomerAddress::create([
                'customer_profile_id' => $profile->id,
                'address_type' => $data['address_type'] ?? AddressType::Home->value,
                'address_label' => ($data['address_label'] ?? null) ?: null,
                'recipient_name' => trim((string) $data['recipient_name']),
                'recipient_mobile' => trim((string) $data['recipient_mobile']),
                'alternate_mobile' => ($data['alternate_mobile'] ?? null) ?: null,
                'address_line_1' => trim((string) $data['address_line_1']),
                'address_line_2' => ($data['address_line_2'] ?? null) ?: null,
                'landmark' => ($data['landmark'] ?? null) ?: null,
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'location_source' => $data['location_source'] ?? null,
                'location_set_at' => $data['location_set_at'] ?? null,
                'city_id' => $cityId,
                'area_id' => $areaId,
                'pincode_id' => null,
                'service_area_id' => $serviceArea?->id,
                'service_area_match_type' => $serviceArea
                    ? ($data['service_area_match_type'] ?? ServiceAreaMatchType::StaffSelected->value)
                    : null,
                'service_area_linked_by' => $serviceArea && ! $actor->isCustomer() ? $actor->id : null,
                'service_area_linked_at' => $serviceArea ? now() : null,
                'city' => $citySnapshot,
                'area' => $areaSnapshot,
                'pincode' => $pincodeSnapshot,
                'delivery_instructions' => ($data['delivery_instructions'] ?? null) ?: null,
                'is_default' => $shouldBeDefault,
                'is_active' => $isActive,
            ]);
        });

        $this->auditLogger->log(
            action: 'customer.address_created',
            subject: $address,
            targetLabel: "{$profile->customer_code} — {$address->displayLabel()}",
            newState: [
                'city_id' => $address->city_id,
                'area_id' => $address->area_id,
                'service_area_id' => $address->service_area_id,
                'city' => $address->city,
                'area' => $address->area,
                'pincode' => $address->pincode,
                'is_default' => $address->is_default,
            ],
        );

        if ($address->service_area_id !== null) {
            $this->auditLogger->log(
                action: 'customer.address_service_area_linked',
                subject: $address,
                targetLabel: "{$profile->customer_code} — {$address->displayLabel()}",
                newState: [
                    'service_area_id' => $address->service_area_id,
                    'city_id' => $address->city_id,
                    'area_id' => $address->area_id,
                    'pincode' => $address->pincode,
                    'match_type' => $address->service_area_match_type?->value,
                ],
            );
        }

        return $address;
    }

    /**
     * Update an existing customer address and enforce ownership, single-default, and service-area rules.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException|ValidationException
     */
    public function updateAddress(User $actor, CustomerAddress $address, array $data): CustomerAddress
    {
        Gate::forUser($actor)->authorize('update', $address);

        $previousServiceAreaId = $address->service_area_id;
        $hasRequestedServiceArea = array_key_exists('service_area_id', $data) && ! empty($data['service_area_id']);

        $resolvedServiceArea = null;
        $linkingChanged = false;

        if ($hasRequestedServiceArea) {
            $requestedId = (int) $data['service_area_id'];
            $linkingChanged = $previousServiceAreaId === null || $requestedId !== $previousServiceAreaId;

            if ($linkingChanged && ! $actor->isCustomer()) {
                Gate::forUser($actor)->authorize('linkServiceArea', $address);
            }

            $resolvedServiceArea = $this->resolveValidatedServiceArea(
                actor: $actor,
                serviceAreaId: $requestedId,
                cityId: $data['city_id'] ?? null,
                areaId: $data['area_id'] ?? null,
                requireLinkPermission: $linkingChanged,
            );
        } else {
            // Updating non-location fields only (e.g., legacy unlinked or inactive-linked addresses).
            // Reject attempts to overwrite snapshot location text without selecting an active ServiceArea.
            if ($this->hasLocationTextChange($address, $data)) {
                throw ValidationException::withMessages([
                    'service_area_id' => 'Select an active City, Area, and Pincode service area to change an address location.',
                ]);
            }
        }

        $updated = DB::transaction(function () use ($actor, $address, $data, $resolvedServiceArea, $linkingChanged): CustomerAddress {
            CustomerAddress::query()
                ->where('customer_profile_id', $address->customer_profile_id)
                ->lockForUpdate()
                ->get();

            $wasDefault = $address->is_default;
            $isActive = (bool) ($data['is_active'] ?? $address->is_active);
            $wantsDefault = array_key_exists('is_default', $data)
                ? (bool) $data['is_default']
                : $address->is_default;

            $shouldBeDefault = $isActive && $wantsDefault;

            if ($shouldBeDefault) {
                CustomerAddress::query()
                    ->where('customer_profile_id', $address->customer_profile_id)
                    ->where('id', '!=', $address->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            $locationAttributes = $resolvedServiceArea ? [
                'city_id' => $resolvedServiceArea->area->city_id,
                'area_id' => $resolvedServiceArea->area_id,
                'pincode_id' => null,
                'service_area_id' => $resolvedServiceArea->id,
                'city' => $resolvedServiceArea->area->city->name,
                'area' => $resolvedServiceArea->area->name,
                'pincode' => $resolvedServiceArea->pincode,
                ...(
                    $linkingChanged
                        ? [
                            'service_area_match_type' => $data['service_area_match_type'] ?? ServiceAreaMatchType::StaffSelected->value,
                            'service_area_linked_by' => ! $actor->isCustomer() ? $actor->id : $address->service_area_linked_by,
                            'service_area_linked_at' => now(),
                        ]
                        : []
                ),
            ] : [];

            $pinAttributes = (
                array_key_exists('latitude', $data)
                || array_key_exists('longitude', $data)
                || array_key_exists('location_source', $data)
                || array_key_exists('location_set_at', $data)
            ) ? [
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'location_source' => $data['location_source'] ?? null,
                'location_set_at' => $data['location_set_at'] ?? null,
            ] : [];

            $address->update([
                'address_type' => $data['address_type'] ?? $address->address_type?->value,
                'address_label' => ($data['address_label'] ?? null) ?: null,
                'recipient_name' => trim((string) $data['recipient_name']),
                'recipient_mobile' => trim((string) $data['recipient_mobile']),
                'alternate_mobile' => ($data['alternate_mobile'] ?? null) ?: null,
                'address_line_1' => trim((string) $data['address_line_1']),
                'address_line_2' => ($data['address_line_2'] ?? null) ?: null,
                'landmark' => ($data['landmark'] ?? null) ?: null,
                'delivery_instructions' => ($data['delivery_instructions'] ?? null) ?: null,
                'is_default' => $shouldBeDefault,
                'is_active' => $isActive,
                ...$pinAttributes,
                ...$locationAttributes,
            ]);

            if ($wasDefault && ! $shouldBeDefault) {
                $this->promoteFallbackDefault($address->customer_profile_id, $address->id);
            }

            return $address->fresh();
        });

        $this->auditLogger->log(
            action: 'customer.address_updated',
            subject: $updated,
            targetLabel: "{$updated->customerProfile?->customer_code} — {$updated->displayLabel()}",
            newState: [
                'city_id' => $updated->city_id,
                'area_id' => $updated->area_id,
                'service_area_id' => $updated->service_area_id,
                'city' => $updated->city,
                'area' => $updated->area,
                'pincode' => $updated->pincode,
                'is_default' => $updated->is_default,
                'is_active' => $updated->is_active,
            ],
        );

        if ($linkingChanged && $updated->service_area_id !== null) {
            $this->auditLogger->log(
                action: $previousServiceAreaId === null
                    ? 'customer.address_service_area_linked'
                    : 'customer.address_service_area_relinked',
                subject: $updated,
                targetLabel: "{$updated->customerProfile?->customer_code} — {$updated->displayLabel()}",
                previousState: [
                    'service_area_id' => $previousServiceAreaId,
                ],
                newState: [
                    'service_area_id' => $updated->service_area_id,
                    'city_id' => $updated->city_id,
                    'area_id' => $updated->area_id,
                    'pincode' => $updated->pincode,
                    'match_type' => $updated->service_area_match_type?->value,
                ],
            );
        }

        return $updated;
    }

    /**
     * Mark the specified address as the sole active default address for its customer.
     *
     * @throws AuthorizationException
     */
    public function setDefault(User $actor, CustomerAddress $address): CustomerAddress
    {
        Gate::forUser($actor)->authorize('update', $address);

        $updated = DB::transaction(function () use ($address): CustomerAddress {
            CustomerAddress::query()
                ->where('customer_profile_id', $address->customer_profile_id)
                ->lockForUpdate()
                ->get();

            CustomerAddress::query()
                ->where('customer_profile_id', $address->customer_profile_id)
                ->where('id', '!=', $address->id)
                ->where('is_default', true)
                ->update(['is_default' => false]);

            $address->update([
                'is_default' => true,
                'is_active' => true,
            ]);

            return $address->fresh();
        });

        $this->auditLogger->log(
            action: 'customer.address_default_changed',
            subject: $updated,
            targetLabel: "{$updated->customerProfile?->customer_code} — {$updated->displayLabel()}",
        );

        return $updated;
    }

    /**
     * Activate or deactivate an address, promoting another active address if default was deactivated.
     *
     * @throws AuthorizationException
     */
    public function setActive(User $actor, CustomerAddress $address, bool $active): CustomerAddress
    {
        Gate::forUser($actor)->authorize('update', $address);

        $updated = DB::transaction(function () use ($address, $active): CustomerAddress {
            CustomerAddress::query()
                ->where('customer_profile_id', $address->customer_profile_id)
                ->lockForUpdate()
                ->get();

            $wasDefault = $address->is_default;

            $address->update([
                'is_active' => $active,
                'is_default' => $active ? $address->is_default : false,
            ]);

            if (! $active && $wasDefault) {
                $this->promoteFallbackDefault($address->customer_profile_id, $address->id);
            }

            return $address->fresh();
        });

        $this->auditLogger->log(
            action: $active ? 'customer.address_activated' : 'customer.address_deactivated',
            subject: $updated,
            targetLabel: "{$updated->customerProfile?->customer_code} — {$updated->displayLabel()}",
        );

        return $updated;
    }

    /**
     * Soft-delete a customer address safely and promote a fallback default if needed.
     *
     * @throws AuthorizationException
     */
    public function deleteAddress(User $actor, CustomerAddress $address): void
    {
        Gate::forUser($actor)->authorize('delete', $address);

        $profileCode = $address->customerProfile?->customer_code;
        $label = $address->displayLabel();

        DB::transaction(function () use ($address): void {
            CustomerAddress::query()
                ->where('customer_profile_id', $address->customer_profile_id)
                ->lockForUpdate()
                ->get();

            $wasDefault = $address->is_default;
            $profileId = $address->customer_profile_id;
            $addressId = $address->id;

            $address->update(['is_default' => false]);
            $address->delete();

            if ($wasDefault) {
                $this->promoteFallbackDefault($profileId, $addressId);
            }
        });

        $this->auditLogger->log(
            action: 'customer.address_deleted',
            targetLabel: "{$profileCode} — {$label}",
        );
    }

    private function promoteFallbackDefault(int $customerProfileId, int $excludeAddressId): void
    {
        $fallback = CustomerAddress::query()
            ->where('customer_profile_id', $customerProfileId)
            ->where('id', '!=', $excludeAddressId)
            ->where('is_active', true)
            ->latest('id')
            ->first();

        if ($fallback) {
            $fallback->update(['is_default' => true]);
        }
    }

    /**
     * Validate that a selected service area is serviceable via the shared query
     * and matches any submitted parent City and Area IDs.
     *
     * @throws AuthorizationException|ValidationException
     */
    private function resolveValidatedServiceArea(
        User $actor,
        int $serviceAreaId,
        mixed $cityId = null,
        mixed $areaId = null,
        bool $requireLinkPermission = true,
    ): ServiceArea {
        if ($requireLinkPermission && ! $actor->isCustomer() && ! $actor->can('service-areas.link-customer-address')) {
            throw new AuthorizationException('You are not authorized to link customer addresses to service areas.');
        }

        $serviceArea = ServiceabilityQuery::applyServiceableFilter(
            ServiceArea::query()->with(['area.city']),
        )->find($serviceAreaId);

        if (! $serviceArea || ! $serviceArea->area || ! $serviceArea->area->city) {
            throw ValidationException::withMessages([
                'service_area_id' => 'Selected service area is inactive or unavailable. Please select an active City, Area, and Pincode.',
            ]);
        }

        if ($areaId !== null && (int) $areaId !== (int) $serviceArea->area_id) {
            throw ValidationException::withMessages([
                'area_id' => 'Selected pincode does not belong to the chosen area.',
            ]);
        }

        if ($cityId !== null && (int) $cityId !== (int) $serviceArea->area->city_id) {
            throw ValidationException::withMessages([
                'city_id' => 'Selected area and pincode do not belong to the chosen city.',
            ]);
        }

        return $serviceArea;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function hasLocationTextChange(CustomerAddress $address, array $data): bool
    {
        if (array_key_exists('city', $data) && trim((string) $data['city']) !== (string) $address->city) {
            return true;
        }

        if (array_key_exists('area', $data) && (($data['area'] ?? null) ?: null) !== $address->area) {
            return true;
        }

        if (array_key_exists('pincode', $data) && trim((string) $data['pincode']) !== (string) $address->pincode) {
            return true;
        }

        return false;
    }
}
