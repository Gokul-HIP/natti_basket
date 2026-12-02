<?php

namespace App\Services;

use App\Enums\AddressType;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CustomerAddressService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Add a new address for a customer profile, enforcing the single-default-address rule.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     */
    public function addAddress(User $actor, CustomerProfile $profile, array $data): CustomerAddress
    {
        Gate::forUser($actor)->authorize('manageAddresses', $profile);

        $address = DB::transaction(function () use ($profile, $data): CustomerAddress {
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
                'city_id' => $data['city_id'] ?? null,
                'area_id' => $data['area_id'] ?? null,
                'pincode_id' => $data['pincode_id'] ?? null,
                'city' => trim((string) $data['city']),
                'area' => ($data['area'] ?? null) ?: null,
                'pincode' => trim((string) $data['pincode']),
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
                'city' => $address->city,
                'pincode' => $address->pincode,
                'is_default' => $address->is_default,
            ],
        );

        return $address;
    }

    /**
     * Update an existing customer address and enforce ownership and single-default guarantees.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     */
    public function updateAddress(User $actor, CustomerAddress $address, array $data): CustomerAddress
    {
        Gate::forUser($actor)->authorize('update', $address);

        $updated = DB::transaction(function () use ($address, $data): CustomerAddress {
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

            $address->update([
                'address_type' => $data['address_type'] ?? $address->address_type?->value,
                'address_label' => ($data['address_label'] ?? null) ?: null,
                'recipient_name' => trim((string) $data['recipient_name']),
                'recipient_mobile' => trim((string) $data['recipient_mobile']),
                'alternate_mobile' => ($data['alternate_mobile'] ?? null) ?: null,
                'address_line_1' => trim((string) $data['address_line_1']),
                'address_line_2' => ($data['address_line_2'] ?? null) ?: null,
                'landmark' => ($data['landmark'] ?? null) ?: null,
                'city_id' => $data['city_id'] ?? $address->city_id,
                'area_id' => $data['area_id'] ?? $address->area_id,
                'pincode_id' => $data['pincode_id'] ?? $address->pincode_id,
                'city' => trim((string) $data['city']),
                'area' => ($data['area'] ?? null) ?: null,
                'pincode' => trim((string) $data['pincode']),
                'delivery_instructions' => ($data['delivery_instructions'] ?? null) ?: null,
                'is_default' => $shouldBeDefault,
                'is_active' => $isActive,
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
                'city' => $updated->city,
                'pincode' => $updated->pincode,
                'is_default' => $updated->is_default,
                'is_active' => $updated->is_active,
            ],
        );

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
}
