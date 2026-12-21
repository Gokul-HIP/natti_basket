<?php

namespace App\Services;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\OrderPaymentMethod;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderRefund;
use Illuminate\Support\Str;
use RuntimeException;

class SandboxPaymentGateway implements PaymentGatewayInterface
{
    public function __construct()
    {
        $this->guardTestingOnly();
    }

    public function gatewayName(): string
    {
        return 'sandbox';
    }

    public function isSandbox(): bool
    {
        return true;
    }

    public function chargeOrder(
        Order $order,
        OrderPaymentMethod $method,
        int $amountPaise,
        string $idempotencyKey,
        array $options = [],
    ): array {
        $this->guardTestingOnly();

        $simulate = (string) ($options['simulate'] ?? 'paid');
        $gatewayOrderId = 'sbx_ord_'.substr(hash('sha256', $order->order_code.'|'.$idempotencyKey), 0, 16);
        $gatewayPaymentId = (string) ($options['gateway_payment_id'] ?? ('sbx_pay_'.Str::lower(Str::random(14))));

        return match ($simulate) {
            'failed' => [
                'status' => 'failed',
                'gateway_order_id' => $gatewayOrderId,
                'gateway_payment_id' => null,
                'captured_amount_paise' => 0,
                'failure_reason' => (string) ($options['failure_reason'] ?? 'Sandbox payment declined by test simulation.'),
                'raw_payload' => [
                    'sandbox' => true,
                    'simulate' => 'failed',
                    'method' => $method->value,
                    'idempotency_key' => $idempotencyKey,
                ],
            ],
            'pending' => [
                'status' => 'pending',
                'gateway_order_id' => $gatewayOrderId,
                'gateway_payment_id' => null,
                'captured_amount_paise' => 0,
                'failure_reason' => null,
                'raw_payload' => [
                    'sandbox' => true,
                    'simulate' => 'pending',
                    'method' => $method->value,
                    'idempotency_key' => $idempotencyKey,
                ],
            ],
            'mismatch' => [
                'status' => 'paid',
                'gateway_order_id' => $gatewayOrderId,
                'gateway_payment_id' => $gatewayPaymentId,
                'captured_amount_paise' => (int) ($options['captured_amount_paise'] ?? max(1, $amountPaise - 10000)),
                'failure_reason' => null,
                'raw_payload' => [
                    'sandbox' => true,
                    'simulate' => 'mismatch',
                    'method' => $method->value,
                    'idempotency_key' => $idempotencyKey,
                ],
            ],
            default => [
                'status' => 'paid',
                'gateway_order_id' => $gatewayOrderId,
                'gateway_payment_id' => $gatewayPaymentId,
                'captured_amount_paise' => (int) ($options['captured_amount_paise'] ?? $amountPaise),
                'failure_reason' => null,
                'raw_payload' => [
                    'sandbox' => true,
                    'simulate' => 'paid',
                    'method' => $method->value,
                    'idempotency_key' => $idempotencyKey,
                ],
            ],
        };
    }

    public function refundPayment(
        OrderRefund $refund,
        OrderPayment $payment,
        string $idempotencyKey,
        array $options = [],
    ): array {
        $this->guardTestingOnly();

        $simulate = (string) ($options['simulate'] ?? 'processed');
        $gatewayRefundId = (string) ($options['gateway_refund_id'] ?? ('sbx_ref_'.Str::lower(Str::random(14))));

        return match ($simulate) {
            'failed' => [
                'status' => 'failed',
                'gateway_refund_id' => null,
                'failure_reason' => (string) ($options['failure_reason'] ?? 'Sandbox refund rejected by test simulation.'),
                'failure_code' => 'sandbox_declined',
                'raw_payload' => [
                    'sandbox' => true,
                    'simulate' => 'failed',
                    'refund_reference' => $refund->refund_reference,
                    'idempotency_key' => $idempotencyKey,
                ],
            ],
            'pending' => [
                'status' => 'pending',
                'gateway_refund_id' => $gatewayRefundId,
                'failure_reason' => null,
                'raw_payload' => [
                    'sandbox' => true,
                    'simulate' => 'pending',
                    'refund_reference' => $refund->refund_reference,
                    'idempotency_key' => $idempotencyKey,
                ],
            ],
            'uncertain', 'timeout' => [
                'status' => 'uncertain',
                'gateway_refund_id' => null,
                'failure_reason' => (string) ($options['failure_reason'] ?? 'Sandbox gateway timeout — refund status uncertain.'),
                'raw_payload' => [
                    'sandbox' => true,
                    'simulate' => $simulate,
                    'refund_reference' => $refund->refund_reference,
                    'idempotency_key' => $idempotencyKey,
                ],
            ],
            default => [
                'status' => 'processed',
                'gateway_refund_id' => $gatewayRefundId,
                'failure_reason' => null,
                'raw_payload' => [
                    'sandbox' => true,
                    'simulate' => 'processed',
                    'refund_reference' => $refund->refund_reference,
                    'payment_reference' => $payment->payment_reference,
                    'idempotency_key' => $idempotencyKey,
                ],
            ],
        };
    }

    public function fetchRefundStatus(OrderRefund $refund): array
    {
        $this->guardTestingOnly();

        return [
            'status' => 'processed',
            'gateway_refund_id' => $refund->gateway_refund_id ?? ('sbx_ref_rec_'.Str::lower(Str::random(10))),
            'failure_reason' => null,
            'raw_payload' => [
                'sandbox' => true,
                'reconciled' => true,
                'refund_reference' => $refund->refund_reference,
            ],
        ];
    }

    private function guardTestingOnly(): void
    {
        if (! app()->environment('testing')) {
            throw new RuntimeException('SandboxPaymentGateway is only permitted in the testing environment.');
        }
    }
}
