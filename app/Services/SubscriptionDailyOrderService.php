<?php

namespace App\Services;

use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderReservationStatus;
use App\Enums\OrderStatus;
use App\Enums\SubscriptionDeliveryGenerationStatus;
use App\Enums\SubscriptionDeliveryStatus;
use App\Enums\SubscriptionStatus;
use App\Models\CustomerProfile;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\Subscription;
use App\Models\SubscriptionDelivery;
use App\Models\User;
use App\Support\AddressPin;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Auto-creates EMPTY (0-item) zero-payment subscription orders from due subscription_deliveries rows.
 * Idempotent and catch-up safe if the scheduler misses days.
 */
class SubscriptionDailyOrderService
{
    public const TIMEZONE = 'Asia/Kolkata';

    public const MAX_RETRY_ATTEMPTS = 5;

    public function __construct(
        private readonly SubscriptionStatusService $statusService,
        private readonly SubscriptionStoreAssignmentService $storeAssigner,
        private readonly SubscriptionPackOrderService $packOrderService,
    ) {}

    /**
     * Compute the first hourly run (minute :05 IST) at or after the configured notice cutoff
     * on the day BEFORE the delivery date. If that time is already in the past (e.g. subscription
     * activated after cutoff), return the next hourly :05 run strictly after $now.
     */
    public function expectedCreationAt(SubscriptionDelivery $row, ?CarbonImmutable $now = null): CarbonImmutable
    {
        $nowIst = ($now ?? CarbonImmutable::now(self::TIMEZONE))->setTimezone(self::TIMEZONE);
        $rawCutoff = trim((string) SubscriptionSettings::noticeCutoffTime());
        $cutoff = preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $rawCutoff) === 1 ? $rawCutoff : '13:00';
        [$hour, $minute] = array_map('intval', explode(':', $cutoff));

        $dayBefore = $row->delivery_date->setTimezone(self::TIMEZONE)->startOfDay()->subDay();
        $cutoffAt = $dayBefore->setTime($hour, $minute, 0);

        if ($minute <= 5) {
            $cutoffRun = $cutoffAt->setTime($hour, 5, 0);
        } else {
            $nextHour = $cutoffAt->addHour();
            $cutoffRun = $nextHour->setTime($nextHour->hour, 5, 0);
        }

        if ($cutoffRun->lt($nowIst)) {
            if ($nowIst->minute < 5) {
                return $nowIst->setTime($nowIst->hour, 5, 0);
            }
            $nextAfterNow = $nowIst->addHour();

            return $nextAfterNow->setTime($nextAfterNow->hour, 5, 0);
        }

