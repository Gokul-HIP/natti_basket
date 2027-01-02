<?php

namespace App\Services;

use App\Enums\OrderDeliveryStatus;
use App\Enums\SubscriptionDeliveryGenerationStatus;
use App\Enums\SubscriptionDeliveryStatus;
use App\Models\SubscriptionDelivery;
use App\Models\User;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Operations visibility and one-click manual retry for daily subscription deliveries.
 */
class SubscriptionOpsService
{
    public const TIMEZONE = 'Asia/Kolkata';

    public function __construct(
        private readonly SubscriptionDailyOrderService $dailyOrderService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Compute operational counts for a given delivery date over non-skipped rows.
     *
     * @return array{date: string, due: int, created: int, not_created: int, generation_failed: int, delivered: int, delivery_failed: int, in_progress: int}
     */
    public function dayStats(CarbonImmutable $date): array
    {
        $dateStr = $date->setTimezone(self::TIMEZONE)->toDateString();

        $rows = SubscriptionDelivery::query()
            ->with('order:id,delivery_status')
            ->whereDate('delivery_date', $dateStr)
            ->whereNotIn('status', [
                SubscriptionDeliveryStatus::SkippedVacation->value,
                SubscriptionDeliveryStatus::SkippedHoliday->value,
            ])
            ->get();

        $due = $rows->count();
        $created = 0;
        $notCreated = 0;
        $generationFailed = 0;
        $delivered = 0;
        $deliveryFailed = 0;

        foreach ($rows as $row) {
            if ($row->order_id !== null) {
                $created++;
                $orderDeliveryStatus = $row->order?->delivery_status;

                if ($row->status === SubscriptionDeliveryStatus::Delivered || $orderDeliveryStatus === OrderDeliveryStatus::Delivered) {
                    $delivered++;
                } elseif (in_array($orderDeliveryStatus, [
                    OrderDeliveryStatus::DeliveryFailed,
                    OrderDeliveryStatus::ReturnToStore,
                    OrderDeliveryStatus::ReturnedToStore,
                ], true)) {
                    $deliveryFailed++;
                }
            } else {
                $notCreated++;
                if ($row->generation_status === SubscriptionDeliveryGenerationStatus::Failed) {
                    $generationFailed++;
                }
            }
        }

        $inProgress = max(0, $created - $delivered - $deliveryFailed);

        return [
            'date' => $dateStr,
            'due' => $due,
            'created' => $created,
            'not_created' => $notCreated,
            'generation_failed' => $generationFailed,
            'delivered' => $delivered,
            'delivery_failed' => $deliveryFailed,
            'in_progress' => $inProgress,
        ];
    }

    /**
     * Manually retry creating orders for all Scheduled rows of $date with no order yet
     * (including generation_status = failed; resets retry counter for manual runs).
     *
     * @return array{date: string, created: int, failed: int, already_created: int}
     */
    public function retryDay(CarbonImmutable $date, User $actor): array
    {
        abort_unless($actor->can('subscriptions.manage'), 403);

        $dateStr = $date->setTimezone(self::TIMEZONE)->toDateString();

        $rows = SubscriptionDelivery::query()
            ->whereDate('delivery_date', $dateStr)
            ->where('status', SubscriptionDeliveryStatus::Scheduled->value)
            ->orderBy('id')
            ->get();

        $created = 0;
        $failed = 0;
        $alreadyCreated = 0;

        foreach ($rows as $row) {
            if ($row->order_id !== null) {
                $alreadyCreated++;

                continue;
            }

            // Reset attempt counter so a manual admin retry gets a clean attempt.
            if ($row->generation_status === SubscriptionDeliveryGenerationStatus::Failed) {
                $row->update([
                    'generation_status' => SubscriptionDeliveryGenerationStatus::Pending,
                    'generation_error' => null,
                ]);
            }

            try {
                $order = $this->dailyOrderService->createOrderForSingleDelivery($row->fresh(), $actor);
                if ($order !== null) {
                    $created++;
                } else {
                    $alreadyCreated++;
                }
            } catch (Throwable) {
                $failed++;
            }
        }

        $this->auditLogger->log(
            action: 'subscription.ops_retry_day',
            targetLabel: "subscription-date:{$dateStr}",
            newState: [
                'date' => $dateStr,
                'created' => $created,
                'failed' => $failed,
                'already_created' => $alreadyCreated,
                'actor_id' => $actor->id,
            ],
        );

        return [
            'date' => $dateStr,
            'created' => $created,
            'failed' => $failed,
            'already_created' => $alreadyCreated,
        ];
    }
}
