<?php

namespace App\Services;

use App\Enums\SubscriptionStatus;
use App\Models\CheckoutPaymentAttempt;
use App\Models\Order;
use App\Models\OrderPaymentEvent;
use App\Models\RazorpayPayment;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class RazorpayWebhookService
{
    public function __construct(
        private readonly RazorpayPaymentGateway $gateway,
        private readonly OrderPaymentService $payments,
        private readonly CheckoutPaymentAttemptService $checkoutAttempts,
        private readonly OrderRefundService $refunds,
    ) {}

    /**
     * @return array{status: string, http_status: int}
     */
    public function handle(string $rawBody, string $signature, string $eventId): array
    {
        if (! $this->gateway->verifyWebhookSignature($rawBody, $signature)) {
            return ['status' => 'invalid_signature', 'http_status' => 400];
        }

        $eventId = trim($eventId);
        if ($eventId === '') {
            return ['status' => 'missing_event_id', 'http_status' => 400];
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            return ['status' => 'invalid_payload', 'http_status' => 400];
        }

        // No user is behind a webhook: audit entries record the system source instead of an actor.
        return AuditLogger::withContext(
            fn (): array => $this->processVerifiedWebhook($payload, $eventId),
            source: 'system/razorpay-webhook',
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{status: string, http_status: int}
     */
    private function processVerifiedWebhook(array $payload, string $eventId): array
    {
        try {
            return DB::transaction(function () use ($payload, $eventId): array {
                $existing = OrderPaymentEvent::query()
                    ->where('gateway_event_id', $eventId)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null && $existing->processing_status === 'processed') {
                    return ['status' => 'duplicate', 'http_status' => 200];
                }

                $eventName = (string) ($payload['event'] ?? '');

                if (str_starts_with($eventName, 'refund.')) {
                    return $this->handleRefundWebhook($payload, $eventName, $eventId, $existing);
                }

                $entity = $payload['payload']['payment']['entity'] ?? null;
                if (! is_array($entity)) {
                    return ['status' => 'ignored', 'http_status' => 200];
                }

                $razorpayOrderId = (string) ($entity['order_id'] ?? '');

                $checkoutAttempt = $razorpayOrderId === ''
                    ? null
                    : CheckoutPaymentAttempt::query()
                        ->where('razorpay_order_id', $razorpayOrderId)
                        ->lockForUpdate()
                        ->first();

                if ($checkoutAttempt !== null) {
                    return $this->handleCheckoutAttemptWebhook($checkoutAttempt, $eventName, $entity, $eventId, $existing);
                }

                $subscription = $razorpayOrderId === ''
                    ? null
                    : Subscription::query()
                        ->where('payment_reference', $razorpayOrderId)
                        ->lockForUpdate()
                        ->first();

                if ($subscription !== null) {
                    return $this->handleSubscriptionWebhook($subscription, $eventName, $entity);
                }

                $attempt = $razorpayOrderId === ''
                    ? null
                    : RazorpayPayment::query()->where('razorpay_order_id', $razorpayOrderId)->lockForUpdate()->first();

                if ($attempt === null || $attempt->order_payment_id === null) {
                    return ['status' => 'unknown_attempt', 'http_status' => 422];
                }

                $snapshot = $this->sanitize($entity);
                if ($existing === null) {
                    $existing = OrderPaymentEvent::query()->create([
                        'order_payment_id' => $attempt->order_payment_id,
                        'razorpay_payment_id' => $attempt->id,
                        'event_type' => substr($eventName !== '' ? $eventName : 'webhook', 0, 40),
                        'from_status' => $attempt->status->value,
                        'to_status' => $attempt->status->value,
                        'gateway_event_id' => $eventId,
                        'processing_status' => 'received',
                        'raw_payload' => [
                            'event' => $eventName,
                            'payment' => $snapshot,
                        ],
                        'notes' => 'Razorpay webhook received.',
                    ]);
                }

                $outcome = $this->applyEvent($attempt, $eventName, $entity);
                $existing->update([
                    'processing_status' => 'processed',
                    'processed_at' => now(),
                    'notes' => substr('Razorpay webhook '.$outcome, 0, 255),
                ]);

                return ['status' => $outcome, 'http_status' => 200];
            }, 5);
        } catch (UniqueConstraintViolationException) {
            return ['status' => 'duplicate', 'http_status' => 200];
        }
    }

    /**
     * @param  array<string, mixed>  $entity
     * @return array{status: string, http_status: int}
     */
    private function handleSubscriptionWebhook(Subscription $subscription, string $eventName, array $entity): array
    {
        if (in_array($eventName, ['payment.captured', 'order.paid'], true)) {
            $capturedAmount = (int) ($entity['amount'] ?? -1);
            if ($capturedAmount !== (int) $subscription->total_amount_paise) {
                return ['status' => 'amount_mismatch', 'http_status' => 422];
            }

            if ($subscription->status === SubscriptionStatus::PendingPayment) {
                app(SubscriptionLifecycleService::class)->activateAfterPayment(
                    $subscription,
                    'razorpay',
                    (string) $subscription->payment_reference,
                );

                return ['status' => 'subscription_activated', 'http_status' => 200];
            }

            return ['status' => 'duplicate', 'http_status' => 200];
        }

        if ($eventName === 'payment.failed') {
            if ($subscription->status === SubscriptionStatus::PendingPayment) {
                $subscription->payment_status = 'failed';
                $subscription->save();
            }

            return ['status' => 'subscription_payment_failed', 'http_status' => 200];
        }

        return ['status' => 'ignored', 'http_status' => 200];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{status: string, http_status: int}
     */
    private function handleRefundWebhook(array $payload, string $eventName, string $eventId, ?OrderPaymentEvent $existing): array
    {
        $entity = $payload['payload']['refund']['entity'] ?? null;
        if (! is_array($entity)) {
            return ['status' => 'ignored', 'http_status' => 200];
        }

        $refund = $this->refunds->findRefundForGatewayEntity($entity);
        if ($refund === null) {
            return ['status' => 'unknown_refund', 'http_status' => 200];
        }

        $snapshot = $this->sanitize($entity);

        if ($existing === null) {
            $existing = OrderPaymentEvent::query()->create([
                'order_payment_id' => $refund->order_payment_id,
                'event_type' => substr($eventName, 0, 40),
                'from_status' => $refund->status->value,
                'to_status' => $refund->status->value,
                'gateway_event_id' => $eventId,
                'processing_status' => 'received',
                'raw_payload' => [
                    'event' => $eventName,
                    'refund' => $snapshot,
                ],
                'notes' => 'Razorpay refund webhook received.',
            ]);
        }

        $outcome = $this->refunds->applyGatewayRefundEvent($refund, $eventName, $entity, $snapshot);

        $existing->update([
            'processing_status' => 'processed',
            'processed_at' => now(),
            'notes' => substr('Razorpay refund webhook '.$outcome, 0, 255),
        ]);

        return ['status' => $outcome, 'http_status' => 200];
    }

    /**
     * @param  array<string, mixed>  $entity
     * @return array{status: string, http_status: int}
     */
    private function handleCheckoutAttemptWebhook(
        CheckoutPaymentAttempt $checkoutAttempt,
        string $eventName,
        array $entity,
        string $eventId,
        ?OrderPaymentEvent $existing,
    ): array {
        $paymentId = (string) ($entity['id'] ?? '');
        $amount = (int) ($entity['amount'] ?? 0);
        $currency = strtoupper((string) ($entity['currency'] ?? ''));
        $status = (string) ($entity['status'] ?? '');
        $snapshot = $this->sanitize($entity);

        $captured = $eventName === 'payment.captured'
            || $eventName === 'order.paid'
            || $status === 'captured';
        $failed = $eventName === 'payment.failed' || $status === 'failed';

        $actor = $this->actorForCheckoutAttempt($checkoutAttempt);
        if ($actor === null) {
            return ['status' => 'missing_actor', 'http_status' => 422];
        }

        if ($captured && $paymentId !== '') {
            // Capture creates order_payments; store a processed marker after success via order path.
            $result = $this->checkoutAttempts->acceptVerifiedCapture(
                $actor,
                $checkoutAttempt,
                $paymentId,
                $amount,
                $currency,
                $snapshot,
                'webhook',
            );

            $order = $result['order'] ?? null;
            if ($order !== null && $existing === null) {
                $payment = $order->payments()->latest('id')->first();
                if ($payment !== null) {
                    OrderPaymentEvent::query()->create([
                        'order_payment_id' => $payment->id,
                        'event_type' => substr($eventName !== '' ? $eventName : 'webhook', 0, 40),
                        'from_status' => 'received',
                        'to_status' => (string) ($result['outcome'] ?? 'won'),
                        'gateway_event_id' => $eventId,
                        'processing_status' => 'processed',
                        'processed_at' => now(),
                        'raw_payload' => [
                            'event' => $eventName,
                            'payment' => $snapshot,
                        ],
                        'notes' => 'Pre-order Razorpay webhook processed.',
                    ]);
                }
            }

            return ['status' => (string) ($result['outcome'] ?? 'ignored'), 'http_status' => 200];
        }

        if ($failed) {
            $outcome = $this->checkoutAttempts->recordFailedAttempt($checkoutAttempt, $paymentId, $snapshot);

            return ['status' => $outcome, 'http_status' => 200];
        }

        return ['status' => 'ignored', 'http_status' => 200];
    }

    /**
     * @param  array<string, mixed>  $entity
     */
    private function applyEvent(RazorpayPayment $attempt, string $eventName, array $entity): string
    {
        $paymentId = (string) ($entity['id'] ?? '');
        $amount = (int) ($entity['amount'] ?? 0);
        $currency = strtoupper((string) ($entity['currency'] ?? ''));
        $status = (string) ($entity['status'] ?? '');
        $snapshot = $this->sanitize($entity);

        $order = Order::query()->whereKey($attempt->order_id)->firstOrFail();
        $actor = $this->actorFor($order);
        if ($actor === null) {
            return 'missing_actor';
        }

        $captured = $eventName === 'payment.captured'
            || $eventName === 'order.paid'
            || $status === 'captured';
        $failed = $eventName === 'payment.failed' || $status === 'failed';

        if ($captured && $paymentId !== '') {
            return $this->payments->acceptVerifiedCapture(
                $actor,
                $attempt,
                $paymentId,
                $amount,
                $currency,
                $snapshot,
                'webhook',
            );
        }

        if ($failed) {
            return $this->payments->recordFailedRazorpayAttempt($attempt, $paymentId, $snapshot);
        }

        return 'ignored';
    }

    private function actorFor(Order $order): ?User
    {
        $order->loadMissing('customerProfile.user', 'createdByUser');

        return $order->customerProfile?->user ?? $order->createdByUser;
    }

    private function actorForCheckoutAttempt(CheckoutPaymentAttempt $attempt): ?User
    {
        $attempt->loadMissing('customerProfile.user');

        return $attempt->customerProfile?->user;
    }

    /**
     * @return array<string, mixed>
     */
    private function sanitize(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $clean = [];
        foreach ($value as $key => $item) {
            if (is_string($key) && preg_match('/secret|password|token/i', $key) === 1) {
                continue;
            }

            if (is_array($item)) {
                $clean[$key] = $this->sanitize($item);

                continue;
            }

            if (is_scalar($item) || $item === null) {
                $clean[$key] = $item;
            }
        }

        return $clean;
    }
}
