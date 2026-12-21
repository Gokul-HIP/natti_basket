<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\ContactChannel;
use App\Enums\CustomerRole;
use App\Enums\CustomerType;
use App\Enums\RegistrationSource;
use App\Models\CustomerPreference;
use App\Models\CustomerProfile;
use App\Models\User;
use App\Notifications\CustomerAccountActivationNotification;
use App\Services\Auth\MobileNumberNormalizer;
use App\Services\Auth\UserMobileDirectory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class CustomerManagementService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly CustomerAddressService $addressService,
        private readonly CodeSequenceService $sequences,
        private readonly UserMobileDirectory $mobileDirectory,
        private readonly MobileNumberNormalizer $mobileNormalizer,
    ) {}

    /**
     * Create a customer account on the shared users table along with profile, preferences,
     * optional initial address, Customer role assignment, and secure activation workflow.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $initialAddress
     * @return array{profile: CustomerProfile, setup_url: ?string}
     *
     * @throws AuthorizationException
     */
    public function createCustomer(User $actor, array $data, ?array $initialAddress = null): array
    {
        Gate::forUser($actor)->authorize('create', CustomerProfile::class);

        $status = AccountStatus::from((string) ($data['account_status'] ?? AccountStatus::PendingActivation->value));

        $mobileNumber = $this->mobileDirectory->assertAvailable((string) $data['mobile_number']);

        $profile = DB::transaction(function () use ($actor, $data, $status, $initialAddress, $mobileNumber): CustomerProfile {
            $user = User::create([
                'name' => trim((string) $data['name']),
                'email' => mb_strtolower(trim((string) $data['email'])),
                'mobile_number' => $mobileNumber,
                'password' => Str::random(48),
                'account_status' => $status,
                'email_verified_at' => $status === AccountStatus::Active ? now() : null,
            ]);

            $user->assignRole(CustomerRole::Customer->value);

            // Allocate from sequence_counters (transaction-safe) — not from AUTO_INCREMENT PKs,
            // which MySQL does not rewind when RefreshDatabase rolls back test transactions.
            $profile = CustomerProfile::create([
                'user_id' => $user->id,
                'customer_code' => $this->sequences->nextCode('customer_code', 'NB-CUS-', 6),
                'customer_type' => $data['customer_type'] ?? CustomerType::Retail->value,
                'registration_source' => $data['registration_source'] ?? RegistrationSource::Admin->value,
                'alternate_mobile_number' => ($data['alternate_mobile_number'] ?? null) ?: null,
                'preferred_contact_method' => $data['preferred_contact_method'] ?? ContactChannel::Whatsapp->value,
                'date_of_birth' => ($data['date_of_birth'] ?? null) ?: null,
            ]);

            CustomerPreference::create([
                'customer_profile_id' => $profile->id,
                'preferred_channel' => $data['preferred_contact_method'] ?? ContactChannel::Whatsapp->value,
                'order_updates_email' => true,
                'order_updates_sms' => true,
                'order_updates_whatsapp' => true,
                'marketing_email_consent' => false,
                'marketing_sms_consent' => false,
                'marketing_whatsapp_consent' => false,
            ]);

            if ($initialAddress !== null && ! empty($initialAddress['address_line_1'])) {
                $this->addressService->addAddress($actor, $profile, [
                    ...$initialAddress,
                    'is_default' => true,
                    'is_active' => true,
                ]);
            }

            return $profile;
        });

        $setupUrl = null;
        if ($status === AccountStatus::PendingActivation) {
            $setupUrl = $this->issueActivationLink($profile->user, isInitialSetup: true);
        }

        $this->auditLogger->log(
            action: 'customer.created',
            subject: $profile,
            targetLabel: "{$profile->customer_code} — {$profile->user->name}",
            newState: [
                'customer_code' => $profile->customer_code,
                'account_status' => $status->value,
                'customer_type' => $profile->customer_type?->value,
                'registration_source' => $profile->registration_source?->value,
            ],
        );

        return [
            'profile' => $profile->fresh(['user', 'addresses', 'preference']),
            'setup_url' => $setupUrl,
        ];
    }

    /**
     * Update an existing customer's shared user identity and customer profile details.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     */
    public function updateCustomer(User $actor, CustomerProfile $profile, array $data): CustomerProfile
    {
        Gate::forUser($actor)->authorize('update', $profile);

        $user = $profile->user;
        $previous = [
            'name' => $user->name,
            'email' => $user->email,
            'mobile_number' => $user->mobile_number,
            'customer_type' => $profile->customer_type?->value,
            'registration_source' => $profile->registration_source?->value,
            'preferred_contact_method' => $profile->preferred_contact_method?->value,
        ];

        $nextMobile = $this->mobileDirectory->assertAvailable((string) $data['mobile_number'], $user->id);

        DB::transaction(function () use ($user, $profile, $data, $nextMobile): void {
            $rawEmail = trim((string) ($data['email'] ?? ''));
            $nextEmail = $rawEmail !== '' ? mb_strtolower($rawEmail) : null;
            $currentEmail = $user->email !== null && trim($user->email) !== '' ? mb_strtolower($user->email) : null;
            $emailChanged = $nextEmail !== $currentEmail;
            // Compare canonical forms so re-saving a legacy-format number is not treated as a change.
            $mobileChanged = $nextMobile !== $this->mobileNormalizer->normalize((string) $user->mobile_number);

            $user->forceFill([
                'name' => trim((string) $data['name']),
                'email' => $nextEmail,
                'mobile_number' => $nextMobile,
                ...($emailChanged ? ['email_verified_at' => null] : []),
                ...($mobileChanged ? ['mobile_verified_at' => null] : []),
            ])->save();

            $profile->update([
                'customer_type' => $data['customer_type'] ?? $profile->customer_type?->value,
                'registration_source' => $data['registration_source'] ?? $profile->registration_source?->value,
                'alternate_mobile_number' => ($data['alternate_mobile_number'] ?? null) ?: null,
                'preferred_contact_method' => $data['preferred_contact_method'] ?? $profile->preferred_contact_method?->value,
                'date_of_birth' => ($data['date_of_birth'] ?? null) ?: null,
            ]);
        });

        $updated = $profile->fresh(['user', 'addresses', 'preference']);

        $this->auditLogger->log(
            action: 'customer.updated',
            subject: $updated,
            targetLabel: "{$updated->customer_code} — {$updated->user->name}",
            previousState: $previous,
            newState: [
                'name' => $updated->user->name,
                'email' => $updated->user->email,
                'mobile_number' => $updated->user->mobile_number,
                'customer_type' => $updated->customer_type?->value,
                'registration_source' => $updated->registration_source?->value,
                'preferred_contact_method' => $updated->preferred_contact_method?->value,
            ],
        );

        return $updated;
    }

    /**
     * Transition customer account status on the shared users.account_status column.
     *
     * @throws AuthorizationException
     */
    public function changeStatus(User $actor, CustomerProfile $profile, AccountStatus $newStatus, ?string $reason = null): CustomerProfile
    {
        Gate::forUser($actor)->authorize('changeStatus', [$profile, $newStatus]);

        $user = $profile->user;
        $previousStatus = $user->resolvedStatus();

        $user->forceFill(['account_status' => $newStatus])->save();

        $action = match ($newStatus) {
            AccountStatus::Active => 'customer.activated',
            AccountStatus::Inactive => 'customer.deactivated',
            AccountStatus::Suspended => 'customer.suspended',
            AccountStatus::PendingActivation => 'customer.status_changed',
        };

        $this->auditLogger->log(
            action: $action,
            subject: $profile,
            targetLabel: "{$profile->customer_code} — {$user->name}",
            previousState: ['account_status' => $previousStatus->value],
            newState: ['account_status' => $newStatus->value],
            reason: $reason,
        );

        return $profile->fresh(['user']);
    }

    /**
     * Issue a secure one-time password setup / reset link for the customer.
     *
     * @throws AuthorizationException
     */
    public function initiatePasswordReset(User $actor, CustomerProfile $profile): string
    {
        Gate::forUser($actor)->authorize('update', $profile);

        $url = $this->issueActivationLink($profile->user, isInitialSetup: false);

        $this->auditLogger->log(
            action: 'customer.password_reset_initiated',
            subject: $profile,
            targetLabel: "{$profile->customer_code} — {$profile->user->name}",
        );

        return $url;
    }

    /**
     * Format a customer code for a sequence value (kept for callers/tests that need the canonical shape).
     */
    public function formatCustomerCode(int $sequenceValue): string
    {
        return 'NB-CUS-'.str_pad((string) $sequenceValue, 6, '0', STR_PAD_LEFT);
    }

    public function nextCustomerCode(): string
    {
        return $this->sequences->nextCode('customer_code', 'NB-CUS-', 6);
    }

    private function issueActivationLink(User $user, bool $isInitialSetup): string
    {
        $token = Password::broker()->createToken($user);

        $user->notify(new CustomerAccountActivationNotification($token, $isInitialSetup));

        return url(route('password.reset', [
            'token' => $token,
            'email' => $user->email,
        ], false));
    }
}