        return $cutoffRun;
    }

    /**
     * Resolve the automatic up-to delivery date using SubscriptionSettings::noticeCutoffTime().
     * Fallback cutoff is 13:00 (1:00 PM IST) if unset.
     *
     * @return array{up_to: CarbonImmutable, gated: bool, cutoff_label: string}
     */
    public function resolveAutomaticCutoff(?CarbonImmutable $now = null): array
    {
        $nowIst = ($now ?? CarbonImmutable::now(self::TIMEZONE))->setTimezone(self::TIMEZONE);
        $today = $nowIst->startOfDay();
        $rawCutoff = trim((string) SubscriptionSettings::noticeCutoffTime());
        $cutoff = preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $rawCutoff) === 1 ? $rawCutoff : '13:00';
        $cutoffLabel = \App\Support\Time12h::format($cutoff);
        $atOrAfterCutoff = $nowIst->format('H:i') >= $cutoff;

        return [
            'up_to' => $atOrAfterCutoff ? $today->addDay() : $today,
            'gated' => ! $atOrAfterCutoff,
            'cutoff_label' => $cutoffLabel,
        ];
    }

    /**
     * Parse the retry attempt count stored inside generation_error ("[attempt N/5] ...").
     */
    public static function parseAttempts(?string $generationError): int
    {
        if ($generationError === null || $generationError === '') {
            return 0;
        }
        if (preg_match('/\[attempt\s+(\d+)\/\d+\]/i', $generationError, $m) === 1) {
            return (int) $m[1];
        }

        return 0;
    }

    /**
     * Format generation_error with an embedded retry attempt counter (avoids extra migration).
     */
    public static function formatAttemptError(int $attempts, string $reason): string
    {
        $clean = preg_replace('/^\[attempt\s+\d+\/\d+\]\s*/i', '', trim($reason)) ?? trim($reason);

        return sprintf('[attempt %d/%d] %s', $attempts, self::MAX_RETRY_ATTEMPTS, mb_substr($clean, 0, 220));
    }

    /**
     * Idempotent single-row order creation used by the admin "Create order now" button.
     * Intentionally works for overdue past rows as well as today/future rows when triggered by staff.
     */
    public function createOrderForSingleDelivery(SubscriptionDelivery $delivery, ?User $actor = null): ?Order
    {
        $delivery->loadMissing([
            'slot',
            'subscription.slot',
            'subscription.address.serviceArea.area.city',
            'subscription.pauses',
            'subscription.user.customerProfile',
        ]);

        if ($delivery->order_id !== null) {
            return Order::query()->find($delivery->order_id);
        }

        $sub = $delivery->subscription;
        if ($sub === null) {
            throw new \RuntimeException('Subscription not found for this delivery row.');
        }

        if ($delivery->status !== SubscriptionDeliveryStatus::Scheduled) {
            throw new \RuntimeException('Only scheduled delivery rows can create an order.');
        }

        try {
            return $this->createEmptyOrderForDelivery($sub, $delivery, $actor);
        } catch (Throwable $e) {
            $attempts = self::parseAttempts($delivery->generation_error) + 1;
            $reason = $e instanceof QueryException
                ? 'Order could not be created (database error). See log.'
                : mb_substr($e->getMessage() ?: 'Order creation failed', 0, 220);

            $delivery->update([
                'generation_status' => SubscriptionDeliveryGenerationStatus::Failed,
                'generation_error' => self::formatAttemptError($attempts, $reason),
            ]);

            throw $e;
        }
    }

    /**
     * Generate empty orders for every due scheduled delivery row up to and including $upToDate.
     *
     * Rules:
     * - When $upToDate is null (scheduled/plain command), rows for TODAY are created always and
     *   rows for TOMORROW only when IST time >= noticeCutoffTime() (fallback 1:00 PM).
     * - MISSED PAST DELIVERIES (delivery_date < today, status=scheduled, order_id=null):
     *   Do NOT silently create orders for past dates (scheduler outage). Leave them scheduled,
     *   mark nothing delivered, and surface them in the admin safety-net alert so staff decide.
     * - Retries: both pending and failed rows with order_id=null are attempted up to
     *   MAX_RETRY_ATTEMPTS (5); after 5 failures a row stays failed and raises the alert.
     *
     * @return array{created: int, skipped: int, failed: int, already_created: int, missed_past: int, missing: int, gated: bool, cutoff_label: string, up_to: string}
     */
    public function generateDueOrders(
        ?CarbonImmutable $upToDate = null,
        ?User $actor = null,
        ?int $onlySubscriptionId = null,
        ?CarbonImmutable $now = null,
    ): array {
        $nowIst = ($now ?? CarbonImmutable::now(self::TIMEZONE))->setTimezone(self::TIMEZONE);
        $today = $nowIst->startOfDay();
        $isAutomaticRun = $upToDate === null;

        if ($isAutomaticRun) {
            $auto = $this->resolveAutomaticCutoff($nowIst);
            $cutoff = $auto['up_to'];
            $gated = $auto['gated'];
            $cutoffLabel = $auto['cutoff_label'];
        } else {
            $cutoff = $upToDate->setTimezone(self::TIMEZONE)->startOfDay();
            $gated = false;
            $cutoffLabel = '';
        }

        $rows = SubscriptionDelivery::query()
            ->with([
                'slot',
                'subscription.slot',
                'subscription.address.serviceArea.area.city',
                'subscription.pauses',
                'subscription.user.customerProfile',
            ])
            ->where('status', SubscriptionDeliveryStatus::Scheduled->value)
            ->whereDate('delivery_date', '<=', $cutoff->toDateString())
            ->when($onlySubscriptionId !== null, fn ($q) => $q->where('subscription_id', $onlySubscriptionId))
            ->orderBy('delivery_date')
            ->orderBy('id')
            ->get();

        $created = 0;
        $skipped = 0;
        $failed = 0;
        $alreadyCreated = 0;
        $missedPast = 0;
        $missedPastDates = [];
        $todayMissing = 0;
        $totalFailedRows = 0;

        foreach ($rows as $delivery) {
            if ($delivery->order_id !== null) {
                $alreadyCreated++;

                continue;
            }

            $sub = $delivery->subscription;
            if ($sub === null || in_array($sub->status, [
                SubscriptionStatus::Cancelled,
                SubscriptionStatus::PendingPayment,
                SubscriptionStatus::Completed,
            ], true)) {
                $skipped++;

                continue;
            }

            $deliveryDay = $delivery->delivery_date->setTimezone(self::TIMEZONE)->startOfDay();
            $dateStr = $deliveryDay->toDateString();

            if ($sub->start_date !== null && $sub->start_date->setTimezone(self::TIMEZONE)->startOfDay()->gt($deliveryDay)) {
                $skipped++;

                continue;
            }

            if ($sub->end_date !== null && $sub->end_date->setTimezone(self::TIMEZONE)->startOfDay()->lt($deliveryDay)) {
                $skipped++;

                continue;
            }

            if ($this->statusService->isPausedOn($sub, $dateStr)) {
                $skipped++;

                continue;
            }

            // On automatic runs, NEVER silently auto-create orders for past dates.
            if ($isAutomaticRun && $deliveryDay->lt($today)) {
                $missedPast++;
                $missedPastDates[$dateStr] = true;
                if ($delivery->generation_status === SubscriptionDeliveryGenerationStatus::Failed) {
                    $totalFailedRows++;
                }

                continue;
            }

            // Stop retrying rows that have exhausted MAX_RETRY_ATTEMPTS.
            $priorAttempts = self::parseAttempts($delivery->generation_error);
            if ($delivery->generation_status === SubscriptionDeliveryGenerationStatus::Failed && $priorAttempts >= self::MAX_RETRY_ATTEMPTS) {
                $totalFailedRows++;
                if ($deliveryDay->equalTo($today)) {
                    $todayMissing++;
                }

                continue;
            }

            try {
                $order = $this->createEmptyOrderForDelivery($sub, $delivery, $actor);
                if ($order !== null) {
                    $created++;
                } else {
                    $alreadyCreated++;
                }
            } catch (Throwable $e) {
                $attempts = $priorAttempts + 1;
                $reason = $e instanceof QueryException
                    ? 'Order could not be created (database error). See log.'
                    : mb_substr($e->getMessage() ?: 'Order creation failed', 0, 220);

                Log::error('Daily subscription order creation failed', [
                    'subscription_id' => $sub->id,
                    'delivery_id' => $delivery->id,
                    'attempt' => $attempts,
                    'exception' => $e::class,
                    'message' => $reason,
                ]);

                $delivery->update([
                    'generation_status' => SubscriptionDeliveryGenerationStatus::Failed,
                    'generation_error' => self::formatAttemptError($attempts, $reason),
                ]);
                $failed++;
                $totalFailedRows++;
                if ($deliveryDay->equalTo($today)) {
                    $todayMissing++;
                }
            }
        }

        $missing = $todayMissing + $missedPast;

        if ($isAutomaticRun) {
            $this->syncMissingOrdersAlert($today, $missing, $totalFailedRows, array_keys($missedPastDates));

            if ($created > 0 || $failed > 0) {
                $this->dispatchRunSummaryAlert($cutoff, $created, $failed);
            }

            if ($created > 0 || $failed > 0 || $missing > 0) {
                Log::info('Daily subscription order run summary', [
                    'up_to' => $cutoff->toDateString(),
                    'created' => $created,
                    'skipped' => $skipped,
                    'already_created' => $alreadyCreated,
                    'failed' => $failed,
                    'missed_past' => $missedPast,
                    'missing' => $missing,
                ]);
            }
        }

        return [
            'created' => $created,
            'skipped' => $skipped,
            'failed' => $failed,
            'already_created' => $alreadyCreated,
            'missed_past' => $missedPast,
            'missing' => $missing,
            'gated' => $gated,
            'cutoff_label' => $cutoffLabel,
            'up_to' => $cutoff->toDateString(),
        ];
    }

    /**
     * Raise one daily deduped admin alert when today/overdue deliveries have no order or failed;
     * auto-resolve unread alerts when the next run finds none.
     *
     * @param  list<string>  $missedPastDates
     */
    private function syncMissingOrdersAlert(
        CarbonImmutable $today,
        int $missing,
        int $failedRows,
        array $missedPastDates,
    ): void {
        if ($missing === 0 && $failedRows === 0) {
            \Illuminate\Notifications\DatabaseNotification::query()
                ->whereNull('read_at')
                ->where('data->type', \App\Enums\AdminNotificationType::SubscriptionOrdersMissing->value)
                ->update(['read_at' => now()]);

            return;
        }

        $parts = [sprintf('%d %s due today/overdue have no order', $missing, $missing === 1 ? 'delivery' : 'deliveries')];
        if ($failedRows > 0) {
            $parts[] = sprintf('(%d failed)', $failedRows);
        }
        $message = implode(' ', $parts).'.';
        if ($missedPastDates !== []) {
            $message .= ' Past dates: '.implode(', ', array_slice($missedPastDates, 0, 5)).'.';
        }

        try {
            \App\Events\AdminOperationalAlertOccurred::dispatch(
                type: \App\Enums\AdminNotificationType::SubscriptionOrdersMissing,
                title: 'Subscription orders missing',
                message: $message,
                actionUrl: route('admin.subscriptions.index'),
                relatedType: 'subscription',
                relatedId: null,
                meta: [
                    'date' => $today->toDateString(),
                    'missing' => $missing,
                    'failed' => $failedRows,
                    'missed_past_dates' => array_slice($missedPastDates, 0, 10),
                ],
                dedupeKey: 'subscription-orders-missing-'.$today->toDateString(),
            );
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function dispatchRunSummaryAlert(CarbonImmutable $targetDate, int $created, int $failed): void
    {
        try {
            \App\Events\AdminOperationalAlertOccurred::dispatch(
                type: \App\Enums\AdminNotificationType::SubscriptionOrdersRunSummary,
                title: 'Subscription orders created',
                message: sprintf('%d created, %d failed for %s deliveries.', $created, $failed, $targetDate->format('j M Y')),
                actionUrl: route('admin.orders.index'),
                relatedType: 'subscription',
                relatedId: null,
                meta: [
                    'date' => $targetDate->toDateString(),
                    'created' => $created,
                    'failed' => $failed,
                ],
                dedupeKey: 'subscription-orders-run-'.$targetDate->toDateString().'-'.$created.'-'.$failed,
            );
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function createEmptyOrderForDelivery(
        Subscription $sub,
        SubscriptionDelivery $delivery,
        ?User $actor,
    ): ?Order {
        $address = $sub->address;
        if ($address === null) {
            throw new \RuntimeException('No delivery address on subscription.');
        }
        if ($address->service_area_id === null) {
            throw new \RuntimeException('Delivery address has no service area.');
        }

        $storeId = $delivery->local_store_id ?? $sub->local_store_id;
        if ($storeId === null) {
            $autoStore = $this->storeAssigner->autoAssign($sub);
            if ($autoStore === null) {
                throw new \RuntimeException('No store assigned.');
            }
            $storeId = $autoStore->id;
        }

        $store = LocalStore::query()->find($storeId);
        if ($store === null) {
            throw new \RuntimeException('Assigned store not found.');
        }

        $profile = $sub->user?->customerProfile;
        if ($profile === null) {
            $profile = CustomerProfile::query()->create([
                'user_id' => $sub->user_id,
                'customer_code' => 'CUST-SUB-'.$sub->user_id,
            ]);
        }

        $address->loadMissing('serviceArea.area.city');
        $serviceArea = $address->serviceArea;

        $addressSnapshot = array_merge([
            'label' => $address->label,
            'recipient_name' => $address->recipient_name,
            'phone' => $address->recipient_mobile,
            'address_line_1' => $address->address_line_1,
            'address_line_2' => $address->address_line_2,
            'landmark' => $address->landmark,
            'pincode' => $address->pincode,
            'area_name' => $serviceArea?->area?->name,
            'city_name' => $serviceArea?->area?->city?->name,
        ], AddressPin::snapshotFields($address));

        $dateStr = $delivery->delivery_date->toDateString();
        $idempotencyKey = sprintf('sub-del-%d-%s', $sub->id, $dateStr);
        $orderSlot = $delivery->slot?->order_slot ?: $sub->slot?->order_slot ?: 'morning';

        return DB::transaction(function () use (
            $sub,
            $delivery,
            $address,
            $serviceArea,
            $addressSnapshot,
            $profile,
            $store,
            $storeId,
            $dateStr,
            $idempotencyKey,
            $orderSlot,
            $actor,
        ): ?Order {
            $lockedDelivery = SubscriptionDelivery::query()->lockForUpdate()->findOrFail($delivery->id);
            if ($lockedDelivery->order_id !== null) {
                return null;
            }

            if ($lockedDelivery->status !== SubscriptionDeliveryStatus::Scheduled) {
                return null;
            }

            // Reuse any existing live order for this (customer, delivery date) key.
            $existingOrder = Order::query()
                ->where('customer_profile_id', $profile->id)
                ->where('placement_idempotency_key', $idempotencyKey)
                ->first();

            if ($existingOrder !== null && $existingOrder->order_status !== OrderStatus::Cancelled) {
                $lockedDelivery->update([
                    'order_id' => $existingOrder->id,
                    'local_store_id' => $existingOrder->assigned_store_id ?? $storeId,
                    'delivery_partner_id' => $existingOrder->assigned_delivery_partner_id,
                    'generation_status' => SubscriptionDeliveryGenerationStatus::Created,
                    'generation_error' => null,
                ]);

                return null;
            }

            if ($existingOrder !== null && $existingOrder->order_status === OrderStatus::Cancelled) {
                $idempotencyKey .= '-r'.strtolower(Str::random(4));
            }

            $now = CarbonImmutable::now(self::TIMEZONE);
            $order = Order::query()->create([
                'order_code' => 'NB-SUB-'.strtoupper(Str::random(6)),
                'customer_profile_id' => $profile->id,
                'customer_address_id' => $address->id,
                'service_area_id' => $address->service_area_id,
                'assigned_store_id' => $storeId,
                'store_assignment_mode' => 'automatic',
                'delivery_address_snapshot' => $addressSnapshot,
                'order_status' => OrderStatus::Confirmed,
                'payment_status' => OrderPaymentStatus::Paid,
                'reservation_status' => OrderReservationStatus::Unreserved,
                'delivery_status' => OrderDeliveryStatus::StoreAssigned,
                'subtotal_paise' => 0,
                'discount_paise' => 0,
                'delivery_charge_paise' => 0,
                'payable_amount_paise' => 0,
                'wallet_paise' => 0,
                'currency' => 'INR',
                'scheduled_delivery_date' => $dateStr,
                'delivery_slot' => $orderSlot,
                'admin_notes' => 'Auto-created empty subscription order — add products before dispatch.',
                'source_channel' => 'subscription',
                'is_subscription' => true,
                'subscription_pack_id' => null,
                'placement_idempotency_key' => $idempotencyKey,
                'placed_at' => $now,
                'confirmed_at' => $now,
                'created_by' => $actor?->id,
            ]);

            $assignedPartner = $this->packOrderService->autoAssignPartner($order, $store, $serviceArea, $actor);

            $lockedDelivery->update([
                'order_id' => $order->id,
                'local_store_id' => $storeId,
                'delivery_partner_id' => $assignedPartner?->id ?? $order->fresh()->assigned_delivery_partner_id,
                'generation_status' => SubscriptionDeliveryGenerationStatus::Created,
                'generation_error' => null,
            ]);

            return $order->fresh();
        }, 5);
    }
}
