<?php

namespace App\Services;

use App\Enums\AdminNotificationType;
use App\Enums\SubscriptionStatus;
use App\Events\AdminOperationalAlertOccurred;
use App\Models\CustomerAddress;
use App\Models\Subscription;
use App\Models\SubscriptionSlot;
use App\Models\User;
use App\Support\ServiceabilityQuery;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Handles creating/reusing pending subscriptions (enforcing one live subscription per customer),
 * Razorpay order creation & signature verification, and idempotent activation after payment.
 */
class SubscriptionLifecycleService
{
    public const TIMEZONE = 'Asia/Kolkata';

    public function __construct(
        private readonly SubscriptionPriceCalculator $priceCalculator,
        private readonly SubscriptionStartDateResolver $startDateResolver,
        private readonly SubscriptionScheduleService $scheduleService,
    ) {}

    /**
     * Live subscription that blocks starting a new one (pending_payment is reusable for retries).
     */
    public function activeLiveFor(User $user): ?Subscription
    {
        return Subscription::query()
            ->where('user_id', $user->id)
            ->whereIn('status', [
                SubscriptionStatus::Upcoming->value,
                SubscriptionStatus::Active->value,
                SubscriptionStatus::Paused->value,
            ])
            ->latest('id')
            ->first();
    }

    /**
     * Count live subscriptions occupying a slot (upcoming, active, paused).
     */
    public function slotOccupancy(int $slotId, ?int $excludeSubscriptionId = null): int
    {
        return Subscription::query()
            ->where('delivery_slot_id', $slotId)
            ->whereIn('status', [
                SubscriptionStatus::Upcoming->value,
                SubscriptionStatus::Active->value,
                SubscriptionStatus::Paused->value,
            ])
            ->when($excludeSubscriptionId !== null, fn ($q) => $q->where('id', '!=', $excludeSubscriptionId))
            ->count();
    }

    public function isSlotFull(SubscriptionSlot $slot, ?int $excludeSubscriptionId = null): bool
    {
        if ($slot->capacity === null) {
            return false;
        }

        return $this->slotOccupancy($slot->id, $excludeSubscriptionId) >= (int) $slot->capacity;
    }

    /**
     * Create a pending subscription (used by foundation callers and tests).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function createPending(User $user, array $data, ?CarbonImmutable $now = null): Subscription
    {
        return $this->persistPending($user, $data, reusePending: false, now: $now);
    }

    /**
     * Recompute all values server-side and either reuse the user's existing pending_payment
     * subscription (for payment retries) or create a new one.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function createOrReusePending(User $user, array $data, ?CarbonImmutable $now = null): Subscription
    {
        return $this->persistPending($user, $data, reusePending: true, now: $now);
    }

    /**
     * Create a Razorpay order for the subscription's server-computed total amount.
     *
     * @return array{keyId: string, orderId: string, amount: int}
     */
    public function createRazorpayOrder(Subscription $subscription): array
    {
        $gateway = app(RazorpayPaymentGateway::class);
        $receipt = 'SUB-'.$subscription->id.'-'.time();

        $remoteOrder = $gateway->createRemoteOrderByAmount(
            (int) $subscription->total_amount_paise,
            $receipt,
            [
                'subscription_id' => (string) $subscription->id,
                'user_id' => (string) $subscription->user_id,
                'purpose' => 'daily_subscription',
            ],
        );

        $orderId = (string) ($remoteOrder['id'] ?? '');
        if ($orderId === '') {
            throw ValidationException::withMessages([
                'payment' => 'Could not initiate payment with Razorpay. Please try again.',
            ]);
        }

        $subscription->payment_provider = 'razorpay';
        $subscription->payment_reference = $orderId;
        $subscription->payment_status = 'pending';
        $subscription->save();

        return [
            'keyId' => $gateway->publishableKeyId(),
            'orderId' => $orderId,
            'amount' => (int) $subscription->total_amount_paise,
        ];
    }

    /**
     * Verify a client-returned Razorpay signature and activate the subscription once.
     *
     * @throws ValidationException
     */
    public function verifyAndActivateSignature(
        User $user,
        string $razorpayOrderId,
        string $razorpayPaymentId,
        string $signature,
    ): Subscription {
        $gateway = app(RazorpayPaymentGateway::class);

        if (! $gateway->verifyPaymentSignature($razorpayOrderId, $razorpayPaymentId, $signature)) {
            throw ValidationException::withMessages([
                'payment' => 'Payment signature verification failed.',
            ]);
        }

        /** @var Subscription|null $subscription */
        $subscription = Subscription::query()
            ->where('user_id', $user->id)
            ->where('payment_reference', $razorpayOrderId)
            ->first();

        if ($subscription === null) {
            throw ValidationException::withMessages([
                'payment' => 'No matching subscription found for this payment.',
            ]);
        }

        return $this->activateAfterPayment($subscription, 'razorpay', $razorpayOrderId);
    }

