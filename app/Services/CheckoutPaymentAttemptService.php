<?php

namespace App\Services;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\AdminNotificationType;
use App\Enums\CheckoutPaymentAttemptStatus;
use App\Enums\CouponRedemptionStatus;
use App\Enums\DeliverySlot;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderPaymentRecordStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderRefundStatus;
use App\Enums\OrderStatus;
use App\Enums\RazorpayPaymentStatus;
use App\Enums\WalletTransactionSource;
use App\Events\AdminOperationalAlertOccurred;
use App\Events\CheckoutOrderPaid;
use App\Exceptions\CartStockException;
use App\Exceptions\InsufficientWalletBalanceException;
use App\Models\Cart;
use App\Models\CartGiftClaim;
use App\Models\CartItem;
use App\Models\CartWeeklyBasketLine;
use App\Models\CheckoutPaymentAttempt;
use App\Models\CouponRedemption;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderPaymentEvent;
use App\Models\RazorpayPayment;
use App\Models\User;
use App\Support\ServiceabilityQuery;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class CheckoutPaymentAttemptService
{
    /** Razorpay will not create an order below this amount. */
    public const MINIMUM_GATEWAY_CHARGE_PAISE = 100;

    /** failure_code stored on an attempt whose capture was voided because the final payable changed. */
    public const FAILURE_PAYABLE_AMOUNT_CHANGED = 'payable_amount_changed';

    /** failure_code stored when a verified capture could not become an order (stock, address, cart changed). */
    public const FAILURE_ORDER_NOT_CREATED = 'order_creation_failed';

    /** failure_code noted on a completed attempt whose order could not reserve stock (refund requested). */
    public const FAILURE_RESERVATION_FAILED = 'reservation_failed';

    /** failure_code stored when a verified capture arrived for an attempt that was already replaced. */
    public const FAILURE_SUPERSEDED_CAPTURE = 'superseded_capture';

    /** Attempts whose captured money is being returned without an order. */
    public const UNFULFILLED_FAILURE_CODES = [
        self::FAILURE_ORDER_NOT_CREATED,
        self::FAILURE_SUPERSEDED_CAPTURE,
    ];

    public function __construct(
        private readonly CartService $carts,
        private readonly CartGiftService $gifts,
        private readonly StorefrontCartPromotionService $promotions,
        private readonly SystemSettingService $settings,
        private readonly CodeSequenceService $sequences,
        private readonly PaymentGatewayInterface $gateway,
        private readonly StorefrontCheckoutService $checkout,
        private readonly OrderPaymentService $payments,
        private readonly OrderLifecycleService $lifecycle,
        private readonly AuditLogger $auditLogger,
        private readonly WalletService $wallets,
    ) {}

    private function razorpay(): RazorpayPaymentGateway
    {
        return app(RazorpayPaymentGateway::class);
    }

    /**
     * Validate checkout and open a pre-order Razorpay attempt. Never creates an orders row.
     *
     * @param  array{
     *     customer_address_id: int,
     *     scheduled_delivery_date: string,
     *     delivery_slot: string,
     *     delivery_instructions?: ?string,
     *     payment_method: string,
     *     idempotency_key: string,
     *     coupon_code?: string|null,
     *     use_wallet?: bool
     * }  $data
     * @return array{attempt: CheckoutPaymentAttempt, key_id: string}
     */
    public function initiate(User $customerUser, array $data): array
    {
        $prepared = $this->prepareCheckout($customerUser, $data);
        $cleanKey = $prepared['idempotency_key'];

        $existing = CheckoutPaymentAttempt::query()
            ->where('cart_id', $prepared['cart']->id)
            ->where('idempotency_key', $cleanKey)
            ->first();

        if ($existing !== null) {
            if ((int) $existing->wallet_paise !== (int) $prepared['wallet_paise']
                && (int) $existing->amount_paise + (int) $existing->wallet_paise === (int) $prepared['payable_amount_paise']) {
                throw InsufficientWalletBalanceException::balanceChanged();
            }

            if ((int) $existing->amount_paise !== (int) $prepared['gateway_amount_paise']
                || (int) $existing->wallet_paise !== (int) $prepared['wallet_paise']
                || $existing->cart_fingerprint !== $prepared['cart_fingerprint']) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'Idempotency key already used with a different checkout.',
                ]);
            }

            if ($existing->status === CheckoutPaymentAttemptStatus::Completed && $existing->order_id !== null) {
                throw ValidationException::withMessages([
                    'payment' => 'This checkout payment was already completed.',
                ]);
            }

            return [
                'attempt' => $existing,
                'key_id' => $this->publishableKeyId(),
            ];
        }

        $this->supersedeOpenAttemptsForCart((int) $prepared['cart']->id, exceptIdempotencyKey: $cleanKey);

        $publicReference = $this->sequences->nextCode('checkout_payment_attempt', 'NB-PAYATT-', 5);
        $receipt = substr($publicReference, 0, 40);

        $remoteOrderId = null;
        $gatewaySnapshot = null;

        if ($prepared['gateway_amount_paise'] === 0) {
            // The wallet covers the whole order: no gateway order exists and none is needed.
            $gatewaySnapshot = ['wallet_only' => true];
        } elseif ($this->gateway->isSandbox()) {
            $remoteOrderId = 'sandbox_order_'.substr(hash('sha256', $publicReference.'|'.$cleanKey), 0, 24);
            $gatewaySnapshot = [
                'id' => $remoteOrderId,
                'amount' => $prepared['gateway_amount_paise'],
                'currency' => 'INR',
                'sandbox' => true,
            ];
        } else {
            $remote = $this->razorpay()->createRemoteOrderByAmount(
                $prepared['gateway_amount_paise'],
                $receipt,
                [
                    'public_reference' => $publicReference,
                    'cart_id' => (string) $prepared['cart']->id,
                ],
            );
            $remoteOrderId = $remote['id'];
            $gatewaySnapshot = $remote;
        }

        try {
            $attempt = CheckoutPaymentAttempt::query()->create([
                'public_reference' => $publicReference,
                'customer_profile_id' => $prepared['profile']->id,
                'cart_id' => $prepared['cart']->id,
                'customer_address_id' => $prepared['address']->id,
                'scheduled_delivery_date' => $prepared['delivery_date']->toDateString(),
                'delivery_slot' => $prepared['slot']->value,
                'delivery_instructions' => $prepared['instructions'],
                'payment_method' => $prepared['method']->value,
                'entered_coupon_code' => $prepared['entered_coupon_code'],
                'cart_fingerprint' => $prepared['cart_fingerprint'],
                'pricing_snapshot' => $prepared['pricing_snapshot'],
                'checkout_snapshot' => $prepared['checkout_snapshot'],
                'razorpay_order_id' => $remoteOrderId,
                'amount_paise' => $prepared['gateway_amount_paise'],
                'wallet_paise' => $prepared['wallet_paise'],
                'currency' => 'INR',
                'status' => CheckoutPaymentAttemptStatus::Initiated,
                'idempotency_key' => $cleanKey,
                'gateway_response_snapshot' => $gatewaySnapshot,
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            $replay = CheckoutPaymentAttempt::query()
                ->where('cart_id', $prepared['cart']->id)
                ->where('idempotency_key', $cleanKey)
                ->first();

            if ($replay !== null) {
                return [
                    'attempt' => $replay,
                    'key_id' => $this->publishableKeyId(),
                ];
            }

            throw $exception;
        }

        return [
            'attempt' => $attempt,
            'key_id' => $this->publishableKeyId(),
        ];
    }

    /**
     * Sandbox / immediate settle: create attempt then create the real order after a synthetic capture.
     *
     * @param  array{
     *     customer_address_id: int,
     *     scheduled_delivery_date: string,
     *     delivery_slot: string,
     *     delivery_instructions?: ?string,
     *     payment_method: string,
     *     idempotency_key: string,
     *     coupon_code?: string|null,
     *     use_wallet?: bool
     * }  $data
     */
    public function initiateAndCompleteSandbox(User $customerUser, array $data): Order
    {
        if (! app()->environment('testing') || ! $this->gateway->isSandbox()) {
            throw new RuntimeException('Sandbox checkout is only permitted in the testing environment.');
        }

        $started = $this->initiate($customerUser, $data);
        $attempt = $started['attempt'];
        $paymentId = (int) $attempt->amount_paise > 0
            ? 'sandbox_pay_'.substr(hash('sha256', $attempt->public_reference.'|pay'), 0, 24)
            : '';

        $outcome = $this->acceptVerifiedCapture(
            $customerUser,
            $attempt,
            $paymentId,
            (int) $attempt->amount_paise,
            'INR',
            ['id' => $paymentId, 'status' => 'captured', 'sandbox' => true],
            $paymentId === '' ? 'wallet' : 'signature',
        );

        if ($outcome['order'] === null) {
            throw ValidationException::withMessages([
                'payment' => $outcome['outcome'] === 'repriced'
                    ? 'Prices changed while your payment was being processed. The amount paid is being refunded and your cart is unchanged.'
                    : 'Sandbox payment could not complete the order.',
            ]);
        }

        return $outcome['order'];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array{outcome: string, order: ?Order}
     */
    public function acceptVerifiedCapture(
        User $actor,
        CheckoutPaymentAttempt $attempt,
        string $razorpayPaymentId,
        int $capturedPaise,
        string $currency,
        array $snapshot,
        string $verifiedVia,
    ): array {
        $razorpayPaymentId = trim($razorpayPaymentId);
        if ($razorpayPaymentId === '' && $capturedPaise > 0) {
            throw ValidationException::withMessages([
                'payment' => 'A Razorpay payment id is required.',
            ]);
        }

        try {
            $result = DB::transaction(function () use (
                $actor,
                $attempt,
                $razorpayPaymentId,
                $capturedPaise,
                $currency,
                $snapshot,
                $verifiedVia,
            ): array {
                $locked = CheckoutPaymentAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();

                if ($locked->status === CheckoutPaymentAttemptStatus::Completed && $locked->order_id !== null) {
                    $order = Order::query()->whereKey($locked->order_id)->first();

                    return ['outcome' => 'duplicate', 'order' => $order, 'auto_refund' => false, 'payment' => null];
                }

                // A capture already voided for a pricing change: never re-place the order or queue a second refund.
                if ($locked->failure_code === self::FAILURE_PAYABLE_AMOUNT_CHANGED) {
                    return [
                        'outcome' => 'repriced_duplicate',
                        'order' => null,
                        'voided_order' => $locked->order_id !== null ? Order::query()->find($locked->order_id) : null,
                        'auto_refund' => false,
                        'payment' => OrderPayment::query()->where('idempotency_key', 'capture-'.$locked->public_reference)->first(),
                    ];
                }

                // A capture already recorded as unfulfilled: never place an order, never queue a second refund.
                if (in_array($locked->failure_code, self::UNFULFILLED_FAILURE_CODES, true)) {
                    return ['outcome' => 'unfulfilled', 'order' => null, 'auto_refund' => false, 'payment' => null, 'unfulfilled' => true];
                }

                // Money was captured for a checkout that was replaced (cart changed): it cannot become an
                // order, so it is recorded and returned instead of being dropped silently.
                if ($locked->status === CheckoutPaymentAttemptStatus::Superseded) {
                    return $this->recordCaptureWithoutOrder(
                        $locked,
                        $razorpayPaymentId,
                        $capturedPaise,
                        $snapshot,
                        self::FAILURE_SUPERSEDED_CAPTURE,
                        'Payment arrived after this checkout was replaced by a newer one.',
                    );
                }

                if (strtoupper($currency) !== 'INR' || $capturedPaise !== (int) $locked->amount_paise) {
                    $locked->update([
                        'status' => CheckoutPaymentAttemptStatus::Failed,
                        'failed_at' => now(),
                        'failure_code' => 'amount_mismatch',
                        'failure_message' => 'Captured amount did not match checkout attempt.',
                        'razorpay_payment_id' => $razorpayPaymentId,
                        'gateway_response_snapshot' => $snapshot,
                    ]);

                    return ['outcome' => 'mismatch', 'order' => null, 'auto_refund' => false, 'payment' => null];
                }

                $customerUser = $this->customerUserFor($locked);
                $walletPaise = (int) $locked->wallet_paise;

                // Placing the order and spending the wallet share one savepoint: if the balance changed since
                // checkout began, the order is rolled back and the capture is returned like any unfulfilled one.
                try {
                    $placed = DB::transaction(function () use ($locked, $customerUser, $capturedPaise, $walletPaise): array {
                        $order = $this->checkout->placeStorefrontOrder($customerUser, [
                            'customer_address_id' => (int) $locked->customer_address_id,
                            'scheduled_delivery_date' => $locked->scheduled_delivery_date?->toDateString() ?? (string) $locked->scheduled_delivery_date,
                            'delivery_slot' => $locked->delivery_slot instanceof DeliverySlot
                                ? $locked->delivery_slot->value
                                : (string) $locked->delivery_slot,
                            'delivery_instructions' => $locked->delivery_instructions,
                            'idempotency_key' => 'paid-'.$locked->public_reference,
                            'coupon_code' => $locked->entered_coupon_code,
                            'wallet_paise' => $walletPaise,
                        ]);

                        // The order is repriced live above. It may only become paid when that final
                        // server-calculated amount equals what the customer authorised: the verified capture plus the wallet share.
                        $priceMatches = (int) $order->payable_amount_paise === $capturedPaise + $walletPaise
                            && (int) $order->wallet_paise === $walletPaise;

                        if (! $priceMatches && $capturedPaise === 0) {
                            throw ValidationException::withMessages([
                                'cart' => 'Prices changed while you were checking out. Please review your cart and try again.',
                            ]);
                        }

                        if ($priceMatches && $walletPaise > 0) {
                            $this->wallets->debit(
                                $customerUser,
                                $walletPaise,
                                WalletTransactionSource::OrderPayment,
                                'wallet-order-'.$locked->public_reference,
                                "Paid for order {$order->order_code}",
                                $order,
                            );
                        }

                        return ['order' => $order, 'price_matches' => $priceMatches];
                    });
                    $order = $placed['order'];
                } catch (ValidationException $exception) {
                    // The order transaction has already rolled back to its savepoint. The money is
                    // captured, so record that fact and return it rather than losing it.
                    return $this->recordCaptureWithoutOrder(
                        $locked,
                        $razorpayPaymentId,
                        $capturedPaise,
                        $snapshot,
                        self::FAILURE_ORDER_NOT_CREATED,
                        ($exception instanceof CartStockException ? 'Insufficient stock after payment: ' : '')
                            .(collect($exception->errors())->flatten()->first() ?? 'The order could not be created after payment.'),
                    );
                }

                if (! $placed['price_matches']) {
                    return $this->voidOrderForCapturedAmountMismatch(
                        $actor,
                        $locked,
                        $order,
                        $razorpayPaymentId,
                        $capturedPaise,
                        $snapshot,
                        $verifiedVia,
                    );
                }

                $method = $capturedPaise > 0
                    ? $this->capturedPaymentMethod($locked, $snapshot)
                    : OrderPaymentMethod::Wallet;

                // The wallet tender is recorded first so the gateway payment stays the newest payment row.
                $walletPayment = null;
                if ($walletPaise > 0) {
                    $walletPayment = OrderPayment::query()->create([
                        'payment_reference' => $this->sequences->nextCode('payment_reference', 'NB-PAY-', 5),
                        'order_id' => $order->id,
                        'payment_method' => OrderPaymentMethod::Wallet,
                        'gateway' => 'wallet',
                        'is_sandbox' => false,
                        'status' => OrderPaymentRecordStatus::Paid,
                        'expected_amount_paise' => $walletPaise,
                        'captured_amount_paise' => $walletPaise,
                        'gateway_payment_id' => 'wallet-'.$locked->public_reference,
                        'paid_at' => now(),
                        'idempotency_key' => 'wallet-'.$locked->public_reference,
                        'payload_hash' => hash('sha256', (string) json_encode([
                            'checkout_payment_attempt_id' => $locked->id,
                            'order_id' => $order->id,
                            'wallet_paise' => $walletPaise,
                        ])),
                        'created_by' => $actor->id,
                    ]);

                    OrderPaymentEvent::query()->create([
                        'order_payment_id' => $walletPayment->id,
                        'event_type' => 'captured',
                        'from_status' => OrderPaymentRecordStatus::Initiated->value,
                        'to_status' => OrderPaymentRecordStatus::Paid->value,
                        'notes' => 'Paid from the customer store wallet.',
                        'actor_user_id' => $actor->id,
                        'processing_status' => 'processed',
                        'processed_at' => now(),
                    ]);
                }

                $payment = $walletPayment;
                if ($capturedPaise > 0) {
                    $payloadHash = hash('sha256', (string) json_encode([
                        'checkout_payment_attempt_id' => $locked->id,
                        'order_id' => $order->id,
                        'amount_paise' => (int) $locked->amount_paise,
                    ]));

                    $payment = OrderPayment::query()->create([
                        'payment_reference' => $this->sequences->nextCode('payment_reference', 'NB-PAY-', 5),
                        'order_id' => $order->id,
                        'payment_method' => $method,
                        'gateway' => $this->gateway->isSandbox() ? 'sandbox' : 'razorpay',
                        'is_sandbox' => $this->gateway->isSandbox(),
                        'status' => OrderPaymentRecordStatus::Paid,
                        'expected_amount_paise' => $locked->amount_paise,
                        'captured_amount_paise' => $capturedPaise,
                        'gateway_order_id' => $locked->razorpay_order_id,
                        'gateway_payment_id' => $razorpayPaymentId,
                        'paid_at' => now(),
                        'idempotency_key' => 'capture-'.$locked->public_reference,
                        'payload_hash' => $payloadHash,
                        'created_by' => $actor->id,
                    ]);

                    $razorpayRow = RazorpayPayment::query()->create([
                        'order_id' => $order->id,
                        'order_payment_id' => $payment->id,
                        'attempt_no' => 1,
                        'attempt_reference' => 'checkout-'.$locked->public_reference,
                        'razorpay_order_id' => $locked->razorpay_order_id,
                        'razorpay_payment_id' => $razorpayPaymentId,
                        'amount_paise' => (int) $locked->amount_paise,
                        'currency' => 'INR',
                        'status' => RazorpayPaymentStatus::Captured,
                        'is_winning_capture' => true,
                        'signature_verified_at' => $verifiedVia === 'signature' ? now() : null,
                        'webhook_verified_at' => $verifiedVia === 'webhook' ? now() : null,
                        'captured_at' => now(),
                        'idempotency_key' => 'capture-'.$locked->public_reference,
                        'gateway_response_snapshot' => $snapshot,
                    ]);

                    OrderPaymentEvent::query()->create([
                        'order_payment_id' => $payment->id,
                        'razorpay_payment_id' => $razorpayRow->id,
                        'event_type' => 'captured',
                        'from_status' => OrderPaymentRecordStatus::Initiated->value,
                        'to_status' => OrderPaymentRecordStatus::Paid->value,
                        'raw_payload' => $snapshot,
                        'notes' => 'Server-verified pre-order Razorpay capture.',
                        'actor_user_id' => $actor->id,
                        'processing_status' => 'processed',
                        'processed_at' => now(),
                    ]);
                }

                $previousOrderPaymentStatus = $order->payment_status->value;
                $previousOrderStatus = $order->order_status->value;

                $order->update([
                    'payment_status' => OrderPaymentStatus::Paid,
                    'order_status' => OrderStatus::Placed,
                    'placed_at' => $order->placed_at ?? now(),
                    'updated_by' => $actor->id,
                ]);

                $this->lifecycle->recordTransition($order, 'payment', $previousOrderPaymentStatus, OrderPaymentStatus::Paid->value, $actor, 'Payment captured');
                $this->lifecycle->recordTransition($order, 'order', $previousOrderStatus, OrderStatus::Placed->value, $actor, 'Payment captured');

                $locked->update([
                    'status' => CheckoutPaymentAttemptStatus::Completed,
                    'payment_method' => $method,
                    'order_id' => $order->id,
                    'razorpay_payment_id' => $razorpayPaymentId !== '' ? $razorpayPaymentId : null,
                    'signature_verified_at' => $verifiedVia === 'signature' ? now() : $locked->signature_verified_at,
                    'webhook_verified_at' => $verifiedVia === 'webhook' ? now() : $locked->webhook_verified_at,
                    'gateway_response_snapshot' => $snapshot,
                ]);

                $needsAutoRefund = $this->payments->runPostPaymentFulfillmentForOrder($actor, $order->fresh() ?? $order);

                if ($needsAutoRefund) {
                    // Last-mile race: stock ran out between the pre-payment check and the reservation. The refund
                    // record and admin alert are created below; this note keeps the reason on the attempt itself.
                    $locked->update([
                        'failure_code' => self::FAILURE_RESERVATION_FAILED,
                        'failure_message' => 'Insufficient stock after payment: inventory reservation failed and an automatic refund was requested.',
                    ]);
                }

                return [
                    'outcome' => 'won',
                    'order' => $order->fresh() ?? $order,
                    'auto_refund' => $needsAutoRefund,
                    'payment' => $payment->fresh() ?? $payment,
                ];
            }, 5);
        } catch (UniqueConstraintViolationException) {
            $fresh = $attempt->fresh();
            if ($fresh?->order_id !== null) {
                return [
                    'outcome' => 'duplicate',
                    'order' => Order::query()->find($fresh->order_id),
                ];
            }

            return ['outcome' => 'superseded', 'order' => null];
        }

        if (($result['auto_refund'] ?? false) && ($result['payment'] ?? null) instanceof OrderPayment && ($result['order'] ?? null) instanceof Order) {
            app(OrderRefundService::class)->createSystemReservationFailureRefund($actor, $result['order'], $result['payment']);
        }

        if (in_array($result['outcome'] ?? null, ['repriced', 'repriced_duplicate'], true)
            && ($result['voided_order'] ?? null) instanceof Order
            && ($result['payment'] ?? null) instanceof OrderPayment) {
            $this->refundVoidedCapture($actor, $attempt, $result['voided_order'], $result['payment']);
        }

        if (($result['unfulfilled'] ?? false) === true) {
            // Deferred until the outermost transaction commits: the webhook path calls this method
            // inside its own transaction, and a gateway refund must never run before that commits.
            $attemptId = (int) $attempt->id;
            DB::afterCommit(function () use ($attemptId): void {
                $fresh = CheckoutPaymentAttempt::query()->find($attemptId);
                if ($fresh !== null) {
                    $this->refundUnfulfilledCapture($fresh);
                }
            });
        }

        if (in_array($result['outcome'] ?? null, ['won', 'duplicate'], true)
            && ($result['order'] ?? null) instanceof Order
            && ! ($result['auto_refund'] ?? false)) {
            event(new CheckoutOrderPaid((int) $attempt->id, (int) $result['order']->id));
        }

        if (($result['outcome'] ?? null) === 'won' && ($result['order'] ?? null) instanceof Order) {
            AdminOperationalAlertOccurred::dispatch(
                type: AdminNotificationType::OrderPlaced,
                title: 'New storefront order',
                message: "Order {$result['order']->order_code} was placed after successful payment.",
                actionUrl: route('admin.orders.show', $result['order']),
                relatedType: Order::class,
                relatedId: $result['order']->id,
                meta: [
                    'order_code' => $result['order']->order_code,
                    'payable_amount_paise' => $result['order']->payable_amount_paise,
                ],
                dedupeKey: 'order.placed:'.$result['order']->id,
            );

            if ($razorpayPaymentId !== '') {
                AdminOperationalAlertOccurred::dispatch(
                    type: AdminNotificationType::PaymentCaptured,
                    title: 'Payment captured',
                    message: "Payment captured for order {$result['order']->order_code}.",
                    actionUrl: route('admin.orders.show', $result['order']),
                    relatedType: Order::class,
                    relatedId: $result['order']->id,
                    meta: ['razorpay_payment_id' => $razorpayPaymentId],
                    dedupeKey: 'payment.captured:'.$result['order']->id.':'.$razorpayPaymentId,
                );
            }
        }

        if (($result['outcome'] ?? null) === 'mismatch') {
            AdminOperationalAlertOccurred::dispatch(
                type: AdminNotificationType::PaymentAmountMismatch,
                title: 'Payment amount mismatch',
                message: "Captured amount did not match checkout attempt {$attempt->public_reference}.",
                actionUrl: route('admin.notifications.index'),
                relatedType: CheckoutPaymentAttempt::class,
                relatedId: $attempt->id,
                meta: [
                    'razorpay_payment_id' => $razorpayPaymentId,
                    'captured_paise' => $capturedPaise,
                    'expected_paise' => $attempt->amount_paise,
                ],
                dedupeKey: 'payment.amount_mismatch:attempt:'.$attempt->id.':'.$razorpayPaymentId,
            );
        }

        $this->auditLogger->log(
            action: 'checkout.payment_attempt_capture_processed',
            subject: $attempt->fresh() ?? $attempt,
            targetLabel: $attempt->public_reference,
            newState: [
                'outcome' => $result['outcome'] ?? null,
                'order_id' => $result['order']?->id,
                'razorpay_payment_id' => $razorpayPaymentId,
            ],
        );

        return [
            'outcome' => (string) ($result['outcome'] ?? 'ignored'),
            'order' => $result['order'] ?? null,
        ];
    }

    /**
     * The method to record for a verified capture. Attempts that were opened with an undetermined method
     * (Online, as /w checkout does because Razorpay Checkout lets the customer choose) take the real method
     * from the verified Razorpay payment entity, falling back to Online. Attempts opened with a chosen
     * method keep it, so the main storefront is unchanged.
     *
     * @param  array<string, mixed>  $snapshot
     */
    private function capturedPaymentMethod(CheckoutPaymentAttempt $attempt, array $snapshot): OrderPaymentMethod
    {
        $chosen = $attempt->payment_method instanceof OrderPaymentMethod
            ? $attempt->payment_method
            : OrderPaymentMethod::from((string) $attempt->payment_method);

        return $chosen === OrderPaymentMethod::Online
            ? OrderPaymentMethod::fromRazorpay($snapshot['method'] ?? null)
            : $chosen;
    }

    /**
     * Record a verified capture that cannot become an order (no orders row exists, so the order refund
     * lifecycle has nothing to attach to). Runs inside the capture transaction and never calls the gateway;
     * the refund itself is issued after commit by refundUnfulfilledCapture().
     *
     * @param  array<string, mixed>  $snapshot
     * @return array{outcome: string, order: null, auto_refund: bool, payment: null, unfulfilled: bool}
     */
    private function recordCaptureWithoutOrder(
        CheckoutPaymentAttempt $attempt,
        string $razorpayPaymentId,
        int $capturedPaise,
        array $snapshot,
        string $failureCode,
        string $reason,
    ): array {
        // A wallet-only checkout captured nothing, so there is nothing to send back to a gateway.
        $hasCapture = $capturedPaise > 0;

        $attempt->update([
            'status' => CheckoutPaymentAttemptStatus::Failed,
            'failed_at' => now(),
            'failure_code' => $failureCode,
            'failure_message' => mb_substr($reason, 0, 500),
            'razorpay_payment_id' => $razorpayPaymentId !== '' ? $razorpayPaymentId : null,
            'gateway_response_snapshot' => $hasCapture
                ? array_merge($snapshot, [
                    'unfulfilled_refund' => [
                        'status' => 'pending',
                        'captured_paise' => $capturedPaise,
                    ],
                ])
                : $snapshot,
        ]);

        return ['outcome' => 'unfulfilled', 'order' => null, 'auto_refund' => false, 'payment' => null, 'unfulfilled' => $hasCapture];
    }

    /**
     * Return money that was captured for an attempt that produced no order.
     *
     * The refund is claimed under a row lock (status "requested") before the gateway is called, and settled
     * afterwards, so repeated callbacks or webhooks can never send a second refund. A failed gateway call is
     * left as "failed" for a retry on the next callback or webhook; an operator is alerted either way.
     */
    private function refundUnfulfilledCapture(CheckoutPaymentAttempt $attempt): void
    {
        $claim = DB::transaction(function () use ($attempt): ?array {
            $row = CheckoutPaymentAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            $snapshot = (array) $row->gateway_response_snapshot;
            $refund = (array) ($snapshot['unfulfilled_refund'] ?? []);
            $status = (string) ($refund['status'] ?? '');

            if (! in_array($row->failure_code, self::UNFULFILLED_FAILURE_CODES, true) || ! in_array($status, ['pending', 'failed'], true)) {
                return null;
            }

            $refund['status'] = 'requested';
            $refund['requested_at'] = now()->toIso8601String();
            $snapshot['unfulfilled_refund'] = $refund;
            $row->update(['gateway_response_snapshot' => $snapshot]);

            return [
                'payment_id' => (string) $row->razorpay_payment_id,
                'amount_paise' => (int) ($refund['captured_paise'] ?? $row->amount_paise),
            ];
        }, 5);

        if ($claim === null) {
            return;
        }

        $settled = ['status' => 'processed', 'gateway_refund_id' => null];

        try {
            $settled['gateway_refund_id'] = $this->gateway->isSandbox()
                ? 'sandbox_refund_'.substr(hash('sha256', $claim['payment_id']), 0, 16)
                : $this->razorpay()->refundCapturedPayment($claim['payment_id'], $claim['amount_paise']);
        } catch (Throwable $exception) {
            report($exception);
            $settled['status'] = 'failed';
        }

        DB::transaction(function () use ($attempt, $settled): void {
            $row = CheckoutPaymentAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            $snapshot = (array) $row->gateway_response_snapshot;
            $snapshot['unfulfilled_refund'] = array_merge((array) ($snapshot['unfulfilled_refund'] ?? []), $settled, [
                'settled_at' => now()->toIso8601String(),
            ]);
            $row->update(['gateway_response_snapshot' => $snapshot]);
        }, 5);

        $fresh = $attempt->fresh() ?? $attempt;
        $refunded = $settled['status'] === 'processed';

        AdminOperationalAlertOccurred::dispatch(
            type: AdminNotificationType::PaymentAmountMismatch,
            title: $refunded ? 'Captured payment refunded without an order' : 'Captured payment needs a manual refund',
            message: $refunded
                ? "Checkout attempt {$fresh->public_reference} was paid but no order could be created ({$fresh->failure_code}: {$fresh->failure_message}); the amount was refunded."
                : "Checkout attempt {$fresh->public_reference} was paid but no order could be created ({$fresh->failure_code}: {$fresh->failure_message}) and the automatic refund failed. Refund it in Razorpay.",
            actionUrl: route('admin.notifications.index'),
            relatedType: CheckoutPaymentAttempt::class,
            relatedId: $fresh->id,
            meta: [
                'razorpay_payment_id' => $fresh->razorpay_payment_id,
                'failure_code' => $fresh->failure_code,
                'amount_paise' => $claim['amount_paise'],
                'refund_status' => $settled['status'],
            ],
            dedupeKey: 'payment.unfulfilled_refund:'.$fresh->id.':'.$settled['status'],
        );

        $this->auditLogger->log(
            action: 'checkout.payment_attempt_unfulfilled_refund',
            subject: $fresh,
            targetLabel: $fresh->public_reference,
            newState: [
                'failure_code' => $fresh->failure_code,
                'refund_status' => $settled['status'],
                'amount_paise' => $claim['amount_paise'],
            ],
        );
    }

    /**
     * Void the just-placed order when its final payable amount differs from the verified capture.
     *
     * Runs inside the capture transaction and never calls the gateway. It reuses the existing
     * reconciliation_required payment and mismatch-refund conventions: the order is never marked
     * paid, the cart and coupon are restored, and the captured amount is queued for refund once
     * this transaction has committed (see refundVoidedCapture).
     *
     * @param  array<string, mixed>  $snapshot
     * @return array{outcome: string, order: null, voided_order: Order, auto_refund: bool, payment: OrderPayment}
     */
    private function voidOrderForCapturedAmountMismatch(
        User $actor,
        CheckoutPaymentAttempt $attempt,
        Order $order,
        string $razorpayPaymentId,
        int $capturedPaise,
        array $snapshot,
        string $verifiedVia,
    ): array {
        $finalPayablePaise = (int) $order->payable_amount_paise;
        $note = "Final payable {$finalPayablePaise} paise differs from captured {$capturedPaise} paise (checkout attempt {$attempt->public_reference}).";

        // The wallet is only debited once the price is confirmed, so a voided order never holds wallet money.
        $order->update(['wallet_paise' => 0]);

        $pendingRedemptions = CouponRedemption::query()
            ->where('order_id', $order->id)
            ->where('status', CouponRedemptionStatus::Pending->value)
            ->orderBy('id')
            ->get();
        foreach ($pendingRedemptions as $redemption) {
            app(CouponRedemptionService::class)->release($redemption, 'payable_amount_changed');
        }

        // Unpaid commitments are only released while no captured funds are recorded, so this runs first.
        app(StorefrontCartCommitmentService::class)->releaseUnpaidCommitments($order);

        $method = $this->capturedPaymentMethod($attempt, $snapshot);

        $payment = OrderPayment::query()->create([
            'payment_reference' => $this->sequences->nextCode('payment_reference', 'NB-PAY-', 5),
            'order_id' => $order->id,
            'payment_method' => $method,
            'gateway' => $this->gateway->isSandbox() ? 'sandbox' : 'razorpay',
            'is_sandbox' => $this->gateway->isSandbox(),
            'status' => OrderPaymentRecordStatus::ReconciliationRequired,
            'expected_amount_paise' => $finalPayablePaise,
            'captured_amount_paise' => $capturedPaise,
            'gateway_order_id' => $attempt->razorpay_order_id,
            'gateway_payment_id' => $razorpayPaymentId,
            'paid_at' => now(),
            'idempotency_key' => 'capture-'.$attempt->public_reference,
            'payload_hash' => hash('sha256', (string) json_encode([
                'checkout_payment_attempt_id' => $attempt->id,
                'order_id' => $order->id,
                'amount_paise' => $capturedPaise,
            ])),
            'reconciliation_notes' => $note,
            'created_by' => $actor->id,
        ]);

        $razorpayRow = RazorpayPayment::query()->create([
            'order_id' => $order->id,
            'order_payment_id' => $payment->id,
            'attempt_no' => 1,
            'attempt_reference' => 'checkout-'.$attempt->public_reference,
            'razorpay_order_id' => $attempt->razorpay_order_id,
            'razorpay_payment_id' => $razorpayPaymentId,
            'amount_paise' => $capturedPaise,
            'currency' => 'INR',
            'status' => RazorpayPaymentStatus::Captured,
            'is_winning_capture' => true,
            'signature_verified_at' => $verifiedVia === 'signature' ? now() : null,
            'webhook_verified_at' => $verifiedVia === 'webhook' ? now() : null,
            'captured_at' => now(),
            'idempotency_key' => 'capture-'.$attempt->public_reference,
            'gateway_response_snapshot' => $snapshot,
        ]);

        OrderPaymentEvent::query()->create([
            'order_payment_id' => $payment->id,
            'razorpay_payment_id' => $razorpayRow->id,
            'event_type' => 'amount_mismatch',
            'from_status' => OrderPaymentRecordStatus::Initiated->value,
            'to_status' => OrderPaymentRecordStatus::ReconciliationRequired->value,
            'raw_payload' => $snapshot,
            'notes' => $note,
            'actor_user_id' => $actor->id,
            'processing_status' => 'processed',
            'processed_at' => now(),
        ]);

        $previousPaymentStatus = $order->payment_status->value;
        $previousOrderStatus = $order->order_status->value;
        $previousDeliveryStatus = $order->delivery_status->value;
        $cancellationReason = 'Order voided: the price changed while payment was in progress. The captured amount is being refunded.';

        $order->update([
            'payment_status' => OrderPaymentStatus::ReconciliationRequired,
            'order_status' => OrderStatus::Cancelled,
            'delivery_status' => OrderDeliveryStatus::Cancelled,
            'cancelled_at' => now(),
            'cancelled_by' => $actor->id,
            'cancellation_reason' => $cancellationReason,
            'updated_by' => $actor->id,
        ]);

        $this->lifecycle->recordTransition($order, 'payment', $previousPaymentStatus, OrderPaymentStatus::ReconciliationRequired->value, $actor, 'Payment amount mismatch');
        $this->lifecycle->recordTransition($order, 'order', $previousOrderStatus, OrderStatus::Cancelled->value, $actor, $cancellationReason);
        $this->lifecycle->recordTransition($order, 'delivery', $previousDeliveryStatus, OrderDeliveryStatus::Cancelled->value, $actor, $cancellationReason);

        $attempt->update([
            'status' => CheckoutPaymentAttemptStatus::Failed,
            'failed_at' => now(),
            'failure_code' => self::FAILURE_PAYABLE_AMOUNT_CHANGED,
            'failure_message' => substr($note, 0, 500),
            'razorpay_payment_id' => $razorpayPaymentId,
            'order_id' => $order->id,
            'gateway_response_snapshot' => $snapshot,
        ]);

        return [
            'outcome' => 'repriced',
            'order' => null,
            'voided_order' => $order->fresh() ?? $order,
            'auto_refund' => false,
            'payment' => $payment->fresh() ?? $payment,
        ];
    }

    /**
     * Queue and attempt the refund for a capture that could not become an order.
     *
     * Runs after the capture transaction has committed, so a gateway failure can never roll back the
     * voided-order, payment or refund records. The refund request is idempotent per payment; a failed
     * or uncertain gateway attempt stays Failed / reconciliation_required on the existing refund row
     * and is retried from the admin refunds page.
     */
    private function refundVoidedCapture(User $actor, CheckoutPaymentAttempt $attempt, Order $order, OrderPayment $payment): void
    {
        $refunds = app(OrderRefundService::class);

        try {
            $refund = $refunds->createMismatchRefundRequest(
                $actor,
                $order,
                $payment,
                "Final payable {$order->payable_amount_paise} paise differs from captured {$payment->captured_amount_paise} paise (checkout attempt {$attempt->public_reference}).",
            );
        } catch (Throwable $exception) {
            // The voided order and its reconciliation_required payment are already committed; an admin
            // can queue the same idempotent refund via payment reconciliation ("refund_captured").
            report($exception);

            return;
        }

        AdminOperationalAlertOccurred::dispatch(
            type: AdminNotificationType::PaymentAmountMismatch,
            title: 'Payment amount mismatch',
            message: "Order {$order->order_code} was voided because the final payable amount changed during payment; the captured amount is being refunded.",
            actionUrl: route('admin.refunds.index'),
            relatedType: CheckoutPaymentAttempt::class,
            relatedId: $attempt->id,
            meta: [
                'order_code' => $order->order_code,
                'refund_reference' => $refund->refund_reference,
                'captured_paise' => (int) $payment->captured_amount_paise,
                'final_payable_paise' => (int) $order->payable_amount_paise,
            ],
            dedupeKey: 'payment.amount_mismatch:repriced:'.$attempt->id,
        );

        if (! in_array($refund->status, [OrderRefundStatus::Pending, OrderRefundStatus::Failed], true)) {
            return;
        }

        try {
            $refunds->approveAndProcessRefund($actor, $refund, enforcePermission: false);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    public function recordFailedAttempt(CheckoutPaymentAttempt $attempt, string $razorpayPaymentId, array $snapshot): string
    {
        $locked = DB::transaction(function () use ($attempt, $razorpayPaymentId, $snapshot): CheckoutPaymentAttempt {
            $row = CheckoutPaymentAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            if ($row->status === CheckoutPaymentAttemptStatus::Completed) {
                return $row;
            }

            $row->update([
                'status' => CheckoutPaymentAttemptStatus::Failed,
                'failed_at' => now(),
                'failure_message' => 'Payment failed at the provider.',
                'razorpay_payment_id' => $razorpayPaymentId !== '' ? $razorpayPaymentId : $row->razorpay_payment_id,
                'gateway_response_snapshot' => $snapshot,
            ]);

            return $row->fresh() ?? $row;
        }, 5);

        return $locked->status === CheckoutPaymentAttemptStatus::Failed ? 'failed' : 'ignored';
    }

    public function markAbandoned(CheckoutPaymentAttempt $attempt): void
    {
        if (! $attempt->status->isOpen()) {
            return;
        }

        $attempt->update([
            'status' => CheckoutPaymentAttemptStatus::Abandoned,
        ]);
    }

    public function supersedeOpenAttemptsForCart(int $cartId, ?string $exceptIdempotencyKey = null): int
    {
        $query = CheckoutPaymentAttempt::query()
            ->where('cart_id', $cartId)
            ->whereIn('status', [
                CheckoutPaymentAttemptStatus::Initiated->value,
                CheckoutPaymentAttemptStatus::Failed->value,
                CheckoutPaymentAttemptStatus::Abandoned->value,
            ]);

        if ($exceptIdempotencyKey !== null) {
            $query->where('idempotency_key', '!=', $exceptIdempotencyKey);
        }

        return $query->update([
            'status' => CheckoutPaymentAttemptStatus::Superseded->value,
        ]);
    }

    public function supersedeOpenAttemptsForUser(User $user): int
    {
        $cart = Cart::query()->where('user_id', $user->id)->first();
        if ($cart === null) {
            return 0;
        }

        return $this->supersedeOpenAttemptsForCart((int) $cart->id);
    }

    /**
     * Recoverable attempts for My Orders, tied to a non-empty current cart.
     *
     * @return Collection<int, CheckoutPaymentAttempt>
     */
    public function recoverableAttemptsFor(User $user): Collection
    {
        $profile = $user->customerProfile;
        $cart = Cart::query()->where('user_id', $user->id)->first();
        if ($profile === null || $cart === null) {
            return collect();
        }

        $hasLines = CartItem::query()->where('cart_id', $cart->id)->whereNull('committed_order_id')->exists()
            || CartWeeklyBasketLine::query()->where('cart_id', $cart->id)->whereNull('committed_order_id')->exists();

        if (! $hasLines) {
            return collect();
        }

        return CheckoutPaymentAttempt::query()
            ->where('customer_profile_id', $profile->id)
            ->where('cart_id', $cart->id)
            ->whereNull('order_id')
            ->whereIn('status', [
                CheckoutPaymentAttemptStatus::Initiated->value,
                CheckoutPaymentAttemptStatus::Failed->value,
                CheckoutPaymentAttemptStatus::Abandoned->value,
            ])
            ->where(function ($query): void {
                $query->whereNull('failure_code')->orWhereNotIn('failure_code', self::UNFULFILLED_FAILURE_CODES);
            })
            ->orderByDesc('id')
            ->get()
            ->filter(function (CheckoutPaymentAttempt $attempt) use ($user): bool {
                $current = $this->cartFingerprintForUser($user, $attempt->entered_coupon_code);

                return hash_equals($attempt->cart_fingerprint, $current);
            })
            ->values();
    }

    public function confirmSignature(
        User $customer,
        string $razorpayOrderId,
        string $razorpayPaymentId,
        string $signature,
    ): array {
        $attempt = CheckoutPaymentAttempt::query()
            ->where('razorpay_order_id', $razorpayOrderId)
            ->first();

        if ($attempt === null) {
            throw ValidationException::withMessages([
                'payment' => 'Payment attempt was not found for this checkout.',
            ]);
        }

        $this->assertOwnsAttempt($customer, $attempt);

        if (! $this->razorpay()->verifyPaymentSignature($razorpayOrderId, $razorpayPaymentId, $signature)) {
            throw ValidationException::withMessages([
                'payment' => 'Payment signature could not be verified.',
            ]);
        }

        $remote = $this->razorpay()->fetchPayment($razorpayPaymentId);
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

        return $this->acceptVerifiedCapture(
            $customer,
            $attempt,
            $razorpayPaymentId,
            $remote['amount'],
            $remote['currency'],
            $remote,
            'signature',
        );
    }

    /**
     * @param  Collection<int, CartItem>  $items
     * @return array<int, int> charged unit price in paise keyed by cart item id
     */
    private function chargedUnitPaiseByItem($items): array
    {
        $liveDeals = app(DealCampaignService::class)->liveDealsForProducts(
            $items->pluck('product')->filter()->values(),
        );

        $prices = [];
        foreach ($items as $item) {
            $pricing = $this->carts->resolveLineUnitPricing($item->product, $item->package, $liveDeals);
            if ($pricing !== null) {
                $prices[(int) $item->id] = (int) $pricing['unit_paise'];
            }
        }

        return $prices;
    }

    public function cartFingerprintForUser(User $user, ?string $enteredCouponCode): string
    {
        $cart = Cart::query()->where('user_id', $user->id)->first();
        if ($cart === null) {
            return hash('sha256', 'empty');
        }

        $items = CartItem::query()
            ->where('cart_id', $cart->id)
            ->whereNull('committed_order_id')
            ->with(['product', 'package'])
            ->orderBy('id')
            ->get();
        $unitPaiseByItem = $this->chargedUnitPaiseByItem($items);

        $baskets = CartWeeklyBasketLine::query()
            ->where('cart_id', $cart->id)
            ->whereNull('committed_order_id')
            ->orderBy('id')
            ->get(['id', 'weekly_basket_id', 'quantity']);

        $gifts = CartGiftClaim::query()
            ->where('cart_id', $cart->id)
            ->whereNull('committed_order_id')
            ->orderBy('id')
            ->get(['id', 'cart_gift_rule_id', 'product_package_id']);

        $normalizedCoupon = $this->promotions->normalizeEnteredCode($enteredCouponCode);

        return hash('sha256', (string) json_encode([
            'items' => $items->map(fn (CartItem $item): array => [
                'id' => $item->id,
                'package_id' => $item->product_package_id,
                'qty' => (int) $item->quantity,
                // A Deal of the Day starting or ending mid-checkout changes the charged price.
                'unit_paise' => $unitPaiseByItem[(int) $item->id] ?? null,
            ])->all(),
            'baskets' => $baskets->map(fn (CartWeeklyBasketLine $line): array => [
                'id' => $line->id,
                'basket_id' => $line->weekly_basket_id,
                'qty' => (int) $line->quantity,
            ])->all(),
            'gifts' => $gifts->map(fn (CartGiftClaim $claim): array => [
                'id' => $claim->id,
                'rule_id' => $claim->cart_gift_rule_id,
                'package_id' => $claim->product_package_id,
            ])->all(),
            'coupon' => $normalizedCoupon,
        ]));
    }

    /**
     * @param  array{
     *     customer_address_id: int,
     *     scheduled_delivery_date: string,
     *     delivery_slot: string,
     *     delivery_instructions?: ?string,
     *     payment_method: string,
     *     idempotency_key: string,
     *     coupon_code?: string|null,
     *     use_wallet?: bool
     * }  $data
     * @return array{
     *     profile: CustomerProfile,
     *     cart: Cart,
     *     address: CustomerAddress,
     *     slot: DeliverySlot,
     *     delivery_date: Carbon,
     *     instructions: ?string,
     *     method: OrderPaymentMethod,
     *     entered_coupon_code: ?string,
     *     cart_fingerprint: string,
     *     payable_amount_paise: int,
     *     wallet_paise: int,
     *     gateway_amount_paise: int,
     *     pricing_snapshot: array<string, mixed>,
     *     checkout_snapshot: array<string, mixed>,
     *     idempotency_key: string
     * }
     */
    private function prepareCheckout(User $customerUser, array $data): array
    {
        $profile = CustomerProfile::query()->where('user_id', $customerUser->id)->first();
        if ($profile === null) {
            throw ValidationException::withMessages([
                'customer' => 'Only customers can start checkout payment.',
            ]);
        }

        $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 64) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'A valid checkout idempotency key is required.',
            ]);
        }

        $method = OrderPaymentMethod::tryFrom((string) ($data['payment_method'] ?? ''));
        if ($method === null) {
            throw ValidationException::withMessages([
                'payment_method' => 'Choose a valid payment method.',
            ]);
        }

        // Reuse checkout service validation by attempting a dry run through placeStorefrontOrder
        // prerequisites — call the same public validators via a light place that we mirror here.
        $addressId = (int) ($data['customer_address_id'] ?? 0);
        $address = CustomerAddress::query()
            ->with(['serviceArea.area.city'])
            ->where('customer_profile_id', $profile->id)
            ->whereKey($addressId)
            ->first();

        if ($address === null) {
            throw ValidationException::withMessages([
                'customer_address_id' => 'Please select a delivery address.',
            ]);
        }

        $serviceArea = $address->serviceArea;
        if ($serviceArea === null || ! ServiceabilityQuery::isServiceAreaServiceable($serviceArea)) {
            throw ValidationException::withMessages([
                'customer_address_id' => 'The selected address is not currently serviceable.',
            ]);
        }

        $delivery = ServiceabilityQuery::resolveDeliveryCharge($serviceArea);
        if (! $delivery['is_configured'] || $delivery['amount_paise'] === null) {
            throw ValidationException::withMessages([
                'customer_address_id' => 'Delivery charge is not configured for this service area.',
            ]);
        }
        $deliveryChargePaise = max(0, (int) $delivery['amount_paise']);

        $slot = DeliverySlot::tryFrom(strtolower(trim((string) ($data['delivery_slot'] ?? ''))));
        if ($slot === null) {
            throw ValidationException::withMessages([
                'delivery_slot' => 'Choose Morning, Afternoon, or Evening.',
            ]);
        }

        try {
            $deliveryDate = Carbon::parse((string) ($data['scheduled_delivery_date'] ?? ''), 'Asia/Kolkata')->startOfDay();
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'scheduled_delivery_date' => 'Enter a valid delivery date.',
            ]);
        }

        $min = Carbon::now('Asia/Kolkata')->startOfDay()->addDay();
        if ($deliveryDate->lt($min)) {
            throw ValidationException::withMessages([
                'scheduled_delivery_date' => 'Delivery date must be tomorrow or later.',
            ]);
        }

        $instructions = null;
        if (array_key_exists('delivery_instructions', $data) && $data['delivery_instructions'] !== null) {
            $text = trim((string) $data['delivery_instructions']);
            if ($text !== '') {
                if (mb_strlen($text) > 500) {
                    throw ValidationException::withMessages([
                        'delivery_instructions' => 'Delivery instructions may not exceed 500 characters.',
                    ]);
                }
                $instructions = $text;
            }
        }

        // Same stock rule the order uses after payment: nothing is charged for items that are not available.
        app(CartAvailabilityService::class)->assertCartPayable($customerUser, $serviceArea);

        $summary = $this->carts->summarizeForUser($customerUser, $serviceArea);
        if ($summary['has_unavailable']) {
            throw ValidationException::withMessages([
                'cart' => 'Remove unavailable items before placing your order.',
            ]);
        }

        $giftPresentation = $this->gifts->presentForUser($customerUser, (int) $summary['purchasable_subtotal_paise']);
        if ($giftPresentation['has_ineligible_claims']) {
            throw ValidationException::withMessages([
                'gifts' => 'Resolve ineligible free-gift claims before placing your order.',
            ]);
        }

        $enteredCouponCode = $this->promotions->normalizeEnteredCode(
            isset($data['coupon_code']) ? (string) $data['coupon_code'] : null,
        );

        // Same coupon rules order creation enforces: a coupon that would be rejected after payment never reaches payment.
        if ($enteredCouponCode !== null && $this->promotions->storefrontCouponsEnabled()) {
            $couponCheck = $this->promotions->validateCouponForUser($customerUser, $enteredCouponCode);
            if (! $couponCheck['ok']) {
                throw ValidationException::withMessages(['coupon' => (string) $couponCheck['message']]);
            }
        }

        $priced = $this->promotions->priceForUser($customerUser, $enteredCouponCode);
        $merchandisePaise = (int) $priced['merchandise_subtotal_paise'];
        $promoDiscountPaise = (int) $priced['discount_paise'];
        $this->settings->validateMinimumOrderSubtotal($merchandisePaise, $promoDiscountPaise, 'cart');

        if ($merchandisePaise <= 0) {
            throw ValidationException::withMessages([
                'cart' => 'Your cart is empty.',
            ]);
        }

        $cart = Cart::query()->where('user_id', $customerUser->id)->first();
        if ($cart === null) {
            throw ValidationException::withMessages([
                'cart' => 'Your cart is empty.',
            ]);
        }

        $payable = $merchandisePaise - $promoDiscountPaise + $deliveryChargePaise;
        $fingerprint = $this->cartFingerprintForUser($customerUser, $enteredCouponCode);

        $walletPaise = $this->walletShareFor($customerUser, (bool) ($data['use_wallet'] ?? false), $payable);
        $gatewayAmountPaise = $payable - $walletPaise;
        if ($gatewayAmountPaise === 0) {
            $method = OrderPaymentMethod::Wallet;
        }

        return [
            'profile' => $profile,
            'cart' => $cart,
            'address' => $address,
            'slot' => $slot,
            'delivery_date' => $deliveryDate,
            'instructions' => $instructions,
            'method' => $method,
            'entered_coupon_code' => $enteredCouponCode,
            'cart_fingerprint' => $fingerprint,
            'payable_amount_paise' => $payable,
            'wallet_paise' => $walletPaise,
            'gateway_amount_paise' => $gatewayAmountPaise,
            'pricing_snapshot' => [
                'merchandise_subtotal_paise' => $merchandisePaise,
                'discount_paise' => $promoDiscountPaise,
                'coupon_discount_paise' => (int) $priced['coupon_discount_paise'],
                'deal_discount_paise' => (int) $priced['deal_discount_paise'],
                'delivery_charge_paise' => $deliveryChargePaise,
                'payable_amount_paise' => $payable,
                'wallet_paise' => $walletPaise,
                'gateway_amount_paise' => $gatewayAmountPaise,
                'applied_coupon_code' => $priced['coupon']?->code,
                'promotion_snapshot' => $priced['promotion_snapshot'] ?? null,
            ],
            'checkout_snapshot' => [
                'customer_address_id' => $address->id,
                'service_area_id' => $serviceArea->id,
                'scheduled_delivery_date' => $deliveryDate->toDateString(),
                'delivery_slot' => $slot->value,
                'delivery_instructions' => $instructions,
                'payment_method' => $method->value,
            ],
            'idempotency_key' => $idempotencyKey,
        ];
    }

    /**
     * How much of the payable amount the customer's wallet covers right now: the balance limited by the minimum-order
     * cap, and never leaving a sub-rupee sliver for the gateway (see {@see WalletCheckoutPolicy}).
     */
    public function walletShareFor(User $customerUser, bool $useWallet, int $payablePaise): int
    {
        return app(WalletCheckoutPolicy::class)->shareFor($customerUser, $useWallet, $payablePaise);
    }

    /**
     * Complete a checkout that the wallet pays in full. There is no gateway step, so this runs the same locked
     * finalize path a verified capture uses.
     *
     * @return array{outcome: string, order: ?Order}
     */
    public function completeWalletOnly(User $customer, CheckoutPaymentAttempt $attempt): array
    {
        $this->assertOwnsAttempt($customer, $attempt);

        if ((int) $attempt->amount_paise !== 0 || (int) $attempt->wallet_paise <= 0) {
            throw ValidationException::withMessages([
                'payment' => 'This checkout needs a card or UPI payment.',
            ]);
        }

        return $this->acceptVerifiedCapture($customer, $attempt, '', 0, 'INR', ['wallet_only' => true], 'wallet');
    }

    private function assertOwnsAttempt(User $customer, CheckoutPaymentAttempt $attempt): void
    {
        $profileId = $customer->customerProfile?->id;
        if ($profileId === null || (int) $attempt->customer_profile_id !== (int) $profileId) {
            throw ValidationException::withMessages([
                'payment' => 'You can only pay for your own checkout.',
            ]);
        }
    }

    private function customerUserFor(CheckoutPaymentAttempt $attempt): User
    {
        $attempt->loadMissing('customerProfile.user');
        $user = $attempt->customerProfile?->user;
        if ($user === null) {
            throw ValidationException::withMessages([
                'customer' => 'Checkout customer was not found.',
            ]);
        }

        return $user;
    }

    private function publishableKeyId(): string
    {
        if ($this->gateway->isSandbox()) {
            return 'sandbox_key';
        }

        return $this->razorpay()->publishableKeyId();
    }
}
