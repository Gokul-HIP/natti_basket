<?php

namespace App\Services;

use App\Enums\OrderPaymentMethod;
use App\Enums\OrderPaymentRecordStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\RazorpayPaymentStatus;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\RazorpayPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StorefrontPaymentService
{
    public function __construct(
        private readonly RazorpayPaymentGateway $gateway,
        private readonly OrderPaymentService $payments,
        private readonly CodeSequenceService $sequences,
    ) {}

    /**
     * @return array{attempt: RazorpayPayment, key_id: string}
     */
    public function initiate(User $customer, Order $order, OrderPaymentMethod $method, string $idempotencyKey): array
    {
        $this->assertOwnsStorefrontOrder($customer, $order);
        $cleanKey = trim($idempotencyKey);
        if ($cleanKey === '' || strlen($cleanKey) > 64) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'A valid payment idempotency key is required.',
            ]);
        }

        $attempt = DB::transaction(function () use ($customer, $order, $method, $cleanKey): RazorpayPayment {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertPayable($locked);

            $existing = RazorpayPayment::query()
                ->where('order_id', $locked->id)
                ->where('idempotency_key', $cleanKey)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if ((int) $existing->amount_paise !== (int) $locked->payable_amount_paise) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'Idempotency key already used with a different amount.',
                    ]);
                }

                return $existing;
            }

            $attemptNo = (int) RazorpayPayment::query()->where('order_id', $locked->id)->max('attempt_no') + 1;
            $payloadHash = hash('sha256', (string) json_encode([
                'order_id' => $locked->id,
                'method' => $method->value,
                'amount_paise' => (int) $locked->payable_amount_paise,
            ]));

            $payment = OrderPayment::query()->create([
                'payment_reference' => $this->sequences->nextCode('payment_reference', 'NB-PAY-', 5),
                'order_id' => $locked->id,
                'payment_method' => $method,
                'gateway' => 'razorpay',
                'is_sandbox' => false,
                'status' => OrderPaymentRecordStatus::Initiated,
                'expected_amount_paise' => $locked->payable_amount_paise,
                'captured_amount_paise' => 0,
                'idempotency_key' => $cleanKey,
                'payload_hash' => $payloadHash,
                'created_by' => $customer->id,
            ]);

            $remote = $this->gateway->createRemoteOrder(
                $locked,
                (int) $locked->payable_amount_paise,
                $locked->order_code.'-'.$attemptNo,
            );

            return RazorpayPayment::query()->create([
                'order_id' => $locked->id,
                'order_payment_id' => $payment->id,
                'attempt_no' => $attemptNo,
                'attempt_reference' => 'attempt-'.$attemptNo,
                'razorpay_order_id' => $remote['id'],
                'amount_paise' => (int) $locked->payable_amount_paise,
                'currency' => 'INR',
                'status' => RazorpayPaymentStatus::Initiated,
                'is_winning_capture' => false,
                'idempotency_key' => $cleanKey,
                'gateway_response_snapshot' => [
                    'id' => $remote['id'],
                    'amount' => $remote['amount'],
                    'currency' => $remote['currency'],
                ],
            ]);
        }, 5);

        return [
            'attempt' => $attempt,
            'key_id' => $this->gateway->publishableKeyId(),
        ];
    }

    public function confirmSignature(
        User $customer,
        Order $order,
        string $razorpayOrderId,
        string $razorpayPaymentId,
        string $signature,
    ): string {
        $this->assertOwnsStorefrontOrder($customer, $order);

        if (! $this->gateway->verifyPaymentSignature($razorpayOrderId, $razorpayPaymentId, $signature)) {
            throw ValidationException::withMessages([
                'payment' => 'Payment signature could not be verified.',
            ]);
        }

        $attempt = RazorpayPayment::query()
            ->where('order_id', $order->id)
            ->where('razorpay_order_id', $razorpayOrderId)
            ->first();

        if ($attempt === null) {
            throw ValidationException::withMessages([
                'payment' => 'Payment attempt was not found for this order.',
            ]);
        }

        $remote = $this->gateway->fetchPayment($razorpayPaymentId);
        if ($remote['order_id'] !== $razorpayOrderId || $remote['id'] !== $razorpayPaymentId) {
            throw ValidationException::withMessages([
                'payment' => 'Payment does not belong to this checkout attempt.',
            ]);
        }

        if ($remote['status'] !== 'captured') {
            throw ValidationException::withMessages([
                'payment' => 'Payment is not captured yet.',
            ]);
        }

        return $this->payments->acceptVerifiedCapture(
            $customer,
            $attempt,
            $razorpayPaymentId,
            $remote['amount'],
            $remote['currency'],
            $remote,
            'signature',
        );
    }

    private function assertOwnsStorefrontOrder(User $customer, Order $order): void
    {
        $profileId = $customer->customerProfile?->id;
        if ($profileId === null || (int) $order->customer_profile_id !== (int) $profileId) {
            throw ValidationException::withMessages([
                'order' => 'You can only pay for your own order.',
            ]);
        }

        if ($order->source_channel !== 'storefront') {
            throw ValidationException::withMessages([
                'order' => 'Checkout payment is only available for storefront orders.',
            ]);
        }
    }

    private function assertPayable(Order $order): void
    {
        if (in_array($order->payment_status, [
            OrderPaymentStatus::Paid,
            OrderPaymentStatus::PartiallyRefunded,
            OrderPaymentStatus::Refunded,
        ], true)) {
            throw ValidationException::withMessages([
                'payment' => 'Order already has a captured payment and cannot be charged again.',
            ]);
        }

        if (in_array($order->order_status, [
            OrderStatus::Cancelled,
            OrderStatus::Completed,
            OrderStatus::ReturnPending,
            OrderStatus::ReturnedToStore,
        ], true)) {
            throw ValidationException::withMessages([
                'payment' => 'Cannot accept payment for a cancelled or terminal order.',
            ]);
        }
    }
}