    /**
     * Mark a pending subscription as paid, generate its delivery schedule, and notify admins once.
     * Idempotent: repeated calls (double callback or callback + webhook) create exactly one schedule
     * and send exactly one admin notification.
     */
    public function activateAfterPayment(
        Subscription $subscription,
        string $provider,
        string $reference,
        ?CarbonImmutable $paidAt = null,
    ): Subscription {
        $paidAt = ($paidAt ?? CarbonImmutable::now(self::TIMEZONE))->setTimezone(self::TIMEZONE);
        $justActivated = false;

        $result = DB::transaction(function () use ($subscription, $provider, $reference, $paidAt, &$justActivated): Subscription {
            /** @var Subscription $locked */
            $locked = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);

            if ($locked->status === SubscriptionStatus::PendingPayment) {
                $today = $paidAt->startOfDay();
                $nextStatus = $locked->start_date->lte($today)
                    ? SubscriptionStatus::Active
                    : SubscriptionStatus::Upcoming;

                $locked->payment_provider = $provider;
                $locked->payment_reference = $reference;
                $locked->payment_status = 'paid';
                $locked->paid_at = $paidAt;
                $locked->status = $nextStatus;
                $locked->live_user_id = $locked->user_id;
                $locked->save();
                $justActivated = true;
            }

            $this->scheduleService->generate($locked);
            app(SubscriptionStatusService::class)->sync($locked, $paidAt);

            return $locked->fresh();
        }, 5);

