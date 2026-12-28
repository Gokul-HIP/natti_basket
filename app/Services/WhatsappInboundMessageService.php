<?php

namespace App\Services;

use App\Jobs\ProcessWhatsappInboundMessage;
use App\Models\CustomerProfile;
use App\Models\User;
use App\Models\WhatsappInboundMessage;
use App\Services\Auth\MobileNumberNormalizer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class WhatsappInboundMessageService
{
    public const QUEUED = 'queued';

    public const IGNORED = 'ignored';

    public const DUPLICATE = 'duplicate';

    public function __construct(
        private readonly MobileNumberNormalizer $mobileNormalizer,
        private readonly CustomerPortalService $customerPortalService,
        private readonly WhatsAppLinkToken $linkTokens,
        private readonly WhatsJetClient $whatsJet,
    ) {}

    /**
     * Store a new inbound customer message once and queue it for processing.
     *
     * @param  array<string, mixed>  $payload
     */
    public function intake(array $payload): string
    {
        $message = is_array($payload['message'] ?? null) ? $payload['message'] : [];
        $contact = is_array($payload['contact'] ?? null) ? $payload['contact'] : [];

        $messageId = trim((string) ($message['whatsapp_message_id'] ?? ''));
        $body = trim((string) ($message['body'] ?? ''));
        $phone = trim((string) ($contact['phone_number'] ?? ''));

        if ($messageId === '' || $body === '' || $phone === '') {
            return self::IGNORED;
        }

        if (trim((string) ($message['status'] ?? '')) !== '') {
            return self::IGNORED;
        }

        if (array_key_exists('is_new_message', $message) && ! filter_var($message['is_new_message'], FILTER_VALIDATE_BOOLEAN)) {
            return self::IGNORED;
        }

        $expectedPhoneNumberId = (string) config('whatsjet.phone_number_id');
        $phoneNumberId = (string) ($message['whatsapp_business_phone_number_id'] ?? '');

        if ($expectedPhoneNumberId === '' || ! hash_equals($expectedPhoneNumberId, $phoneNumberId)) {
            return self::IGNORED;
        }

        try {
            $inbound = WhatsappInboundMessage::create([
                'whatsapp_message_id' => mb_substr($messageId, 0, 191),
                'phone' => mb_substr($phone, 0, 20),
                'body' => $body,
                'payload' => $payload,
            ]);
        } catch (UniqueConstraintViolationException) {
            return self::DUPLICATE;
        }

        ProcessWhatsappInboundMessage::dispatch($inbound->id);

        return self::QUEUED;
    }

    /**
     * Reply to a greeting keyword with a personal order link.
     */
    public function process(WhatsappInboundMessage $inbound): void
    {
        if ($inbound->processed_at !== null) {
            return;
        }

        if ($this->isGreeting((string) $inbound->body)) {
            $this->sendOrderLink($inbound);
        }

        $inbound->forceFill(['processed_at' => now()])->save();
    }

    public function isGreeting(string $body): bool
    {
        $keywords = (array) config('whatsjet.greeting_keywords', []);

        return in_array(mb_strtolower(trim($body)), $keywords, true);
    }

    private function sendOrderLink(WhatsappInboundMessage $inbound): void
    {
        $phone = $this->mobileNormalizer->toWhatsappDigits((string) $inbound->phone);

        if ($phone === null) {
            Log::info('WhatsApp greeting ignored: unsupported phone number.', ['inbound_message_id' => $inbound->id]);

            return;
        }

        $customer = $this->findOrCreateCustomer($phone, $this->profileName((array) $inbound->payload));

        if ($customer === null) {
            Log::warning('WhatsApp greeting ignored: phone belongs to a non-customer account.', ['inbound_message_id' => $inbound->id]);

            return;
        }

        $windowMinutes = max(1, (int) config('whatsjet.order_link_rate_limit_minutes', 2));
        $rateLimitKey = 'whatsapp.link-rate-limit.'.$phone;

        if (! Cache::add($rateLimitKey, true, now()->addMinutes($windowMinutes))) {
            $this->sendRepeatGreetingReply($phone);

            return;
        }

        $token = $this->linkTokens->issue($phone);
        $cta = (array) config('whatsjet.order_cta', []);

        $sent = $this->whatsJet->sendCtaUrlMessage(
            $phone,
            (string) ($cta['body_text'] ?? ''),
            (string) ($cta['button_text'] ?? ''),
            public_route('whatsapp.m.home', ['token' => $token]),
            $cta['header_text'] ?? null,
            $cta['footer_text'] ?? null,
        );

        if (! $sent) {
            // Let the customer's next greeting issue a fresh link instead of being rate limited.
            Cache::forget($rateLimitKey);
        }
    }

    /**
     * A repeat greeting inside the link rate-limit window never creates a second link. It gets one short text
     * reply per window (the 24-hour customer-service session is open because the customer just wrote to us).
     */
    private function sendRepeatGreetingReply(string $phone): void
    {
        $windowMinutes = max(1, (int) config('whatsjet.order_link_rate_limit_minutes', 2));
        $cacheKey = 'whatsapp.repeat-greeting-reply.'.$phone;

        if (! Cache::add($cacheKey, true, now()->addMinutes($windowMinutes))) {
            return;
        }

        $sent = $this->whatsJet->sendText($phone, (string) config('whatsjet.repeat_greeting_text'));

        if (! $sent) {
            Cache::forget($cacheKey);
        }
    }

    /**
     * Existing customers are reused regardless of how their number was stored;
     * staff or other non-customer accounts on the same number are never linked.
     */
    private function findOrCreateCustomer(string $phone, string $name): ?CustomerProfile
    {
        $existing = $this->findUserByPhone($phone);

        if ($existing === null) {
            try {
                return $this->customerPortalService->registerFromWhatsapp($name, '+'.$phone);
            } catch (UniqueConstraintViolationException) {
                $existing = $this->findUserByPhone($phone);
            }
        }

        $profile = $existing?->customerProfile;

        if ($profile === null) {
            return null;
        }

        if ($existing->mobile_verified_at === null) {
            $existing->forceFill(['mobile_verified_at' => now()])->save();
        }

        return $profile;
    }

    private function findUserByPhone(string $phone): ?User
    {
        return User::query()
            ->with('customerProfile')
            ->whereMobileNumber($phone)
            ->orderBy('id')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function profileName(array $payload): string
    {
        $contact = is_array($payload['contact'] ?? null) ? $payload['contact'] : [];

        $name = trim(implode(' ', array_filter([
            trim((string) ($contact['first_name'] ?? '')),
            trim((string) ($contact['last_name'] ?? '')),
        ])));

        return $name !== '' ? mb_substr($name, 0, 255) : 'WhatsApp Customer';
    }
}
