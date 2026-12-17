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
     * @return array{id: string, order_id: string, amount: int, currency: string, status: string}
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
                'raw_payload' => ['gateway' => 'razorpay'],
            ];
        }

        try {
            $response = $this->http()->post($this->endpoint('/payments/'.$paymentId.'/refund'), [
                'amount' => (int) $refund->amount_paise,
                'notes' => [
                    'refund_reference' => $refund->refund_reference,
                    'idempotency_key' => $idempotencyKey,
                ],
            ]);
        } catch (ConnectionException) {
            return [
                'status' => 'uncertain',
                'gateway_refund_id' => null,
                'failure_reason' => 'Razorpay refund request did not complete.',
                'raw_payload' => ['gateway' => 'razorpay'],
            ];
        }

        $body = $response->json();
        if (! $response->successful() || ! is_array($body)) {
            return [
                'status' => 'failed',
                'gateway_refund_id' => null,
                'failure_reason' => 'Razorpay refund was not accepted.',
                'raw_payload' => ['gateway' => 'razorpay'],
            ];
        }

        return [
            'status' => 'processed',
            'gateway_refund_id' => isset($body['id']) ? (string) $body['id'] : null,
            'failure_reason' => null,
            'raw_payload' => [
                'gateway' => 'razorpay',
                'id' => $body['id'] ?? null,
                'status' => $body['status'] ?? null,
                'amount' => $body['amount'] ?? null,
            ],
        ];
    }

    public function fetchRefundStatus(OrderRefund $refund): array
    {
        $refundId = (string) $refund->gateway_refund_id;
        if ($refundId === '') {
            return [
                'status' => 'uncertain',
                'gateway_refund_id' => null,
                'failure_reason' => 'Missing gateway refund id.',
                'raw_payload' => ['gateway' => 'razorpay'],
            ];
        }

        try {
            $response = $this->http()->get($this->endpoint('/refunds/'.$refundId));
        } catch (ConnectionException) {
            return [
                'status' => 'uncertain',
                'gateway_refund_id' => $refundId,
                'failure_reason' => 'Razorpay refund status could not be read.',
                'raw_payload' => ['gateway' => 'razorpay'],
            ];
        }

        $body = $response->json();
        if (! $response->successful() || ! is_array($body)) {
            return [
                'status' => 'failed',
                'gateway_refund_id' => $refundId,
                'failure_reason' => 'Razorpay refund status was not available.',
                'raw_payload' => ['gateway' => 'razorpay'],
            ];
        }

        $status = (string) ($body['status'] ?? '');

        return [
            'status' => $status === 'processed' ? 'processed' : 'uncertain',
            'gateway_refund_id' => (string) ($body['id'] ?? $refundId),
            'failure_reason' => null,
            'raw_payload' => [
                'gateway' => 'razorpay',
                'id' => $body['id'] ?? null,
                'status' => $status,
            ],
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
