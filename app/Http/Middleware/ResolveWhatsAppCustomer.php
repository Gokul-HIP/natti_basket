<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\CustomerPortalService;
use App\Services\WhatsAppLinkToken;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verifies the stateless XChaCha20-Poly1305 token in /m/{token} on EVERY request.
 *
 * Binds the resolved customer to the request only — never calls Auth::login(),
 * never starts a session, and never writes cookies.
 */
class ResolveWhatsAppCustomer
{
    public const INVALID_RATE_LIMIT_MAX = 20;

    public const INVALID_RATE_LIMIT_DECAY_SECONDS = 60;

    public const GENERIC_MESSAGE = 'This link has expired or is invalid. Send Hi on WhatsApp for a new one.';

    public const ORDER_CONFIRMATION_SUFFIX = ' If you just paid, your order confirmation has been sent on WhatsApp.';

    public function __construct(
        private readonly WhatsAppLinkToken $tokens,
        private readonly CustomerPortalService $customerPortal,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $ip = (string) ($request->ip() ?? 'unknown');
        $throttleKey = 'whatsapp-link-invalid:'.$ip;

        if (RateLimiter::tooManyAttempts($throttleKey, self::INVALID_RATE_LIMIT_MAX)) {
            return $this->unavailableResponse($request, 429, 'Too many attempts. Please wait a moment and try again.');
        }

        $token = (string) $request->route('token', '');
        $phone = $this->tokens->verify($token);

        if ($phone === null) {
            RateLimiter::hit($throttleKey, self::INVALID_RATE_LIMIT_DECAY_SECONDS);
            Log::warning('Rejected invalid or expired WhatsApp link token.', [
                'token_prefix' => WhatsAppLinkToken::mask($token),
                'ip' => $ip,
            ]);

            return $this->unavailableResponse($request, 404, $this->genericMessageFor($request));
        }

        $user = $this->resolveCustomerByPhone($phone);

        if ($user === null) {
            Log::warning('Rejected WhatsApp link for non-customer or unavailable account.', [
                'token_prefix' => WhatsAppLinkToken::mask($token),
                'ip' => $ip,
            ]);

            return $this->unavailableResponse($request, 403, self::GENERIC_MESSAGE);
        }

        $request->attributes->set('whatsapp_customer', $user);
        $request->attributes->set('whatsapp_link_token', $token);
        $request->setUserResolver(static fn (): User => $user);

        return $next($request);
    }

    private function resolveCustomerByPhone(string $phone): ?User
    {
        $existing = User::query()
            ->with('customerProfile')
            ->whereMobileNumber($phone)
            ->orderBy('id')
            ->first();

        if ($existing === null) {
            try {
                $profile = $this->customerPortal->registerFromWhatsapp('WhatsApp Customer', $phone);
                $existing = $profile->user()->with('customerProfile')->first();
            } catch (UniqueConstraintViolationException) {
                $existing = User::query()
                    ->with('customerProfile')
                    ->whereMobileNumber($phone)
                    ->orderBy('id')
                    ->first();
            }
        }

        if (! $existing instanceof User || $existing->customerProfile === null || ! $existing->canAuthenticate()) {
            return null;
        }

        if ($existing->mobile_verified_at === null) {
            $existing->forceFill(['mobile_verified_at' => now()])->save();
        }

        return $existing;
    }

    private function genericMessageFor(Request $request): string
    {
        if ($request->is('m/*/order-confirmation/*')) {
            return self::GENERIC_MESSAGE.self::ORDER_CONFIRMATION_SUFFIX;
        }

        return self::GENERIC_MESSAGE;
    }

    private function unavailableResponse(Request $request, int $status, string $message): Response
    {
        if ($request->expectsJson() || $request->is('m/*/api/*')) {
            return response()->json([
                'ok' => false,
                'message' => $message,
            ], $status);
        }

        return response()->view('webview.pages.link-unavailable', [
            'title' => 'Link unavailable',
            'message' => $message,
        ], $status);
    }
}