        if ($justActivated) {
            if (SubscriptionSettings::autoAssignStore()) {
                app(SubscriptionStoreAssignmentService::class)->autoAssign($result);
                $result = $result->fresh();
            }
            $this->notifyAdminsActivated($result);
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function persistPending(User $user, array $data, bool $reusePending, ?CarbonImmutable $now = null): Subscription
    {
        $now = ($now ?? CarbonImmutable::now(self::TIMEZONE))->setTimezone(self::TIMEZONE);
        $members = (int) ($data['members'] ?? 0);

        if ($members < 1 || $members > SubscriptionSettings::MAX_MEMBERS) {
            throw ValidationException::withMessages([
                'members' => sprintf('Member count must be between 1 and %d.', SubscriptionSettings::MAX_MEMBERS),
            ]);
        }

        $quote = $this->priceCalculator->quote($members);

        if (isset($data['start_date'])) {
            $startDate = $data['start_date'] instanceof CarbonImmutable
                ? $data['start_date']->setTimezone(self::TIMEZONE)->startOfDay()
                : CarbonImmutable::parse((string) $data['start_date'], self::TIMEZONE)->startOfDay();
        } else {
            $choice = (string) ($data['start_choice'] ?? SubscriptionStartDateResolver::CHOICE_TOMORROW);
            $startDate = $this->startDateResolver->resolve($choice, $now);
        }

        // Validate address ownership & serviceability when an address ID is supplied (storefront flow).
        $addressSnapshot = $data['address_snapshot'] ?? null;
        $customerAddressId = $data['customer_address_id'] ?? null;
        if ($customerAddressId !== null && $customerAddressId !== '') {
            $profileId = $user->customerProfile?->id;
            /** @var CustomerAddress|null $address */
            $address = $profileId !== null
                ? CustomerAddress::query()
                    ->with(['serviceArea', 'areaRecord'])
                    ->where('id', (int) $customerAddressId)
                    ->where('customer_profile_id', $profileId)
                    ->first()
                : null;

            if ($address === null) {
                throw ValidationException::withMessages([
                    'customer_address_id' => 'Please select one of your saved delivery addresses.',
                ]);
            }

            if (! ServiceabilityQuery::isServiceAreaServiceable($address->serviceArea)) {
                throw ValidationException::withMessages([
                    'customer_address_id' => 'Sorry, we do not deliver subscriptions to this address yet.',
                ]);
            }

            $customerAddressId = $address->id;
            $addressSnapshot = [
                'label' => $address->label,
                'recipient_name' => $address->recipient_name,
                'recipient_mobile' => $address->recipient_mobile,
                'address_line_1' => $address->address_line_1,
                'address_line_2' => $address->address_line_2,
                'landmark' => $address->landmark,
                'area' => $address->areaRecord?->name ?? $address->area ?? null,
                'city' => $address->city,
                'pincode' => $address->pincode,
            ];
        }

        // Validate delivery slot when provided (storefront flow requires active mapped slot with capacity).
        $deliverySlotId = isset($data['delivery_slot_id']) && $data['delivery_slot_id'] !== ''
            ? (int) $data['delivery_slot_id']
            : null;
        if ($deliverySlotId !== null) {
            /** @var SubscriptionSlot|null $slot */
            $slot = SubscriptionSlot::query()
                ->where('id', $deliverySlotId)
                ->where('is_active', true)
                ->whereNotNull('order_slot')
                ->first();

            if ($slot === null) {
                throw ValidationException::withMessages([
                    'delivery_slot_id' => 'The selected delivery time slot is not available.',
                ]);
            }

            if ($this->isSlotFull($slot)) {
                throw ValidationException::withMessages([
                    'delivery_slot_id' => 'The selected delivery time slot is full. Please choose another slot.',
                ]);
            }
        }

        $attributes = [
            'user_id' => $user->id,
            'customer_name' => trim((string) ($data['customer_name'] ?? $user->name ?? 'Customer')) ?: 'Customer',
            'customer_phone' => (string) ($data['customer_phone'] ?? $user->mobile_number ?? ''),
            'customer_address_id' => $customerAddressId,
            'address_snapshot' => $addressSnapshot,
            'members' => $quote['members'],
            'delivery_slot_id' => $deliverySlotId,
            'plan_days' => $quote['plan_days'],
            'price_amount_paise' => $quote['price_amount_paise'],
            'delivery_charge_amount_paise' => $quote['delivery_charge_amount_paise'],
            'total_amount_paise' => $quote['total_amount_paise'],
            'start_date' => $startDate->toDateString(),
            'end_date' => $startDate->addDays($quote['plan_days'] - 1)->toDateString(),
            'status' => SubscriptionStatus::PendingPayment,
            'live_user_id' => $user->id,
            'auto_renew' => (bool) ($data['auto_renew'] ?? false),
            'payment_status' => 'pending',
            'local_store_id' => $data['local_store_id'] ?? null,
            'delivery_partner_id' => $data['delivery_partner_id'] ?? null,
            'assignment_mode' => (string) ($data['assignment_mode'] ?? 'auto'),
            'renewed_from_id' => $data['renewed_from_id'] ?? null,
        ];

        try {
            return DB::transaction(function () use ($user, $attributes, $reusePending): Subscription {
                User::query()->lockForUpdate()->findOrFail($user->id);

                $existing = Subscription::query()
                    ->where('user_id', $user->id)
                    ->whereIn('status', SubscriptionStatus::liveValues())
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    if ($reusePending && $existing->status === SubscriptionStatus::PendingPayment) {
                        $existing->fill($attributes);
                        $existing->save();

                        return $existing->fresh();
                    }

                    throw ValidationException::withMessages([
                        'subscription' => 'You already have an active or pending subscription.',
                    ]);
                }

                return Subscription::query()->create($attributes);
            }, 5);
        } catch (QueryException $e) {
            if (in_array((int) ($e->errorInfo[1] ?? 0), [1062, 19], true) || str_contains(strtolower($e->getMessage()), 'live_user_id')) {
                throw ValidationException::withMessages([
                    'subscription' => 'You already have an active or pending subscription.',
                ]);
            }

            throw $e;
        }
    }

    private function notifyAdminsActivated(Subscription $subscription): void
    {
        try {
            $subscription->loadMissing('slot');
            $slotLabel = $subscription->slot !== null
                ? trim($subscription->slot->name.' ('.$subscription->slot->displayWindow().')')
                : 'Daily slot';
            $amountRupees = $subscription->total_amount_paise % 100 === 0
                ? number_format($subscription->total_amount_paise / 100, 0)
                : number_format($subscription->total_amount_paise / 100, 2);

            AdminOperationalAlertOccurred::dispatch(
                type: AdminNotificationType::SubscriptionActivated,
                title: 'New Subscription Activated',
                message: sprintf(
                    '%s subscribed: %d %s · %s · starts %s · ₹%s',
                    $subscription->customer_name,
                    $subscription->members,
                    $subscription->members === 1 ? 'member' : 'members',
                    $slotLabel,
                    $subscription->start_date->format('j M Y'),
                    $amountRupees,
                ),
                actionUrl: route('admin.subscriptions.show', $subscription->id),
                relatedType: 'subscription',
                relatedId: $subscription->id,
                meta: [
                    'subscription_id' => $subscription->id,
                    'members' => $subscription->members,
                    'total_amount_paise' => $subscription->total_amount_paise,
                ],
                dedupeKey: 'subscription-activated-'.$subscription->id,
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
