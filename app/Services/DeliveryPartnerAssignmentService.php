<?php

namespace App\Services;

use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderStatus;
use App\Models\DeliveryPartner;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\OrderAssignmentHistory;
use App\Models\ServiceArea;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Single shared balanced delivery-partner auto-assignment selector.
 *
 * Strategy: balanced (round-robin with load awareness):
 *  1. Fewest non-terminal orders for the SAME scheduled_delivery_date
 *  2. Fewest non-terminal orders OVERALL
 *  3. Oldest last-assigned timestamp (derived from order_assignment_histories; no migration)
 *  4. Lowest delivery_partners.id
 */
class DeliveryPartnerAssignmentService
{
    public const TIMEZONE = 'Asia/Kolkata';

    public const STRATEGY_BALANCED = 'balanced';

    public function __construct(
        private readonly AssignmentEligibilityService $eligibility,
    ) {}

    /**
     * Pick the fairest eligible partner for an order.
     * Returns null when no eligible partner exists.
     *
     * @return array{partner: DeliveryPartner, strategy: string, same_date_count: int, total_open_count: int, last_assigned_at: ?string}|null
     */
    public function pickFor(
        Order $order,
        ?LocalStore $store = null,
        ?ServiceArea $serviceArea = null,
        bool $includeIndependentFallback = false,
    ): ?array {
        $resolvedStore = $store ?? $order->assignedStore;
        $resolvedArea = $serviceArea ?? $order->serviceArea;

        if ($resolvedArea === null) {
            return null;
        }

        $candidates = collect();
        if ($resolvedStore !== null) {
            $candidates = $this->eligibility->eligiblePartnersForStore($resolvedStore, $resolvedArea);
        }

        if ($candidates->isEmpty() && $includeIndependentFallback) {
            $candidates = $this->eligibility->eligibleIndependentPartnersForAutoAssign($resolvedArea);
        }

        if ($candidates->isEmpty()) {
            return null;
        }

        $dateStr = $order->scheduled_delivery_date?->toDateString()
            ?? CarbonImmutable::now(self::TIMEZONE)->toDateString();

        return $this->pickFromCandidates($candidates, $dateStr);
    }

    /**
     * Pick the fairest partner from an already-filtered candidate collection.
     *
     * @param  Collection<int, DeliveryPartner>  $candidates
     * @return array{partner: DeliveryPartner, strategy: string, same_date_count: int, total_open_count: int, last_assigned_at: ?string}|null
     */
    public function pickFromCandidates(Collection $candidates, ?string $dateStr = null): ?array
    {
        if ($candidates->isEmpty()) {
            return null;
        }

        $targetDate = $dateStr ?? CarbonImmutable::now(self::TIMEZONE)->toDateString();
        $candidateIds = $candidates->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all();

        $terminalOrderStatuses = [
            OrderStatus::Cancelled->value,
            OrderStatus::Completed->value,
            OrderStatus::ReturnedToStore->value,
        ];
        $terminalDeliveryStatuses = [
            OrderDeliveryStatus::Delivered->value,
            OrderDeliveryStatus::Cancelled->value,
            OrderDeliveryStatus::DeliveryFailed->value,
            OrderDeliveryStatus::ReturnedToStore->value,
        ];

        $sameDateCounts = Order::query()
            ->selectRaw('assigned_delivery_partner_id, COUNT(*) as aggregate')
            ->whereIn('assigned_delivery_partner_id', $candidateIds)
            ->whereDate('scheduled_delivery_date', $targetDate)
            ->whereNotIn('order_status', $terminalOrderStatuses)
            ->whereNotIn('delivery_status', $terminalDeliveryStatuses)
            ->groupBy('assigned_delivery_partner_id')
            ->pluck('aggregate', 'assigned_delivery_partner_id');

        $totalOpenCounts = Order::query()
            ->selectRaw('assigned_delivery_partner_id, COUNT(*) as aggregate')
            ->whereIn('assigned_delivery_partner_id', $candidateIds)
            ->whereNotIn('order_status', $terminalOrderStatuses)
            ->whereNotIn('delivery_status', $terminalDeliveryStatuses)
            ->groupBy('assigned_delivery_partner_id')
            ->pluck('aggregate', 'assigned_delivery_partner_id');

        $lastAssignedMap = OrderAssignmentHistory::query()
            ->selectRaw('new_partner_id, MAX(created_at) as last_at')
            ->where('assignment_type', 'partner')
            ->whereIn('new_partner_id', $candidateIds)
            ->groupBy('new_partner_id')
            ->pluck('last_at', 'new_partner_id');

        /** @var DeliveryPartner|null $selected */
        $selected = $candidates
            ->sortBy(static function (DeliveryPartner $p) use ($sameDateCounts, $totalOpenCounts, $lastAssignedMap): array {
                $lastRaw = $lastAssignedMap->get($p->id);
                $lastTs = $lastRaw ? strtotime((string) $lastRaw) : 0;

                return [
                    (int) $sameDateCounts->get($p->id, 0),
                    (int) $totalOpenCounts->get($p->id, 0),
                    $lastTs === false ? 0 : $lastTs,
                    (int) $p->id,
                ];
            })
            ->first();

        if ($selected === null) {
            return null;
        }

        $lastRaw = $lastAssignedMap->get($selected->id);

        return [
            'partner' => $selected,
            'strategy' => self::STRATEGY_BALANCED,
            'same_date_count' => (int) $sameDateCounts->get($selected->id, 0),
            'total_open_count' => (int) $totalOpenCounts->get($selected->id, 0),
            'last_assigned_at' => $lastRaw ? (string) $lastRaw : null,
        ];
    }
}
