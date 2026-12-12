<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\ContactChannel;
use App\Enums\CustomerRole;
use App\Enums\CustomerType;
use App\Enums\RegistrationSource;
use App\Models\CustomerAddress;
use App\Models\CustomerPreference;
use App\Models\CustomerProfile;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Customer self-service and website/API boundary service.
 * Strictly excludes internal staff notes, audit logs, and administrative fields.
 */
class CustomerPortalService
{
    public function __construct(
        private readonly CustomerManagementService $customerManagementService,
        private readonly CustomerAddressService $addressService,
        private readonly CustomerPreferenceService $preferenceService,
    ) {}

    /**
     * Self-service registration boundary for the future customer storefront/API.
     *
     * @param  array<string, mixed>  $data
     */
    public function registerFromStorefront(array $data): CustomerProfile
    {
        return DB::transaction(function () use ($data): CustomerProfile {
            $user = User::create([
                'name' => trim((string) $data['name']),
                'email' => mb_strtolower(trim((string) $data['email'])),
                'mobile_number' => trim((string) $data['mobile_number']),
                'password' => Hash::make((string) $data['password']),
                'account_status' => AccountStatus::Active,
                'password_changed_at' => now(),
                'terms_accepted_at' => $data['terms_accepted_at'] ?? now(),
                'terms_version' => $data['terms_version'] ?? config('naatibasket.terms_version', '1.0'),
            ]);

            $user->assignRole(CustomerRole::Customer->value);

            $profile = CustomerProfile::create([
                'user_id' => $user->id,
                'customer_code' => $this->customerManagementService->nextCustomerCode(),
                'customer_type' => CustomerType::Retail->value,
                'registration_source' => $data['registration_source'] ?? RegistrationSource::Website->value,
                'preferred_contact_method' => $data['preferred_contact_method'] ?? ContactChannel::Whatsapp->value,
            ]);

            CustomerPreference::create([
                'customer_profile_id' => $profile->id,
                'preferred_channel' => $profile->preferred_contact_method?->value ?? ContactChannel::Whatsapp->value,
            ]);

            return $profile->fresh(['user', 'preference']);
        });
    }

    /**
     * Retrieve customer-safe profile payload (no internal notes, no audit logs).
     *
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     */
    public function getCustomerProfilePayload(User $customer): array
    {
        $profile = $customer->customerProfile()->with(['preference', 'defaultAddress'])->firstOrFail();

        if ($profile->user_id !== $customer->id) {
            throw new AuthorizationException('Access denied.');
        }

        return [
            'customer_code' => $profile->customer_code,
            'name' => $customer->name,
            'email' => $customer->email,
            'mobile_number' => $customer->mobile_number,
            'alternate_mobile_number' => $profile->alternate_mobile_number,
            'preferred_contact_method' => $profile->preferred_contact_method?->value,
            'date_of_birth' => $profile->date_of_birth?->format('Y-m-d'),
            'preferences' => $profile->preference?->only([
                'preferred_channel',
                'order_updates_email',
                'order_updates_sms',
                'order_updates_whatsapp',
                'marketing_email_consent',
                'marketing_sms_consent',
                'marketing_whatsapp_consent',
                'default_delivery_instructions',
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     */
    public function updateOwnProfile(User $customer, array $data): CustomerProfile
    {
        $profile = $customer->customerProfile()->firstOrFail();

        return $this->customerManagementService->updateCustomer($customer, $profile, [
            'name' => $data['name'] ?? $customer->name,
            'email' => $data['email'] ?? $customer->email,
            'mobile_number' => $data['mobile_number'] ?? $customer->mobile_number,
            'alternate_mobile_number' => $data['alternate_mobile_number'] ?? $profile->alternate_mobile_number,
            'preferred_contact_method' => $data['preferred_contact_method'] ?? $profile->preferred_contact_method?->value,
            'date_of_birth' => $data['date_of_birth'] ?? $profile->date_of_birth?->format('Y-m-d'),
            // Never allow customers to escalate customer_type or registration_source
            'customer_type' => $profile->customer_type?->value,
            'registration_source' => $profile->registration_source?->value,
        ]);
    }

    /**
     * @return Collection<int, CustomerAddress>
     */
    public function listOwnAddresses(User $customer): Collection
    {
        $profile = $customer->customerProfile()->firstOrFail();

        return $profile->addresses()->orderByDesc('is_default')->latest('id')->get();
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     */
    public function addOwnAddress(User $customer, array $data): CustomerAddress
    {
        $profile = $customer->customerProfile()->firstOrFail();

        return $this->addressService->addAddress($customer, $profile, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     */
    public function updateOwnAddress(User $customer, CustomerAddress $address, array $data): CustomerAddress
    {
        return $this->addressService->updateAddress($customer, $address, $data);
    }

    /**
     * @throws AuthorizationException
     */
    public function setDefaultOwnAddress(User $customer, CustomerAddress $address): CustomerAddress
    {
        return $this->addressService->setDefault($customer, $address);
    }

    /**
     * @throws AuthorizationException
     */
    public function deleteOwnAddress(User $customer, CustomerAddress $address): void
    {
        $this->addressService->deleteAddress($customer, $address);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     */
    public function updateOwnPreferences(User $customer, array $data): CustomerPreference
    {
        $profile = $customer->customerProfile()->firstOrFail();

        return $this->preferenceService->updatePreferences($customer, $profile, $data);
    }
}
