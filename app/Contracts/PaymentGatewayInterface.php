<?php

namespace App\Contracts;

use App\Enums\OrderPaymentMethod;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderRefund;

interface PaymentGatewayInterface
{
    public function gatewayName(): string;

    public function isSandbox(): bool;

    /**
     * @param  array<string, mixed>  $options
     * @return array{
     *     status: string,
     *     gateway_order_id: ?string,
     *     gateway_payment_id: ?string,
     *     captured_amount_paise: int,
     *     failure_reason: ?string,
     *     raw_payload: array<string, mixed>
     * }
     */
    public function chargeOrder(
        Order $order,
        OrderPaymentMethod $method,
        int $amountPaise,
        string $idempotencyKey,
        array $options = [],
    ): array;

    /**
     * @param  array<string, mixed>  $options
     * @return array{
     *     status: string,
     *     gateway_refund_id: ?string,
     *     failure_reason: ?string,
     *     raw_payload: array<string, mixed>
     * }
     */
    public function refundPayment(
        OrderRefund $refund,
        OrderPayment $payment,
        string $idempotencyKey,
        array $options = [],
    ): array;

    /**
     * @return array{
     *     status: string,
     *     gateway_refund_id: ?string,
     *     failure_reason: ?string,
     *     raw_payload: array<string, mixed>
     * }
     */
    public function fetchRefundStatus(OrderRefund $refund): array;
}
