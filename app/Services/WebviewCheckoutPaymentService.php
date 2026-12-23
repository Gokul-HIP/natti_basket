<?php

namespace App\Services;

use App\Enums\OrderPaymentMethod;
use App\Models\Cart;
use App\Models\CheckoutPaymentAttempt;
use App\Models\Order;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Thin /w (WhatsApp webview) adapter over the storefront's pre-order payment pipeline.
 *
 * Everything that matters — validation, server-side pricing, the Razorpay order, signature and amount
 * verification, the locked idempotent finalize (CheckoutPaymentAttemptService::acceptVerifiedCapture),
 * order creation, stock reservation, coupons and refunds — stays in CheckoutPaymentAttemptService.
 * This class only derives a deterministic attempt key per exact cart snapshot and maps results for the UI.
 */
class WebviewCheckoutPaymentService
{
    public const IDEMPOTENCY_PREFIX = 'wv-';

    public const STATUS_CONFIRMED = 'confirmed';

    /** Captured money that could not become an order; it is being refunded. */
    public const STATUS_REFUNDING = 'refunding';

    /** Signature was fine but Razorpay has not reported a capture yet; the webhook will finish it. */
    public const STATUS_PENDING = 'pending';

    public const STATUS_MISMATCH = 'mismatch';

    public const STATUS_REJECTED = 'rejected';

    private const MAX_KEY_ROTATIONS = 5;

    /** The application's default guard, the one the webhook and storefront run under. */
    private const STOREFRONT_GUARD = 'web';

    public function __construct(
        private readonly CheckoutPaymentAttemptService $attempts,
        private readonly AuditLogger $auditLogger,
    ) {}

    public static function isWebviewAttempt(CheckoutPaymentAttempt $attempt): bool
    {
        return str_starts_with((string) $attempt->idempotency_key, self::IDEMPOTENCY_PREFIX);
    }

    /**
     * Create or reuse the single open payment attempt for this exact cart snapshot and selection.
     *
     * @param  array{
     *     customer_address_id: int,
     *     scheduled_delivery_date: string,
     *     delivery_slot: string,
     *     delivery_instructions?: ?string,
     *     coupon_code?: ?string,
     *     use_wallet?: bool
     * }  $selection
     * @return array{attempt: CheckoutPaymentAttempt, key_id: string, reused: bool}
     */
    public function start(User $customer, array $selection): array
    {
        return AuditLogger::withContext(fn (): array => $this->startAsCustomer($customer, $selection), (int) $customer->id);
    }

    /**
     * @param  array{
     *     customer_address_id: int,
     *     scheduled_delivery_date: string,
     *     delivery_slot: string,
     *     delivery_instructions?: ?string,
     *     coupon_code?: ?string
     * }  $selection
     * @return array{attempt: CheckoutPaymentAttempt, key_id: string, reused: bool}
     */
    private function startAsCustomer(User $customer, array $selection): array
    {
        $lock = Cache::lock('webview-checkout-pay:'.$customer->id, 30);

        try {
            return $lock->block(10, fn (): array => $this->startLocked($customer, $selection));
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages([
                'payment' => 'Your payment is already being prepared. Please wait a moment.',
            ]);
        }
    }

    /**
     * Verify the Razorpay callback on the server and finalize through the shared idempotent pipeline.
     *
     * @return array{status: string, attempt: ?CheckoutPaymentAttempt, order: ?Order, outcome: ?string}
     */
    public function confirmCallback(User $customer, string $razorpayOrderId, string $razorpayPaymentId, string $signature): array
    {
        return AuditLogger::withContext(
            fn (): array => $this->confirmCallbackAsCustomer($customer, $razorpayOrderId, $razorpayPaymentId, $signature),
            (int) $customer->id,
        );
    }

