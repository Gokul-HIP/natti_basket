<?php

namespace App\Services;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\OrderPaymentMethod;
use App\Enums\RazorpayPaymentStatus;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderRefund;
use App\Models\RazorpayPayment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class RazorpayPaymentGateway implements PaymentGatewayInterface
{
    private readonly string $keyId;

    private readonly string $keySecret;

    private readonly string $webhookSecret;

    private readonly string $baseUrl;

    public function __construct()
    {
        $keyId = trim((string) config('payment.razorpay.key_id'));
        $keySecret = trim((string) config('payment.razorpay.key_secret'));
        $webhookSecret = trim((string) config('payment.razorpay.webhook_secret'));

        // Key id + secret are required to create orders and verify browser signatures.
        // Webhook secret is required only when processing webhooks (see verifyWebhookSignature).
        if ($keyId === '' || $keySecret === '') {
            throw new RuntimeException('Razorpay credentials are not configured. Set RAZORPAY_KEY_ID/RAZORPAY_KEY_SECRET (or RAZORPAY_KEY/RAZORPAY_SECRET).');
        }

        if (app()->environment('production') && $webhookSecret === '') {
            throw new RuntimeException('Production Razorpay requires RAZORPAY_WEBHOOK_SECRET.');
        }

        $this->keyId = $keyId;
        $this->keySecret = $keySecret;
        $this->webhookSecret = $webhookSecret;
        $this->baseUrl = rtrim((string) config('payment.razorpay.base_url'), '/');
    }

    public function gatewayName(): string
    {
        return 'razorpay';
    }

    public function isSandbox(): bool
    {
        return false;
    }

    public function publishableKeyId(): string
    {
        return $this->keyId;
    }

    public function verifyPaymentSignature(string $razorpayOrderId, string $razorpayPaymentId, string $signature): bool
    {
        if ($razorpayOrderId === '' || $razorpayPaymentId === '' || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $razorpayOrderId.'|'.$razorpayPaymentId, $this->keySecret);

        return hash_equals($expected, $signature);
    }

    public function verifyWebhookSignature(string $rawBody, string $signature): bool
    {
        if ($this->webhookSecret === '') {
            throw new RuntimeException('Razorpay webhook secret is not configured. Set RAZORPAY_WEBHOOK_SECRET.');
        }

        if ($rawBody === '' || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $this->webhookSecret);

        return hash_equals($expected, $signature);
    }

    /**
     * @return array{id: string, amount: int, currency: string}
     */
    public function createRemoteOrder(Order $order, int $amountPaise, string $receipt): array
    {
        return $this->createRemoteOrderByAmount(
            $amountPaise,
            $receipt,
            ['order_code' => $order->order_code],
        );
    }

    /**
     * Create a Razorpay order before a NaatiBasket commerce order exists.
     *
     * @param  array<string, scalar|null>  $notes
     * @return array{id: string, amount: int, currency: string}
     */
    public function createRemoteOrderByAmount(int $amountPaise, string $receipt, array $notes = []): array
    {
        try {
            $response = $this->http()->post($this->endpoint('/orders'), [
                'amount' => $amountPaise,
                'currency' => 'INR',
                'receipt' => substr($receipt, 0, 40),
                'notes' => $notes,
            ]);
        } catch (ConnectionException $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'payment' => 'Unable to start the payment. Please try again.',
            ]);
        }

        if (! $response->successful()) {
            throw ValidationException::withMessages([
                'payment' => 'Unable to start the payment. Please try again.',
            ]);
        }

        $body = $response->json();
        $id = is_array($body) ? (string) ($body['id'] ?? '') : '';
        $amount = is_array($body) ? (int) ($body['amount'] ?? 0) : 0;
        $currency = is_array($body) ? strtoupper((string) ($body['currency'] ?? '')) : '';

        if ($id === '' || $amount !== $amountPaise || $currency !== 'INR') {
            throw ValidationException::withMessages([
                'payment' => 'Payment provider returned an unexpected order.',
            ]);
        }

        return [
            'id' => $id,
            'amount' => $amount,
            'currency' => $currency,
        ];
    }

    /**
     * @return array{id: string, order_id: string, amount: int, currency: string, status: string, method: ?string}
     */
    public function fetchPayment(string $razorpayPaymentId): array
    {
        $response = $this->http()->get($this->endpoint('/payments/'.$razorpayPaymentId));

        if (! $response->successful()) {
            throw ValidationException::withMessages([
                'payment' => 'Payment could not be confirmed with the provider.',
            ]);
        }

        $body = $response->json();
        if (! is_array($body)) {
            throw ValidationException::withMessages([
                'payment' => 'Payment could not be confirmed with the provider.',
            ]);
        }

        return [
            'id' => (string) ($body['id'] ?? ''),
            'order_id' => (string) ($body['order_id'] ?? ''),
            'amount' => (int) ($body['amount'] ?? 0),
            'currency' => strtoupper((string) ($body['currency'] ?? '')),
            'status' => (string) ($body['status'] ?? ''),
            'method' => isset($body['method']) && is_string($body['method']) ? $body['method'] : null,
        ];
    }

    public function refundCapturedPayment(string $razorpayPaymentId, int $amountPaise): ?string
    {
        $response = $this->http()->post($this->endpoint('/payments/'.$razorpayPaymentId.'/refund'), [
            'amount' => $amountPaise,
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Razorpay refund request was not accepted.');
        }

        $body = $response->json();

        return is_array($body) && isset($body['id']) ? (string) $body['id'] : null;
    }

    public function chargeOrder(
        Order $order,
        OrderPaymentMethod $method,
        int $amountPaise,
        string $idempotencyKey,
        array $options = [],
    ): array {
        $remote = $this->createRemoteOrder($order, $amountPaise, $order->order_code.'-'.$idempotencyKey);
        $localId = null;

        if (! empty($options['order_payment_id'])) {
            $attemptNo = (int) RazorpayPayment::query()->where('order_id', $order->id)->max('attempt_no') + 1;
            $row = RazorpayPayment::query()->create([
                'order_id' => $order->id,
                'order_payment_id' => (int) $options['order_payment_id'],
                'attempt_no' => $attemptNo,
                'attempt_reference' => 'attempt-'.$attemptNo,
                'razorpay_order_id' => $remote['id'],
                'amount_paise' => $amountPaise,
                'currency' => 'INR',
                'status' => RazorpayPaymentStatus::Pending,
                'is_winning_capture' => false,
                'idempotency_key' => substr($idempotencyKey, 0, 64),
                'gateway_response_snapshot' => [
                    'id' => $remote['id'],
                    'amount' => $remote['amount'],
                    'currency' => $remote['currency'],
                ],
            ]);
            $localId = $row->id;
        }

        return [
            'status' => 'pending',
            'gateway_order_id' => $remote['id'],
            'gateway_payment_id' => null,
            'captured_amount_paise' => 0,
            'failure_reason' => null,
            'raw_payload' => [
                'gateway' => 'razorpay',
                'razorpay_order_id' => $remote['id'],
                'razorpay_payment_row_id' => $localId,
                'method' => $method->value,
            ],
        ];
    }

    public function refundPayment(
        OrderRefund $refund,
        OrderPayment $payment,
        string $idempotencyKey,
        array $options = [],
    ): array {
        $paymentId = (string) $payment->gateway_payment_id;
        if ($paymentId === '') {
            return [
                'status' => 'failed',
                'gateway_refund_id' => null,
                'failure_reason' => 'Missing gateway payment id.',
                'failure_code' => 'missing_gateway_payment_id',
                'raw_payload' => ['gateway' => 'razorpay'],
            ];
        }

        try {
            $response = $this->http()
                ->withHeaders(['X-Refund-Idempotency' => $idempotencyKey])
                ->post($this->endpoint('/payments/'.$paymentId.'/refund'), [
                    'amount' => (int) $refund->amount_paise,
                    'notes' => [
                        'refund_reference' => $refund->refund_reference,
                        'idempotency_key' => $idempotencyKey,
                    ],
                ]);
        } catch (Throwable $exception) {
            report($exception);

            return $this->uncertainRefund(null, 'Razorpay refund request did not complete.');
        }

        $body = $response->json();

        if ($response->successful()) {
            if (! is_array($body) || (string) ($body['id'] ?? '') === '') {
                return $this->uncertainRefund(null, 'Razorpay accepted the refund without a refund id.');
            }

            return $this->refundEntityResult($body);
        }

        // 5xx, 409 (conflicting concurrent request) and unknown codes may still create a refund.
        if ($response->serverError() || $response->status() === 409 || ! $response->clientError()) {
            return $this->uncertainRefund(null, 'Razorpay refund outcome is unknown (HTTP '.$response->status().').');
        }

        $error = is_array($body) && is_array($body['error'] ?? null) ? $body['error'] : [];

        return [
            'status' => 'failed',
            'gateway_refund_id' => null,
            'failure_reason' => substr((string) ($error['description'] ?? 'Razorpay refund was not accepted.'), 0, 255),
            'failure_code' => substr((string) ($error['code'] ?? 'http_'.$response->status()), 0, 64),
            'raw_payload' => [
                'gateway' => 'razorpay',
                'http_status' => $response->status(),
                'error_code' => $error['code'] ?? null,
                'error_reason' => $error['reason'] ?? null,
            ],
        ];
    }

    public function fetchRefundStatus(OrderRefund $refund): array
    {
        $refundId = (string) $refund->gateway_refund_id;

        if ($refundId !== '') {
            try {
                $response = $this->http()->get($this->endpoint('/refunds/'.$refundId));
            } catch (Throwable $exception) {
                report($exception);

                return $this->uncertainRefund($refundId, 'Razorpay refund status could not be read.');
            }

            $body = $response->json();
            if (! $response->successful() || ! is_array($body)) {
                return $this->uncertainRefund($refundId, 'Razorpay refund status was not available (HTTP '.$response->status().').');
            }

            return $this->refundEntityResult($body);
        }

        $paymentId = (string) $refund->payment?->gateway_payment_id;
        if ($paymentId === '') {
            return $this->uncertainRefund(null, 'Missing gateway payment id for refund lookup.');
        }

        try {
            $response = $this->http()->get($this->endpoint('/payments/'.$paymentId.'/refunds'), ['count' => 100]);
        } catch (Throwable $exception) {
            report($exception);

            return $this->uncertainRefund(null, 'Razorpay refund list could not be read.');
        }

        $body = $response->json();
        if (! $response->successful() || ! is_array($body) || ! is_array($body['items'] ?? null)) {
            return $this->uncertainRefund(null, 'Razorpay refund list was not available (HTTP '.$response->status().').');
        }

        $matches = array_values(array_filter(
            $body['items'],
            static fn (mixed $item): bool => is_array($item)
                && is_array($item['notes'] ?? null)
                && ($item['notes']['refund_reference'] ?? null) === $refund->refund_reference,
        ));

        if ($matches === []) {
            return [
                'status' => 'not_found',
                'gateway_refund_id' => null,
                'failure_reason' => 'Razorpay has no refund for this reference.',
                'failure_code' => 'gateway_not_found',
                'raw_payload' => ['gateway' => 'razorpay', 'listed' => count($body['items'])],
            ];
        }

        usort($matches, static fn (array $a, array $b): int => self::refundStatusRank($a) <=> self::refundStatusRank($b));
        $result = $this->refundEntityResult($matches[0]);
        $result['raw_payload']['matches'] = count($matches);

        return $result;
    }

    /**
     * @param  array<string, mixed>  $entity
     * @return array{status: string, gateway_refund_id: ?string, failure_reason: ?string, failure_code: ?string, raw_payload: array<string, mixed>}
     */
    public function refundEntityResult(array $entity): array
    {
        $gatewayStatus = (string) ($entity['status'] ?? '');

        $status = match ($gatewayStatus) {
            'processed' => 'processed',
            'pending', 'created' => 'pending',
            'failed' => 'failed',
            default => 'uncertain',
        };

        return [
            'status' => $status,
            'gateway_refund_id' => (string) ($entity['id'] ?? '') !== '' ? (string) $entity['id'] : null,
            'failure_reason' => $status === 'failed' ? 'Razorpay reported the refund as failed.' : null,
            'failure_code' => $status === 'failed' ? 'gateway_refund_failed' : null,
            'raw_payload' => [
                'gateway' => 'razorpay',
                'id' => $entity['id'] ?? null,
                'status' => $gatewayStatus,
                'amount' => $entity['amount'] ?? null,
                'speed_processed' => $entity['speed_processed'] ?? null,
            ],
        ];
    }

    /**
     * Processed first, then pending, so a duplicate lookup always prefers the refund that moved money.
     *
     * @param  array<string, mixed>  $entity
     */
    private static function refundStatusRank(array $entity): int
    {
        return match ((string) ($entity['status'] ?? '')) {
            'processed' => 0,
            'pending', 'created' => 1,
            default => 2,
        };
    }

    /**
     * @return array{status: string, gateway_refund_id: ?string, failure_reason: string, failure_code: ?string, raw_payload: array<string, mixed>}
     */
    private function uncertainRefund(?string $gatewayRefundId, string $reason): array
    {
        return [
            'status' => 'uncertain',
            'gateway_refund_id' => $gatewayRefundId,
            'failure_reason' => $reason,
            'failure_code' => null,
            'raw_payload' => ['gateway' => 'razorpay'],
        ];
    }

    private function http(): PendingRequest
    {
        return Http::withBasicAuth($this->keyId, $this->keySecret)
            ->connectTimeout(3)
            ->timeout(10)
            ->acceptJson();
    }

    private function endpoint(string $path): string
    {
        return $this->baseUrl.'/'.ltrim($path, '/');
    }
}
