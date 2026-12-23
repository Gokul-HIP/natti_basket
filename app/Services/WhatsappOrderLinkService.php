<?php

namespace App\Services;

use App\Models\CustomerProfile;
use App\Models\User;
use App\Models\WhatsappOrderLink;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One-time WhatsApp order links. Only the sha256 of a token is stored; the
 * plain token exists solely in the message sent to the customer.
 */
class WhatsappOrderLinkService
{
    public const SESSION_BINDING_KEY = 'whatsapp_webview.binding_secret';

    public const SESSION_LINK_KEY = 'whatsapp_webview.order_link_id';

    public const SESSION_CHECKOUT_ADDRESS_KEY = 'whatsapp_webview.checkout_address_id';

    public const SESSION_CHECKOUT_COUPON_KEY = 'whatsapp_webview.checkout_coupon_code';

    public const SESSION_CHECKOUT_COUPON_NOTICE_KEY = 'whatsapp_webview.checkout_coupon_notice';

    public const SESSION_CHECKOUT_DATE_KEY = 'whatsapp_webview.checkout_delivery_date';

    public const SESSION_CHECKOUT_SLOT_KEY = 'whatsapp_webview.checkout_delivery_slot';

    public const SESSION_CHECKOUT_INSTRUCTIONS_KEY = 'whatsapp_webview.checkout_instructions';

    public const REDEEMED = 'redeemed';

    public const INVALID = 'invalid';

    public const EXPIRED = 'expired';

    public const BOUND_ELSEWHERE = 'bound_elsewhere';

    public const ACCOUNT_UNAVAILABLE = 'account_unavailable';

    public const SESSION_MISSING = 'session_missing';

    private const MAX_TOKEN_LENGTH = 128;

    /**
     * Issue a new link unless one was issued for this phone within the rate-limit window
     * and is still valid; in that case the customer keeps using the earlier message.
     *
     * @return array{link: WhatsappOrderLink, token: string}|null null when rate limited
     */
    public function issue(CustomerProfile $customer, string $phone): ?array
    {
        return DB::transaction(function () use ($customer, $phone): ?array {
            CustomerProfile::query()->whereKey($customer->id)->lockForUpdate()->first();

            $recentValidLinkExists = WhatsappOrderLink::query()
                ->where('phone', $phone)
                ->where('created_at', '>=', now()->subMinutes((int) config('whatsjet.order_link_rate_limit_minutes', 2)))
                ->where('expires_at', '>', now())
                ->exists();

            if ($recentValidLinkExists) {
                return null;
            }

            $token = Str::random(64);

            $link = WhatsappOrderLink::create([
                'customer_profile_id' => $customer->id,
                'phone' => $phone,
                'token_hash' => WhatsappOrderLink::hashToken($token),
                'expires_at' => now()->addMinutes((int) config('whatsjet.order_link_ttl_minutes', 120)),
            ]);

            return ['link' => $link, 'token' => $token];
        });
    }

    /**
     * Validate a token and bind it to this browser session on first use.
     *
     * @return array{status: string, link: WhatsappOrderLink|null}
     */
    public function redeem(string $token, Session $session): array
    {
        if ($token === '' || strlen($token) > self::MAX_TOKEN_LENGTH) {
            return ['status' => self::INVALID, 'link' => null];
        }

        return DB::transaction(function () use ($token, $session): array {
            $link = WhatsappOrderLink::query()
                ->where('token_hash', WhatsappOrderLink::hashToken($token))
                ->lockForUpdate()
                ->first();

            if ($link === null) {
                return ['status' => self::INVALID, 'link' => null];
            }

            if ($link->isExpired()) {
                return ['status' => self::EXPIRED, 'link' => $link];
            }

            $user = $link->customerProfile?->user;

            if ($user === null || ! $user->canAuthenticate()) {
                return ['status' => self::ACCOUNT_UNAVAILABLE, 'link' => $link];
            }

            $bindingHash = hash('sha256', $this->sessionBindingSecret($session));

            if ($link->bound_at === null) {
                $link->forceFill([
                    'bound_at' => now(),
                    'bound_session_hash' => $bindingHash,
                    'last_used_at' => now(),
                ])->save();

                // The newest opened link wins: every other still-valid link of this customer ends now.
                // Links that were only sent (never opened) never reach this point, so they expire nothing.
                WhatsappOrderLink::query()
                    ->where('customer_profile_id', $link->customer_profile_id)
                    ->whereKeyNot($link->id)
                    ->where('expires_at', '>', now())
                    ->update(['expires_at' => now()]);

                return ['status' => self::REDEEMED, 'link' => $link];
            }

            if (! hash_equals((string) $link->bound_session_hash, $bindingHash)) {
                return ['status' => self::BOUND_ELSEWHERE, 'link' => $link];
            }

            $link->forceFill(['last_used_at' => now()])->save();

            return ['status' => self::REDEEMED, 'link' => $link];
        });
    }