    /**
     * @return array{status: string, attempt: ?CheckoutPaymentAttempt, order: ?Order, outcome: ?string}
     */
    private function confirmCallbackAsCustomer(User $customer, string $razorpayOrderId, string $razorpayPaymentId, string $signature): array
    {
        $profileId = $customer->customerProfile?->id;

        $attempt = $profileId === null ? null : CheckoutPaymentAttempt::query()
            ->where('razorpay_order_id', $razorpayOrderId)
            ->where('customer_profile_id', $profileId)
            ->first();

        // Unknown and foreign attempts look identical: the caller learns nothing about other customers.
        if ($attempt === null || ! self::isWebviewAttempt($attempt)) {
            $this->auditRejected($profileId, 'unknown_attempt');

            return $this->result(self::STATUS_REJECTED, null, null, null);
        }

        try {
            $signatureIsValid = app(RazorpayPaymentGateway::class)->verifyPaymentSignature($razorpayOrderId, $razorpayPaymentId, $signature);
        } catch (Throwable $exception) {
            report($exception);
            $signatureIsValid = false;
        }

        if (! $signatureIsValid) {
            $this->auditRejected($profileId, 'invalid_signature', $attempt);

            return $this->result(self::STATUS_REJECTED, $attempt, null, null);
        }

        try {
            $finalized = $this->withStorefrontDefaultGuard(
                fn (): array => $this->attempts->confirmSignature($customer, $razorpayOrderId, $razorpayPaymentId, $signature),
            );
        } catch (ValidationException) {
            // Provider could not confirm a capture yet; the webhook finalizes the same attempt later.
            return $this->result(self::STATUS_PENDING, $attempt->fresh() ?? $attempt, null, null);
        } catch (Throwable $exception) {
            report($exception);

            return $this->result(self::STATUS_PENDING, $attempt->fresh() ?? $attempt, null, null);
        }

        $outcome = (string) $finalized['outcome'];
        $order = $finalized['order'] ?? null;

        $status = match (true) {
            $order instanceof Order && in_array($outcome, ['won', 'duplicate'], true) => self::STATUS_CONFIRMED,
            $outcome === 'mismatch' => self::STATUS_MISMATCH,
            default => self::STATUS_REFUNDING,
        };

        $this->auditLogger->log(
            action: 'webview.checkout.payment_confirmed',
            subject: $attempt,
            targetLabel: $attempt->public_reference,
            newState: [
                'customer_profile_id' => $profileId,
                'outcome' => $outcome,
                'order_id' => $order?->id,
            ],
        );

        return $this->result($status, $attempt->fresh() ?? $attempt, $order, $outcome);
    }

    /**
     * Finish a checkout the wallet pays in full. No gateway callback exists, so this runs the same locked finalize
     * the verified capture does, under the same default guard.
     *
     * @return array{status: string, attempt: ?CheckoutPaymentAttempt, order: ?Order, outcome: ?string}
     */
    public function completeWithWallet(User $customer, CheckoutPaymentAttempt $attempt): array
    {
        return AuditLogger::withContext(function () use ($customer, $attempt): array {
            $profileId = $customer->customerProfile?->id;

            if (! self::isWebviewAttempt($attempt) || $profileId === null || (int) $attempt->customer_profile_id !== (int) $profileId) {
                $this->auditRejected($profileId, 'unknown_attempt');

                return $this->result(self::STATUS_REJECTED, null, null, null);
            }

            try {
                $finalized = $this->withStorefrontDefaultGuard(
                    fn (): array => $this->attempts->completeWalletOnly($customer, $attempt),
                );
            } catch (ValidationException) {
                return $this->result(self::STATUS_REJECTED, $attempt->fresh() ?? $attempt, null, null);
            }

            $outcome = (string) $finalized['outcome'];
            $order = $finalized['order'] ?? null;
            $status = $order instanceof Order && in_array($outcome, ['won', 'duplicate'], true)
                ? self::STATUS_CONFIRMED
                : self::STATUS_REJECTED;

            $this->auditLogger->log(
                action: 'webview.checkout.wallet_completed',
                subject: $attempt,
                targetLabel: $attempt->public_reference,
                newState: [
                    'customer_profile_id' => $profileId,
                    'outcome' => $outcome,
                    'order_id' => $order?->id,
                    'wallet_paise' => (int) $attempt->wallet_paise,
                ],
            );

            return $this->result($status, $attempt->fresh() ?? $attempt, $order, $outcome);
        }, (int) $customer->id);
    }

    public function attemptFor(User $customer, string $publicReference): ?CheckoutPaymentAttempt
    {
        $profileId = $customer->customerProfile?->id;

        if ($profileId === null) {
            return null;
        }

        return CheckoutPaymentAttempt::query()
            ->where('public_reference', $publicReference)
            ->where('customer_profile_id', $profileId)
            ->first();
    }

