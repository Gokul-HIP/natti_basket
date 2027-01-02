<?php

namespace App\Services;

use App\Enums\AdminNotificationType;
use App\Enums\SubscriptionDeliveryGenerationStatus;
use App\Enums\SubscriptionDeliveryStatus;
use App\Enums\SubscriptionPauseStatus;
use App\Enums\SubscriptionStatus;
use App\Events\AdminOperationalAlertOccurred;
use App\Models\Subscription;
use App\Models\SubscriptionDelivery;
use App\Models\SubscriptionHoliday;
use App\Models\SubscriptionPause;
use App\Support\Time12h;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Manages subscription delivery schedules, vacations/pauses, holidays, cancellation,
 * and read-only daily due-delivery reporting queries.
 */
class SubscriptionScheduleService
{
    public const TIMEZONE = 'Asia/Kolkata';

    public function __construct(
        private readonly SubscriptionStartDateResolver $startDateResolver,
    ) {}

    /**
     * Generate the initial plan_days scheduled delivery rows for a subscription.
     * Idempotent: returns existing deliveries if any already exist.
     *
     * @return Collection<int, SubscriptionDelivery>
     */
    public function generate(Subscription $subscription): Collection
    {
        return DB::transaction(function () use ($subscription): Collection {
            /** @var Subscription $locked */
            $locked = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);

            $existing = $locked->deliveries()->orderBy('delivery_date')->get();
            if ($existing->isNotEmpty()) {
                return $existing;
            }

            $planDays = max(1, (int) $locked->plan_days);
            $cursor = $locked->start_date->setTimezone(self::TIMEZONE)->startOfDay();
            $holidayDates = $this->holidayDateSet($cursor);

            $scheduledCount = 0;
            while ($scheduledCount < $planDays) {
                $dateStr = $cursor->toDateString();

                if (isset($holidayDates[$dateStr])) {
                    SubscriptionDelivery::query()->create([
                        'subscription_id' => $locked->id,
                        'seq' => null,
                        'delivery_date' => $dateStr,
                        'status' => SubscriptionDeliveryStatus::SkippedHoliday,
                        'delivery_slot_id' => $locked->delivery_slot_id,
                        'local_store_id' => $locked->local_store_id,
                        'delivery_partner_id' => $locked->delivery_partner_id,
                        'generation_status' => SubscriptionDeliveryGenerationStatus::Pending,
                    ]);
                } else {
                    $scheduledCount++;
                    SubscriptionDelivery::query()->create([
                        'subscription_id' => $locked->id,
                        'seq' => $scheduledCount,
                        'delivery_date' => $dateStr,
                        'status' => SubscriptionDeliveryStatus::Scheduled,
                        'delivery_slot_id' => $locked->delivery_slot_id,
                        'local_store_id' => $locked->local_store_id,
                        'delivery_partner_id' => $locked->delivery_partner_id,
                        'generation_status' => SubscriptionDeliveryGenerationStatus::Pending,
                    ]);
                }

                $cursor = $cursor->addDay();
            }

            $this->recalculateEndDate($locked);

            return $locked->deliveries()->orderBy('delivery_date')->get();
        }, 5);
    }

    /**
     * Single shared cutoff rule for BOTH booking and cancelling/shortening vacations.
     * Driven by SubscriptionSettings::noticeCutoffTime() in Asia/Kolkata.
     */
    public function earliestChangeableDate(?CarbonImmutable $now = null): CarbonImmutable
    {
        return $this->startDateResolver->earliestNoticeDate($now);
    }

    /**
     * Pause deliveries in [$fromDate, $toDate], marking scheduled rows as skipped_vacation
     * and extending the schedule by the same number of delivery days.
     *
     * @throws ValidationException
     */
    public function applyPause(
        Subscription $subscription,
        CarbonImmutable $fromDate,
        CarbonImmutable $toDate,
        string $requestedBy = 'customer',
        ?int $actorUserId = null,
        ?CarbonImmutable $now = null,
        ?string $channel = null,
        ?string $note = null,
        bool $overrideCutoff = false,
    ): SubscriptionPause {
        $now = ($now ?? CarbonImmutable::now(self::TIMEZONE))->setTimezone(self::TIMEZONE);
        $from = $fromDate->setTimezone(self::TIMEZONE)->startOfDay();
        $to = $toDate->setTimezone(self::TIMEZONE)->startOfDay();

        if ($to->lt($from)) {
            throw ValidationException::withMessages([
                'to_date' => 'Pause end date must be on or after the start date.',
            ]);
        }

        if (! $overrideCutoff) {
            $earliest = $this->earliestChangeableDate($now);
            if ($from->lt($earliest)) {
                throw ValidationException::withMessages([
                    'from_date' => sprintf('Pause must start on or after %s due to the %s notice cut-off.', $earliest->toDateString(), Time12h::format(SubscriptionSettings::noticeCutoffTime())),
                ]);
            }
        }

        $requestedDays = (int) $from->diffInDays($to) + 1;
        $maxPauseDays = SubscriptionSettings::maxPauseDays();
        if ($maxPauseDays !== null && $requestedDays > $maxPauseDays) {
            throw ValidationException::withMessages([
                'to_date' => sprintf('Pause cannot exceed %d days.', $maxPauseDays),
            ]);
        }

        $pause = DB::transaction(function () use ($subscription, $from, $to, $requestedDays, $requestedBy, $actorUserId, $now, $channel, $note): SubscriptionPause {
            /** @var Subscription $locked */
            $locked = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);

            if (! in_array($locked->status, [SubscriptionStatus::Upcoming, SubscriptionStatus::Active, SubscriptionStatus::Paused], true)) {
                throw ValidationException::withMessages([
                    'subscription' => 'Only upcoming, active, or paused subscriptions can be paused.',
                ]);
            }

            // Prevent overlapping active/scheduled pauses.
            $overlaps = $locked->pauses()
                ->whereIn('status', [SubscriptionPauseStatus::Scheduled->value, SubscriptionPauseStatus::Active->value])
                ->where('from_date', '<=', $to->toDateString())
                ->where('to_date', '>=', $from->toDateString())
                ->exists();
            if ($overlaps) {
                throw ValidationException::withMessages([
                    'from_date' => 'This vacation overlaps an existing vacation.',
                ]);
            }

            // Cancel any existing un-delivered order on a skipped vacation date (no refund, not counted as delivered).
            $rowsToSkip = $locked->deliveries()
                ->whereBetween('delivery_date', [$from->toDateString(), $to->toDateString()])
                ->where('status', SubscriptionDeliveryStatus::Scheduled->value)
                ->orderBy('delivery_date')
                ->get();

            foreach ($rowsToSkip as $row) {
                if ($row->order_id !== null) {
                    $existingOrder = \App\Models\Order::query()->lockForUpdate()->find($row->order_id);
                    if ($existingOrder !== null && in_array($existingOrder->delivery_status, [
                        \App\Enums\OrderDeliveryStatus::OutForDelivery,
                        \App\Enums\OrderDeliveryStatus::Delivered,
                        \App\Enums\OrderDeliveryStatus::ReturnToStore,
                        \App\Enums\OrderDeliveryStatus::ReturnedToStore,
                    ], true)) {
                        throw ValidationException::withMessages([
                            'from_date' => sprintf(
                                'Order #%s for %s has already been dispatched or delivered and cannot be paused.',
                                $existingOrder->order_code,
                                $row->delivery_date->format('D j M'),
                            ),
                        ]);
                    }
                    if ($existingOrder !== null && ! in_array($existingOrder->delivery_status, [
                        \App\Enums\OrderDeliveryStatus::Delivered,
                        \App\Enums\OrderDeliveryStatus::Cancelled,
                    ], true)) {
                        $existingOrder->forceFill([
                            'order_status' => \App\Enums\OrderStatus::Cancelled,
                            'delivery_status' => \App\Enums\OrderDeliveryStatus::Cancelled,
                            'cancelled_at' => $now,
                            'cancellation_reason' => 'Skipped due to subscription vacation',
                            'updated_by' => $actorUserId,
                        ])->save();
                    }
                    $row->order_id = null;
                    $row->generation_status = SubscriptionDeliveryGenerationStatus::Pending;
                    $row->generation_error = null;
                }
                $row->status = SubscriptionDeliveryStatus::SkippedVacation;
                $row->seq = null;
                $row->updated_date = null;
                $row->save();
            }

            $skippedCount = $rowsToSkip->count();

            if ($skippedCount > 0) {
                $appendedRows = $this->appendScheduledDeliveries($locked, $skippedCount);
                foreach ($rowsToSkip->values() as $idx => $skippedRow) {
                    $compRow = $appendedRows[$idx] ?? null;
                    if ($compRow !== null) {
                        $skippedRow->updated_date = $compRow->delivery_date->toDateString();
                        $skippedRow->save();

                        $compRow->extension_for_delivery_id = $skippedRow->id;
                        $compRow->save();
                    }
                }
            }

            $this->resequence($locked);
            $this->recalculateEndDate($locked);

            $today = $now->startOfDay();
            $pauseStatus = $from->lte($today) ? SubscriptionPauseStatus::Active : SubscriptionPauseStatus::Scheduled;

            $created = SubscriptionPause::query()->create([
                'subscription_id' => $locked->id,
                'from_date' => $from->toDateString(),
                'to_date' => $to->toDateString(),
                'days' => $requestedDays,
                'status' => $pauseStatus,
                'requested_by' => $requestedBy,
                'channel' => $channel,
                'note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 255) : null,
                'requested_by_user_id' => $actorUserId,
            ]);

            if ($pauseStatus === SubscriptionPauseStatus::Active) {
                $locked->status = SubscriptionStatus::Paused;
                $locked->save();
            }

            return $created;
        }, 5);

        if ($requestedBy === 'customer') {
            $this->notifyVacation(
                $subscription,
                $pause,
                AdminNotificationType::SubscriptionVacationAdded,
                sprintf('%s added a vacation %s – %s (%d %s).', $subscription->customer_name, $from->format('j M'), $to->format('j M'), $requestedDays, $requestedDays === 1 ? 'day' : 'days'),
            );
        }

        return $pause;
    }

    /**
     * Cancel a vacation pause and restore skipped vacation rows + shrink trailing days.
     *
     * @throws ValidationException
     */
    public function cancelPause(
        SubscriptionPause $pause,
        bool $overrideCutoff = false,
        ?int $actorUserId = null,
        string $actorType = 'customer',
        ?CarbonImmutable $now = null,
    ): SubscriptionPause {
        $now = ($now ?? CarbonImmutable::now(self::TIMEZONE))->setTimezone(self::TIMEZONE);
        $from = $pause->from_date->setTimezone(self::TIMEZONE)->startOfDay();
        $to = $pause->to_date->setTimezone(self::TIMEZONE)->startOfDay();

        $earliest = $overrideCutoff ? null : $this->earliestChangeableDate($now);
        $partialFrom = null;

        if ($earliest !== null) {
            if ($to->lt($earliest)) {
                throw ValidationException::withMessages([
                    'pause' => 'These days can no longer be changed. Please contact support.',
                ]);
            }

            if ($from->lt($earliest)) {
                $partialFrom = $earliest;
            }
        }

        $updated = DB::transaction(function () use ($pause, $from, $to, $partialFrom, $actorUserId, $now): SubscriptionPause {
            /** @var SubscriptionPause $lockedPause */
            $lockedPause = SubscriptionPause::query()->lockForUpdate()->findOrFail($pause->id);
            /** @var Subscription $locked */
            $locked = Subscription::query()->lockForUpdate()->findOrFail($lockedPause->subscription_id);

            $revertFrom = $partialFrom ?? $from;
            $holidayDates = $this->holidayDateSet($revertFrom);
            $skippedRows = $locked->deliveries()
                ->whereBetween('delivery_date', [$revertFrom->toDateString(), $to->toDateString()])
                ->where('status', SubscriptionDeliveryStatus::SkippedVacation->value)
                ->orderBy('delivery_date')
                ->get();

            $restoredCount = 0;
            $unpairedRestoreCount = 0;
            foreach ($skippedRows as $row) {
                $dateStr = $row->delivery_date->toDateString();
                $compRow = $locked->deliveries()
                    ->where('extension_for_delivery_id', $row->id)
                    ->whereNull('order_id')
                    ->where('status', SubscriptionDeliveryStatus::Scheduled->value)
                    ->first();

                if (isset($holidayDates[$dateStr])) {
                    $row->status = SubscriptionDeliveryStatus::SkippedHoliday;
                    $row->seq = null;
                } else {
                    $row->status = SubscriptionDeliveryStatus::Scheduled;
                    $restoredCount++;
                    if ($compRow === null) {
                        $unpairedRestoreCount++;
                    }
                }
                $row->updated_date = null;
                $row->save();

                if ($compRow !== null) {
                    $compRow->delete();
                }
            }

            if ($unpairedRestoreCount > 0) {
                $trailing = $locked->deliveries()
                    ->where('status', SubscriptionDeliveryStatus::Scheduled->value)
                    ->whereNull('order_id')
                    ->whereNull('extension_for_delivery_id')
                    ->where('delivery_date', '>', $to->toDateString())
                    ->orderByDesc('delivery_date')
                    ->limit($unpairedRestoreCount)
                    ->get();

                foreach ($trailing as $row) {
                    $row->delete();
                }
            }

            $this->resequence($locked);
            $newEnd = $this->recalculateEndDate($locked);

            if ($newEnd !== null) {
                $locked->deliveries()
                    ->where('status', SubscriptionDeliveryStatus::SkippedHoliday->value)
                    ->where('delivery_date', '>', $newEnd->toDateString())
                    ->delete();
            }

            if ($partialFrom !== null) {
                $newTo = $partialFrom->subDay();
                $lockedPause->to_date = $newTo->toDateString();
                $lockedPause->days = (int) $from->diffInDays($newTo) + 1;
                if ($newTo->lt($now->startOfDay())) {
                    $lockedPause->status = SubscriptionPauseStatus::Completed;
                }
            } else {
                $lockedPause->status = SubscriptionPauseStatus::Cancelled;
                $lockedPause->cancelled_at = $now;
                $lockedPause->cancelled_by_user_id = $actorUserId;
            }
            $lockedPause->save();

            app(SubscriptionStatusService::class)->sync($locked, $now);

            return $lockedPause;
        }, 5);

        if ($actorType === 'customer') {
            $sub = $updated->subscription;
            if ($sub !== null) {
                $this->notifyVacation(
                    $sub,
                    $updated,
                    AdminNotificationType::SubscriptionVacationCancelled,
                    sprintf('%s cancelled vacation %s – %s.', $sub->customer_name, $from->format('j M'), $to->format('j M')),
                );
            }
        }

        return $updated;
    }

    /**
     * Used by daily pack/order generation: returns true iff a delivery is due for $subscription on $date.
     */
    public function isDeliveryDue(Subscription $subscription, CarbonImmutable $date): bool
    {
        $day = $date->setTimezone(self::TIMEZONE)->startOfDay();
        $dateStr = $day->toDateString();

        if (in_array($subscription->status, [SubscriptionStatus::Cancelled, SubscriptionStatus::PendingPayment, SubscriptionStatus::Completed], true)) {
            return false;
        }

        if ($subscription->start_date !== null && $subscription->start_date->setTimezone(self::TIMEZONE)->startOfDay()->gt($day)) {
            return false;
        }

        if ($subscription->end_date !== null && $subscription->end_date->setTimezone(self::TIMEZONE)->startOfDay()->lt($day)) {
            return false;
        }

        if (app(SubscriptionStatusService::class)->isPausedOn($subscription, $dateStr)) {
            return false;
        }

        return $subscription->deliveries()
            ->where('delivery_date', $dateStr)
            ->where('status', SubscriptionDeliveryStatus::Scheduled->value)
            ->exists();
    }

    /**
     * Earliest effective date for a customer delivery slot change, respecting same_day_cutoff_time
     * and skipping dates that already have an order created.
     */
    public function effectiveSlotChangeDate(Subscription $subscription, ?CarbonImmutable $now = null): CarbonImmutable
    {
        $now = ($now ?? CarbonImmutable::now(self::TIMEZONE))->setTimezone(self::TIMEZONE);
        $today = $now->startOfDay();
        $canTomorrow = $this->startDateResolver->canStartTomorrow($now);
        $cursor = $canTomorrow ? $today->addDay() : $today->addDays(2);

        for ($i = 0; $i < 14; $i++) {
            $hasOrder = $subscription->deliveries()
                ->whereDate('delivery_date', $cursor->toDateString())
                ->whereNotNull('order_id')
                ->exists();
            if (! $hasOrder) {
                return $cursor;
            }
            $cursor = $cursor->addDay();
        }

        return $cursor;
    }

    /**
     * Change the delivery slot on a subscription and update only future scheduled rows with no order.
     *
     * @return array{subscription: Subscription, effective_date: string, updated_rows: int}
     *
     * @throws ValidationException
     */
    public function changeSlot(
        Subscription $subscription,
        \App\Models\SubscriptionSlot $newSlot,
        ?\App\Models\User $actor = null,
        string $actorType = 'customer',
        ?CarbonImmutable $now = null,
    ): array {
        if (! $newSlot->is_active || $newSlot->order_slot === null) {
            throw ValidationException::withMessages([
                'slot_id' => 'The selected delivery slot is not available.',
            ]);
        }

        $now = ($now ?? CarbonImmutable::now(self::TIMEZONE))->setTimezone(self::TIMEZONE);
        $effectiveDate = $this->effectiveSlotChangeDate($subscription, $now);
        $effectiveStr = $effectiveDate->toDateString();
        $previousSlotName = $subscription->slot?->name ?? 'Unassigned';
        $previousSlotId = $subscription->delivery_slot_id;

        $updatedRows = DB::transaction(function () use ($subscription, $newSlot, $effectiveStr): int {
            /** @var Subscription $locked */
            $locked = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);
            $locked->delivery_slot_id = $newSlot->id;
            $locked->save();

            return $locked->deliveries()
                ->where('status', SubscriptionDeliveryStatus::Scheduled->value)
                ->whereNull('order_id')
                ->whereDate('delivery_date', '>=', $effectiveStr)
                ->update(['delivery_slot_id' => $newSlot->id]);
        }, 5);

        app(AuditLogger::class)->log(
            action: 'subscription.slot_changed',
            targetLabel: "subscription:{$subscription->id}",
            previousState: ['delivery_slot_id' => $previousSlotId, 'slot_name' => $previousSlotName],
            newState: [
                'delivery_slot_id' => $newSlot->id,
                'slot_name' => $newSlot->name,
                'effective_date' => $effectiveStr,
                'updated_rows' => $updatedRows,
                'actor_type' => $actorType,
            ],
        );

        if ($actorType === 'customer') {
            try {
                AdminOperationalAlertOccurred::dispatch(
                    type: AdminNotificationType::SubscriptionSlotChanged,
                    title: 'Subscription slot changed',
                    message: sprintf(
                        '%s changed delivery slot %s → %s from %s.',
                        $subscription->customer_name,
                        $previousSlotName,
                        $newSlot->name,
                        $effectiveDate->format('j M'),
                    ),
                    severity: 'info',
                    relatedType: 'subscription',
                    relatedId: $subscription->id,
                    actionUrl: route('admin.subscriptions.show', $subscription->id),
                    dedupeKey: 'sub-slot-change-'.$subscription->id.'-'.$newSlot->id.'-'.$effectiveStr,
                    meta: ['subscription_id' => $subscription->id, 'new_slot_id' => $newSlot->id],
                );
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return [
            'subscription' => $subscription->fresh('slot'),
            'effective_date' => $effectiveStr,
            'updated_rows' => $updatedRows,
        ];
    }

    /**
     * End a pause early so deliveries resume on $resumeDate, removing the freed trailing scheduled rows.
     *
     * @throws ValidationException
     */
    public function endPauseEarly(
        SubscriptionPause $pause,
        CarbonImmutable $resumeDate,
        ?CarbonImmutable $now = null,
    ): SubscriptionPause {
        $now = ($now ?? CarbonImmutable::now(self::TIMEZONE))->setTimezone(self::TIMEZONE);
        $resume = $resumeDate->setTimezone(self::TIMEZONE)->startOfDay();

        $earliest = $this->earliestChangeableDate($now);
        if ($resume->lt($earliest)) {
            throw ValidationException::withMessages([
                'resume_date' => 'These days can no longer be changed. Please contact support.',
            ]);
        }

        return DB::transaction(function () use ($pause, $resume, $now): SubscriptionPause {
            /** @var SubscriptionPause $lockedPause */
            $lockedPause = SubscriptionPause::query()->lockForUpdate()->findOrFail($pause->id);
            /** @var Subscription $locked */
            $locked = Subscription::query()->lockForUpdate()->findOrFail($lockedPause->subscription_id);

            $from = $lockedPause->from_date->setTimezone(self::TIMEZONE)->startOfDay();
            $to = $lockedPause->to_date->setTimezone(self::TIMEZONE)->startOfDay();

            if ($resume->lt($from) || $resume->gt($to)) {
                throw ValidationException::withMessages([
                    'resume_date' => 'Resume date must fall within the pause window.',
                ]);
            }

            $holidayDates = $this->holidayDateSet($resume);

            $skippedRows = $locked->deliveries()
                ->whereBetween('delivery_date', [$resume->toDateString(), $to->toDateString()])
                ->where('status', SubscriptionDeliveryStatus::SkippedVacation->value)
                ->orderBy('delivery_date')
                ->get();

            $restoredCount = 0;
            $unpairedRestoreCount = 0;
            foreach ($skippedRows as $row) {
                $dateStr = $row->delivery_date->toDateString();
                $compRow = $locked->deliveries()
                    ->where('extension_for_delivery_id', $row->id)
                    ->whereNull('order_id')
                    ->where('status', SubscriptionDeliveryStatus::Scheduled->value)
                    ->first();

                if (isset($holidayDates[$dateStr])) {
                    $row->status = SubscriptionDeliveryStatus::SkippedHoliday;
                    $row->seq = null;
                } else {
                    $row->status = SubscriptionDeliveryStatus::Scheduled;
                    $restoredCount++;
                    if ($compRow === null) {
                        $unpairedRestoreCount++;
                    }
                }
                $row->updated_date = null;
                $row->save();

                if ($compRow !== null) {
                    $compRow->delete();
                }
            }

            if ($unpairedRestoreCount > 0) {
                $trailing = $locked->deliveries()
                    ->where('status', SubscriptionDeliveryStatus::Scheduled->value)
                    ->whereNull('order_id')
                    ->whereNull('extension_for_delivery_id')
                    ->where('delivery_date', '>', $to->toDateString())
                    ->orderByDesc('delivery_date')
                    ->limit($unpairedRestoreCount)
                    ->get();

                foreach ($trailing as $row) {
                    $row->delete();
                }
            }

            $this->resequence($locked);
            $newEnd = $this->recalculateEndDate($locked);

            if ($newEnd !== null) {
                $locked->deliveries()
                    ->where('status', SubscriptionDeliveryStatus::SkippedHoliday->value)
                    ->where('delivery_date', '>', $newEnd->toDateString())
                    ->delete();
            }

            if ($resume->equalTo($from)) {
                $lockedPause->status = SubscriptionPauseStatus::Cancelled;
            } else {
                $newTo = $resume->subDay();
                $lockedPause->to_date = $newTo->toDateString();
                $lockedPause->days = (int) $from->diffInDays($newTo) + 1;
                if ($newTo->lt($now->startOfDay())) {
                    $lockedPause->status = SubscriptionPauseStatus::Completed;
                }
            }
            $lockedPause->save();

            if ($locked->status === SubscriptionStatus::Paused) {
                $todayStr = $now->toDateString();
                $stillPaused = $locked->pauses()
                    ->whereIn('status', [SubscriptionPauseStatus::Active->value, SubscriptionPauseStatus::Scheduled->value])
                    ->where('from_date', '<=', $todayStr)
                    ->where('to_date', '>=', $todayStr)
                    ->exists();

                if (! $stillPaused) {
                    $locked->status = $locked->first_delivered_at !== null
                        ? SubscriptionStatus::Active
                        : SubscriptionStatus::Upcoming;
                    $locked->save();
                }
            }

            return $lockedPause;
        }, 5);
    }

    /**
     * Record an admin holiday date and shift every live subscription that has a scheduled delivery on that date.
     */
    public function applyHoliday(CarbonImmutable $date, ?string $reason = null): int
    {
        $day = $date->setTimezone(self::TIMEZONE)->startOfDay();
        $dateStr = $day->toDateString();

        return DB::transaction(function () use ($dateStr, $reason): int {
            SubscriptionHoliday::query()->updateOrCreate(
                ['date' => $dateStr],
                ['reason' => $reason],
            );

            $affectedDeliveries = SubscriptionDelivery::query()
                ->where('delivery_date', $dateStr)
                ->where('status', SubscriptionDeliveryStatus::Scheduled->value)
                ->whereHas('subscription', function ($query): void {
                    $query->whereIn('status', [
                        SubscriptionStatus::Upcoming->value,
                        SubscriptionStatus::Active->value,
                        SubscriptionStatus::Paused->value,
                    ]);
                })
                ->get();

            $count = 0;
            foreach ($affectedDeliveries as $delivery) {
                /** @var Subscription $subscription */
                $subscription = Subscription::query()->lockForUpdate()->findOrFail($delivery->subscription_id);

                $delivery->status = SubscriptionDeliveryStatus::SkippedHoliday;
                $delivery->seq = null;
                $delivery->save();

                $this->appendScheduledDeliveries($subscription, 1);
                $this->resequence($subscription);
                $this->recalculateEndDate($subscription);
                $count++;
            }

            return $count;
        }, 5);
    }

    /**
     * Cancel a subscription.
     * Customers may only cancel before any delivery has been delivered (sets refund_required = true).
     * Admins may cancel at any time (sets refund_required = false when a delivery was already delivered).
     *
     * @throws ValidationException
     */
    public function cancel(
        Subscription $subscription,
        string $actorType = 'customer',
        ?string $reason = null,
        ?CarbonImmutable $now = null,
    ): Subscription {
        $now = ($now ?? CarbonImmutable::now(self::TIMEZONE))->setTimezone(self::TIMEZONE);

        return DB::transaction(function () use ($subscription, $actorType, $reason, $now): Subscription {
            /** @var Subscription $locked */
            $locked = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);

            if ($locked->status === SubscriptionStatus::Cancelled) {
                return $locked;
            }

            $hasDelivered = $locked->deliveries()
                ->where('status', SubscriptionDeliveryStatus::Delivered->value)
                ->exists();

            if ($actorType === 'customer' && $hasDelivered) {
                throw ValidationException::withMessages([
                    'subscription' => 'Subscriptions cannot be cancelled after the first delivery has been completed.',
                ]);
            }

            $locked->deliveries()
                ->where('status', SubscriptionDeliveryStatus::Scheduled->value)
                ->update([
                    'status' => SubscriptionDeliveryStatus::Cancelled->value,
                    'seq' => null,
                ]);

            $locked->pauses()
                ->whereIn('status', [SubscriptionPauseStatus::Scheduled->value, SubscriptionPauseStatus::Active->value])
                ->update(['status' => SubscriptionPauseStatus::Cancelled->value]);

            $locked->status = SubscriptionStatus::Cancelled;
            $locked->live_user_id = null;
            $locked->cancelled_at = $now;
            $locked->cancel_reason = $reason;
            $locked->refund_required = ($actorType === 'customer' && ! $hasDelivered);
            $locked->save();

            return $locked;
        }, 5);
    }

    /**
     * Counts of delivery statuses for a subscription.
     *
     * @return array{
     *     plan_days: int,
     *     delivered: int,
     *     scheduled: int,
     *     skipped_vacation: int,
     *     skipped_holiday: int,
     *     failed: int,
     *     cancelled: int,
     *     remaining: int,
     * }
     */
    public function counts(Subscription $subscription): array
    {
        $rows = $subscription->deliveries()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $delivered = (int) ($rows[SubscriptionDeliveryStatus::Delivered->value] ?? 0);
        $scheduled = (int) ($rows[SubscriptionDeliveryStatus::Scheduled->value] ?? 0);
        $skippedVacation = (int) ($rows[SubscriptionDeliveryStatus::SkippedVacation->value] ?? 0);
        $skippedHoliday = (int) ($rows[SubscriptionDeliveryStatus::SkippedHoliday->value] ?? 0);
        $failed = (int) ($rows[SubscriptionDeliveryStatus::Failed->value] ?? 0);
        $cancelled = (int) ($rows[SubscriptionDeliveryStatus::Cancelled->value] ?? 0);
        $planDays = (int) $subscription->plan_days;

        return [
            'plan_days' => $planDays,
            'delivered' => $delivered,
            'scheduled' => $scheduled,
            'skipped_vacation' => $skippedVacation,
            'skipped_holiday' => $skippedHoliday,
            'failed' => $failed,
            'cancelled' => $cancelled,
            'remaining' => max(0, $planDays - $delivered),
        ];
    }

    /**
     * Recalculate and persist end_date as the date of the last scheduled/delivered/failed delivery.
     */
    public function recalculateEndDate(Subscription $subscription): ?CarbonImmutable
    {
        $lastDate = $subscription->deliveries()
            ->whereIn('status', [
                SubscriptionDeliveryStatus::Scheduled->value,
                SubscriptionDeliveryStatus::Delivered->value,
                SubscriptionDeliveryStatus::Failed->value,
            ])
            ->max('delivery_date');

        $endDate = $lastDate ? CarbonImmutable::parse($lastDate, self::TIMEZONE)->startOfDay() : null;
        $subscription->end_date = $endDate?->toDateString();
        $subscription->save();

        return $endDate;
    }

    /**
     * Read-only: deliveries due on $date (live subscription, status = scheduled, not skipped),
     * with grouped counts by slot and local store.
     *
     * @return array{
     *     date: string,
     *     deliveries: Collection<int, SubscriptionDelivery>,
     *     by_slot: array<string, int>,
     *     by_store: array<string, int>,
     * }
     */
    public function dueOn(CarbonImmutable $date): array
    {
        $dateStr = $date->setTimezone(self::TIMEZONE)->toDateString();

        $deliveries = SubscriptionDelivery::query()
            ->with(['subscription', 'slot', 'localStore'])
            ->where('delivery_date', $dateStr)
            ->where('status', SubscriptionDeliveryStatus::Scheduled->value)
            ->whereHas('subscription', function ($query): void {
                $query->whereIn('status', [
                    SubscriptionStatus::Upcoming->value,
                    SubscriptionStatus::Active->value,
                    SubscriptionStatus::Paused->value,
                ]);
            })
            ->orderBy('delivery_slot_id')
            ->orderBy('local_store_id')
            ->orderBy('id')
            ->get();

        $bySlot = [];
        $byStore = [];

        foreach ($deliveries as $delivery) {
            $slotKey = $delivery->delivery_slot_id !== null ? (string) $delivery->delivery_slot_id : 'unassigned';
            $storeKey = $delivery->local_store_id !== null ? (string) $delivery->local_store_id : 'unassigned';

            $bySlot[$slotKey] = ($bySlot[$slotKey] ?? 0) + 1;
            $byStore[$storeKey] = ($byStore[$storeKey] ?? 0) + 1;
        }

        return [
            'date' => $dateStr,
            'deliveries' => $deliveries,
            'by_slot' => $bySlot,
            'by_store' => $byStore,
        ];
    }

    /**
     * Read-only counts for a delivery date: due, with_order, without_order, failed, skipped.
     *
     * @return array{due: int, with_order: int, without_order: int, failed: int, skipped: int}
     */
    public function dueCountsFor(CarbonImmutable $date): array
    {
        $dateStr = $date->setTimezone(self::TIMEZONE)->toDateString();

        $dueQuery = SubscriptionDelivery::query()
            ->where('delivery_date', $dateStr)
            ->where('status', SubscriptionDeliveryStatus::Scheduled->value)
            ->whereHas('subscription', function ($query): void {
                $query->whereIn('status', [
                    SubscriptionStatus::Upcoming->value,
                    SubscriptionStatus::Active->value,
                    SubscriptionStatus::Paused->value,
                ]);
            });

        $due = (clone $dueQuery)->count();
        $withOrder = (clone $dueQuery)->whereNotNull('order_id')->count();
        $withoutOrder = (clone $dueQuery)->whereNull('order_id')->count();

        $failed = SubscriptionDelivery::query()
            ->where('delivery_date', $dateStr)
            ->where('generation_status', SubscriptionDeliveryGenerationStatus::Failed->value)
            ->count();

        $skipped = SubscriptionDelivery::query()
            ->where('delivery_date', $dateStr)
            ->whereIn('status', [
                SubscriptionDeliveryStatus::SkippedVacation->value,
                SubscriptionDeliveryStatus::SkippedHoliday->value,
            ])
            ->count();

        return [
            'due' => $due,
            'with_order' => $withOrder,
            'without_order' => $withoutOrder,
            'failed' => $failed,
            'skipped' => $skipped,
        ];
    }

    /**
     * @return list<SubscriptionDelivery> Newly created compensating Scheduled rows in date order.
     */
    private function appendScheduledDeliveries(Subscription $subscription, int $count): array
    {
        $maxExisting = $subscription->deliveries()->max('delivery_date');
        $cursor = $maxExisting
            ? CarbonImmutable::parse($maxExisting, self::TIMEZONE)->startOfDay()->addDay()
            : $subscription->start_date->setTimezone(self::TIMEZONE)->startOfDay();

        $holidayDates = $this->holidayDateSet($cursor);
        $addedRows = [];

        while (count($addedRows) < $count) {
            $dateStr = $cursor->toDateString();

            if (isset($holidayDates[$dateStr])) {
                SubscriptionDelivery::query()->updateOrCreate(
                    [
                        'subscription_id' => $subscription->id,
                        'delivery_date' => $dateStr,
                    ],
                    [
                        'seq' => null,
                        'status' => SubscriptionDeliveryStatus::SkippedHoliday,
                        'delivery_slot_id' => $subscription->delivery_slot_id,
                        'local_store_id' => $subscription->local_store_id,
                        'delivery_partner_id' => $subscription->delivery_partner_id,
                        'generation_status' => SubscriptionDeliveryGenerationStatus::Pending,
                    ],
                );
            } else {
                $addedRows[] = SubscriptionDelivery::query()->create([
                    'subscription_id' => $subscription->id,
                    'seq' => null,
                    'delivery_date' => $dateStr,
                    'status' => SubscriptionDeliveryStatus::Scheduled,
                    'delivery_slot_id' => $subscription->delivery_slot_id,
                    'local_store_id' => $subscription->local_store_id,
                    'delivery_partner_id' => $subscription->delivery_partner_id,
                    'generation_status' => SubscriptionDeliveryGenerationStatus::Pending,
                ]);
            }

            $cursor = $cursor->addDay();
        }

        return $addedRows;
    }

    private function resequence(Subscription $subscription): void
    {
        $activeRows = $subscription->deliveries()
            ->whereIn('status', [
                SubscriptionDeliveryStatus::Delivered->value,
                SubscriptionDeliveryStatus::Scheduled->value,
                SubscriptionDeliveryStatus::Failed->value,
            ])
            ->orderBy('delivery_date')
            ->get();

        $seq = 1;
        foreach ($activeRows as $row) {
            if ($row->seq !== $seq) {
                $row->seq = $seq;
                $row->save();
            }
            $seq++;
        }
    }

    /**
     * @return array<string, true>
     */
    private function holidayDateSet(CarbonImmutable $fromDate): array
    {
        $dates = SubscriptionHoliday::query()
            ->where('date', '>=', $fromDate->toDateString())
            ->pluck('date')
            ->all();

        $set = [];
        foreach ($dates as $date) {
            $key = $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : (string) $date;
            $set[$key] = true;
        }

        return $set;
    }

    private function notifyVacation(Subscription $subscription, SubscriptionPause $pause, AdminNotificationType $type, string $message): void
    {
        try {
            AdminOperationalAlertOccurred::dispatch(
                type: $type,
                title: $type->label(),
                message: $message,
                severity: 'info',
                relatedType: 'subscription',
                relatedId: $subscription->id,
                actionUrl: route('admin.subscriptions.show', $subscription->id),
                dedupeKey: $type->value.'-'.$pause->id,
                meta: ['subscription_id' => $subscription->id, 'pause_id' => $pause->id],
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
