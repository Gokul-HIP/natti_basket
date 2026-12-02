<?php

namespace App\Services;

use App\Enums\ContactChannel;
use App\Models\CustomerPreference;
use App\Models\CustomerProfile;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

class CustomerPreferenceService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Update operational notification preferences and marketing consent separately.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     */
    public function updatePreferences(User $actor, CustomerProfile $profile, array $data): CustomerPreference
    {
        Gate::forUser($actor)->authorize('managePreferences', $profile);

        $preference = CustomerPreference::firstOrCreate(
            ['customer_profile_id' => $profile->id],
            [
                'preferred_channel' => $profile->preferred_contact_method?->value ?? ContactChannel::Whatsapp->value,
            ],
        );

        $previousConsent = [
            'email' => $preference->marketing_email_consent,
            'sms' => $preference->marketing_sms_consent,
            'whatsapp' => $preference->marketing_whatsapp_consent,
        ];

        $nextEmailConsent = (bool) ($data['marketing_email_consent'] ?? false);
        $nextSmsConsent = (bool) ($data['marketing_sms_consent'] ?? false);
        $nextWhatsappConsent = (bool) ($data['marketing_whatsapp_consent'] ?? false);

        $consentChanged = $previousConsent['email'] !== $nextEmailConsent
            || $previousConsent['sms'] !== $nextSmsConsent
            || $previousConsent['whatsapp'] !== $nextWhatsappConsent;

        $preference->update([
            'preferred_channel' => $data['preferred_channel'] ?? $preference->preferred_channel?->value,
            'order_updates_email' => (bool) ($data['order_updates_email'] ?? true),
            'order_updates_sms' => (bool) ($data['order_updates_sms'] ?? true),
            'order_updates_whatsapp' => (bool) ($data['order_updates_whatsapp'] ?? true),
            'marketing_email_consent' => $nextEmailConsent,
            'marketing_sms_consent' => $nextSmsConsent,
            'marketing_whatsapp_consent' => $nextWhatsappConsent,
            'marketing_consent_updated_at' => $consentChanged ? now() : $preference->marketing_consent_updated_at,
            'default_delivery_instructions' => ($data['default_delivery_instructions'] ?? null) ?: null,
        ]);

        if (isset($data['preferred_channel'])) {
            $profile->update(['preferred_contact_method' => $data['preferred_channel']]);
        }

        $this->auditLogger->log(
            action: 'customer.preferences_updated',
            subject: $profile,
            targetLabel: "{$profile->customer_code} — {$profile->user?->name}",
            previousState: ['marketing_consent' => $previousConsent],
            newState: [
                'preferred_channel' => $preference->preferred_channel?->value,
                'marketing_consent' => [
                    'email' => $nextEmailConsent,
                    'sms' => $nextSmsConsent,
                    'whatsapp' => $nextWhatsappConsent,
                ],
            ],
        );

        return $preference->fresh();
    }
}