    /**
     * @param  array{
     *     customer_address_id: int,
     *     scheduled_delivery_date: string,
     *     delivery_slot: string,
     *     delivery_instructions?: ?string,
     *     coupon_code?: ?string
     * }  $selection
     * @return array{attempt: CheckoutPaymentAttempt, key_id: string, reused: bool}
     */
    private function startLocked(User $customer, array $selection): array
    {
        $cart = Cart::query()->where('user_id', $customer->id)->first();

        if ($cart === null) {
            throw ValidationException::withMessages(['cart' => 'Your cart is empty.']);
        }

        $useWallet = (bool) ($selection['use_wallet'] ?? false);
        $fingerprint = $this->attempts->cartFingerprintForUser($customer, $selection['coupon_code'] ?? null);
        $keyParts = [
            $customer->id,
            $fingerprint,
            (int) $selection['customer_address_id'],
            (string) $selection['scheduled_delivery_date'],
            (string) $selection['delivery_slot'],
            trim((string) ($selection['delivery_instructions'] ?? '')),
        ];
        if ($useWallet) {
            $keyParts[] = 'wallet';
        }
        $baseKey = self::IDEMPOTENCY_PREFIX.substr(hash('sha256', (string) json_encode($keyParts)), 0, 40);

        for ($rotation = 0; $rotation < self::MAX_KEY_ROTATIONS; $rotation++) {
            $key = $rotation === 0 ? $baseKey : $baseKey.'-'.$rotation;

            $existing = CheckoutPaymentAttempt::query()
                ->where('cart_id', $cart->id)
                ->where('idempotency_key', $key)
                ->first();

            // A finished, failed or replaced attempt is never reused; the next key opens a fresh one.
            if ($existing !== null && ! $existing->status->isOpen()) {
                continue;
            }

            try {
                $started = $this->attempts->initiate($customer, [
                    'customer_address_id' => (int) $selection['customer_address_id'],
                    'scheduled_delivery_date' => (string) $selection['scheduled_delivery_date'],
                    'delivery_slot' => (string) $selection['delivery_slot'],
                    'delivery_instructions' => $selection['delivery_instructions'] ?? null,
                    'payment_method' => OrderPaymentMethod::Online->value,
                    'idempotency_key' => $key,
                    'coupon_code' => $selection['coupon_code'] ?? null,
                    'use_wallet' => $useWallet,
                ]);
            } catch (ValidationException $exception) {
                if ((array_key_exists('idempotency_key', $exception->errors()) || array_key_exists('wallet', $exception->errors())) && $existing !== null) {
                    // Same selection but a different payable (for example a delivery charge change) or wallet balance.
                    continue;
                }

                throw $exception;
            }

            $attempt = $started['attempt'];

            $this->auditLogger->log(
                action: 'webview.checkout.payment_started',
                subject: $attempt,
                targetLabel: $attempt->public_reference,
                newState: [
                    'customer_profile_id' => $attempt->customer_profile_id,
                    'amount_paise' => (int) $attempt->amount_paise,
                    'wallet_paise' => (int) $attempt->wallet_paise,
                    'razorpay_order_id' => $attempt->razorpay_order_id,
                    'reused' => $existing !== null,
                ],
            );

            return ['attempt' => $attempt, 'key_id' => $started['key_id'], 'reused' => $existing !== null];
        }

        throw ValidationException::withMessages([
            'payment' => 'Unable to start the payment. Please refresh and try again.',
        ]);
    }

    /**
     * The shared pipeline notifies admins through role lookups that resolve the default guard.
     * Webview requests run with the "webview" default guard, which has no roles, so the pipeline
     * runs under the application's configured default guard exactly as the webhook and storefront do.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    private function withStorefrontDefaultGuard(callable $callback): mixed
    {
        $webviewGuard = Auth::getDefaultDriver();
        Auth::shouldUse(self::STOREFRONT_GUARD);

        try {
            return $callback();
        } finally {
            Auth::shouldUse($webviewGuard);
        }
    }

    private function auditRejected(?int $profileId, string $reason, ?CheckoutPaymentAttempt $attempt = null): void
    {
        $this->auditLogger->log(
            action: 'webview.checkout.payment_rejected',
            subject: $attempt,
            targetLabel: $attempt?->public_reference,
            newState: ['customer_profile_id' => $profileId, 'reason' => $reason],
        );
    }

    /**
     * @return array{status: string, attempt: ?CheckoutPaymentAttempt, order: ?Order, outcome: ?string}
     */
    private function result(string $status, ?CheckoutPaymentAttempt $attempt, ?Order $order, ?string $outcome): array
    {
        return ['status' => $status, 'attempt' => $attempt, 'order' => $order, 'outcome' => $outcome];
    }
}
