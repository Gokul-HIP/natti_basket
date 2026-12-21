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
     * Status is one of: processed, pending (accepted, not settled), failed (the gateway
     * definitively refused; no refund exists), uncertain (timeout / 5xx / unknown).
     *
     * @param  array<string, mixed>  $options
     * @return array{
     *     status: string,
     *     gateway_refund_id: ?string,
     *     failure_reason: ?string,
     *     failure_code?: ?string,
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
     * Looks the refund up by gateway refund id, or by our refund reference when the id is
     * unknown. Status is processed, pending, failed, not_found (the gateway confirmed no
     * refund exists for this reference) or uncertain (the lookup itself did not complete).
     *
     * @return array{
     *     status: string,
     *     gateway_refund_id: ?string,
     *     failure_reason: ?string,
     *     failure_code?: ?string,
     *     raw_payload: array<string, mixed>
     * }
     */
    public function fetchRefundStatus(OrderRefund $refund): array;
}