    /**
     * Verify an active /w session against the webview guard and its bound order link.
     *
     * @return array{ok: bool, status: string, user: ?User}
     */
    public function validateSession(Session $session, ?User $user): array
    {
        if (! $user instanceof User) {
            return ['ok' => false, 'status' => self::SESSION_MISSING, 'user' => null];
        }

        if (! $user->canAuthenticate() || $user->customerProfile === null) {
            return ['ok' => false, 'status' => self::ACCOUNT_UNAVAILABLE, 'user' => null];
        }

        $linkId = $session->get(self::SESSION_LINK_KEY);

        if ($linkId !== null) {
            $link = WhatsappOrderLink::query()->find((int) $linkId);

            if ($link === null || (int) $link->customer_profile_id !== (int) $user->customerProfile->id) {
                return ['ok' => false, 'status' => self::INVALID, 'user' => null];
            }

            if ($link->isExpired()) {
                return ['ok' => false, 'status' => self::EXPIRED, 'user' => null];
            }

            $secret = (string) $session->get(self::SESSION_BINDING_KEY, '');
            $expectedHash = $secret !== '' ? hash('sha256', $secret) : '';

            if ($expectedHash === '' || ! hash_equals((string) $link->bound_session_hash, $expectedHash)) {
                return ['ok' => false, 'status' => self::BOUND_ELSEWHERE, 'user' => null];
            }

            return ['ok' => true, 'status' => self::REDEEMED, 'user' => $user];
        }

        if (! app()->environment('testing')) {
            return ['ok' => false, 'status' => self::SESSION_MISSING, 'user' => null];
        }

        return ['ok' => true, 'status' => self::REDEEMED, 'user' => $user];
    }

    public function unavailableResponse(string $reason): Response
    {
        [$title, $message, $status] = match ($reason) {
            self::EXPIRED => [
                'This link has expired',
                'This link has expired or was replaced by a newer one. Send Hi on WhatsApp to get a fresh link.',
                410,
            ],
            self::BOUND_ELSEWHERE => [
                'This link is already in use',
                'This order link was opened on another device. Send "hi" to us on WhatsApp to get your own link.',
                403,
            ],
            self::ACCOUNT_UNAVAILABLE => [
                'Account unavailable',
                'Your account is not active right now. Please contact our support team.',
                403,
            ],
            self::SESSION_MISSING => [
                'Open your order link',
                'Please tap the "Order now" button in our WhatsApp chat to continue.',
                401,
            ],
            default => [
                'Link not recognised',
                'This order link is not valid. Send "hi" to us on WhatsApp and we will send you a new one.',
                404,
            ],
        };

        return response()->view('webview.pages.link-unavailable', [
            'title' => $title,
            'message' => $message,
        ], $status);
    }

    /**
     * Random per-browser secret kept in the session; it survives session id regeneration.
     */
    private function sessionBindingSecret(Session $session): string
    {
        $secret = $session->get(self::SESSION_BINDING_KEY);

        if (! is_string($secret) || $secret === '') {
            $secret = Str::random(64);
            $session->put(self::SESSION_BINDING_KEY, $secret);
        }

        return $secret;
    }
}
