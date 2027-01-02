<?php

namespace App\Services;

use App\Enums\DeliverySlot;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderStatus;
use App\Models\DeliveryPartner;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class PartnerDashboardMetricsService
{
    public const TIMEZONE = 'Asia/Kolkata';

    /**
     * @return array{
     *     period_label: string,
     *     stats: array{assigned: int, delivered: int, pending_pickup: int, in_transit: int, failed_returned: int},
     *     chart: array{labels: list<string>, revenue: list<int>, orders: list<int>},
     *     recent_orders: list<array<string, mixed>>,
     *     alerts: list<array{tone: string, icon: string, title: string, message: string, url: string}>,
     *     performance: array{completed: int, on_time_label: string, failed_returned: int, today_remaining: int},
     *     upcoming: list<array{date_label: string, slot_label: string, slot_window: string, count: int}>,
     * }
     */
    public function snapshot(
        User $user,
        DeliveryPartner $partner,
        string $dateRange,
        string $chartView,
        string $orderSearch = '',
    ): array {
        $now = Carbon::now(self::TIMEZONE);
        [$periodStart, $periodEnd, $periodLabel] = $this->resolvePeriod($dateRange, $now);

        $baseQuery = fn () => Order::query()->where('assigned_delivery_partner_id', $partner->id);

        $assignedCount = $baseQuery()
            ->whereBetween('created_at', [$periodStart->copy()->utc(), $periodEnd->copy()->utc()])
            ->count();

        $deliveredCount = $baseQuery()
            ->where('delivery_status', OrderDeliveryStatus::Delivered->value)
            ->whereBetween('updated_at', [$periodStart->copy()->utc(), $periodEnd->copy()->utc()])
            ->count();

        $pendingPickupCount = $baseQuery()
            ->whereIn('delivery_status', [
                OrderDeliveryStatus::PartnerAssigned->value,
                OrderDeliveryStatus::StoreAssigned->value,
            ])
            ->whereNotIn('order_status', [
                OrderStatus::Cancelled->value,
                OrderStatus::Completed->value,
                OrderStatus::ReturnedToStore->value,
            ])
            ->count();

        $inTransitCount = $baseQuery()
            ->where('delivery_status', OrderDeliveryStatus::OutForDelivery->value)
            ->count();

        $failedReturnedCount = $baseQuery()
            ->where(function ($q): void {
                $q->whereIn('delivery_status', [
                    OrderDeliveryStatus::DeliveryFailed->value,
                    OrderDeliveryStatus::ReturnToStore->value,
                ])->orWhereIn('order_status', [
                    OrderStatus::ReturnPending->value,
                    OrderStatus::ReturnedToStore->value,
                ]);
            })
            ->count();

        $todayRemaining = $baseQuery()
            ->whereDate('scheduled_delivery_date', $now->toDateString())
            ->whereIn('delivery_status', [
                OrderDeliveryStatus::PartnerAssigned->value,
                OrderDeliveryStatus::OutForDelivery->value,
                OrderDeliveryStatus::DeliveryFailed->value,
            ])
            ->whereNotIn('order_status', [
                OrderStatus::Cancelled->value,
                OrderStatus::Completed->value,
                OrderStatus::ReturnedToStore->value,
            ])
            ->count();

        return [
            'period_label' => $periodLabel,
            'stats' => [
                'assigned' => $assignedCount,
                'delivered' => $deliveredCount,
                'pending_pickup' => $pendingPickupCount,
                'in_transit' => $inTransitCount,
                'failed_returned' => $failedReturnedCount,
            ],
            'chart' => $this->chartSeries($partner, $chartView, $periodStart, $periodEnd, $now),
            'recent_orders' => $this->recentOrders($partner, $orderSearch),
            'alerts' => $this->alerts($user, $partner, $now),
            'performance' => [
                'completed' => $deliveredCount,
                'on_time_label' => 'Not enough data yet',
                'failed_returned' => $failedReturnedCount,
                'today_remaining' => $todayRemaining,
            ],
            'upcoming' => $this->upcomingDeliveries($partner, $now),
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: string}
     */
    private function resolvePeriod(string $dateRange, Carbon $now): array
    {
        return match ($dateRange) {
            '7d' => [
                $now->copy()->subDays(6)->startOfDay(),
                $now->copy()->endOfDay(),
                'Last 7 Days',
            ],
            'month' => [
                $now->copy()->startOfMonth()->startOfDay(),
                $now->copy()->endOfDay(),
                $now->format('F Y'),
            ],
            default => [
                $now->copy()->startOfDay(),
                $now->copy()->endOfDay(),
                'Today ('.$now->format('d M').')',
            ],
        };
    }

    /**
     * @return array{labels: list<string>, revenue: list<int>, orders: list<int>}
     */
    private function chartSeries(
        DeliveryPartner $partner,
        string $chartView,
        Carbon $periodStart,
        Carbon $periodEnd,
        Carbon $now,
    ): array {
        $labels = [];
        $buckets = [];

        if ($chartView === 'hourly') {
            $day = $periodStart->copy()->startOfDay();
            for ($hour = 6; $hour <= 22; $hour += 2) {
                $bStart = $day->copy()->setTime($hour, 0, 0);
                $bEnd = $bStart->copy()->addHours(2)->subSecond();
                $labels[] = $bStart->format('g A');
                $buckets[] = [$bStart->utc(), $bEnd->utc()];
            }
        } elseif ($chartView === 'weekly') {
            for ($i = 6; $i >= 0; $i--) {
                $day = $now->copy()->subDays($i)->startOfDay();
                $labels[] = $day->format('D');
                $buckets[] = [$day->copy()->utc(), $day->copy()->endOfDay()->utc()];
            }
        } else {
            $cursor = $periodStart->copy()->startOfDay();
            $endDay = $periodEnd->copy()->startOfDay();
            while ($cursor->lte($endDay) && count($buckets) < 31) {
                $labels[] = $cursor->format('d M');
                $buckets[] = [$cursor->copy()->utc(), $cursor->copy()->endOfDay()->utc()];
                $cursor->addDay();
            }
        }

        if ($buckets === []) {
            return ['labels' => [], 'revenue' => [], 'orders' => []];
        }

        $rangeStart = $buckets[0][0];
        $rangeEnd = $buckets[count($buckets) - 1][1];

        $timestamps = Order::query()
            ->where('assigned_delivery_partner_id', $partner->id)
            ->whereBetween('created_at', [$rangeStart, $rangeEnd])
            ->pluck('created_at');

        $counts = array_fill(0, count($buckets), 0);
        foreach ($timestamps as $ts) {
            if ($ts === null) {
                continue;
            }
            $carbonTs = Carbon::parse($ts)->utc();
            foreach ($buckets as $idx => [$bStart, $bEnd]) {
                if ($carbonTs->between($bStart, $bEnd)) {
                    $counts[$idx]++;
                    break;
                }
            }
        }

        return [
            'labels' => $labels,
            'revenue' => [],
            'orders' => $counts,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recentOrders(DeliveryPartner $partner, string $orderSearch): array
    {
        $query = Order::query()
            ->where('assigned_delivery_partner_id', $partner->id)
            ->with(['serviceArea.area', 'customerAddress'])
            ->withCount('items')
            ->latest('id');

        $search = trim($orderSearch);
        if ($search !== '') {
            $like = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($like): void {
                $q->whereRaw('LOWER(order_code) LIKE ?', [$like])
                    ->orWhereRaw("LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(delivery_address_snapshot, '$.area_name')), '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(delivery_address_snapshot, '$.pincode')), '')) LIKE ?", [$like]);
            });
        }

        return $query->limit(8)->get()->map(function (Order $order): array {
            $addr = $order->delivery_address_snapshot ?? [];
            $area = trim((string) ($addr['area_name'] ?? $order->serviceArea?->area?->name ?? ''));
            $pin = trim((string) ($addr['pincode'] ?? $order->serviceArea?->pincode ?? ''));
            $location = trim(implode(', ', array_filter([$area, $pin])));

            $slot = $order->delivery_slot instanceof DeliverySlot
                ? $order->delivery_slot
                : (is_string($order->delivery_slot) ? DeliverySlot::tryFrom($order->delivery_slot) : null);
            $slotLabel = $slot !== null
                ? trim($slot->label().($slot->window() !== '' ? ' ('.$slot->window().')' : ''))
                : (is_string($order->delivery_slot) && $order->delivery_slot !== '' ? ucfirst($order->delivery_slot) : 'Unscheduled');

            $isSubscription = str_starts_with(strtoupper((string) $order->order_code), 'NB-SUB-')
                || str_starts_with((string) ($order->place_idempotency_key ?? ''), 'sub-del-');

            return [
                'id' => $order->id,
                'order_code' => $order->order_code,
                'location' => $location !== '' ? $location : '—',
                'has_exact_pin' => \App\Support\MapsLink::resolveForOrder($order)['has_exact_pin'],
                'slot' => $slotLabel,
                'item_count' => (int) ($order->items_count ?? 0),
                'status_label' => $order->delivery_status?->label() ?? $order->order_status?->label() ?? 'Assigned',
                'status_variant' => $order->delivery_status?->badgeColor() ?? 'new',
                'is_subscription' => $isSubscription,
                'url' => route('admin.partner.deliveries.show', $order),
            ];
        })->all();
    }

    /**
     * @return list<array{tone: string, icon: string, title: string, message: string, url: string}>
     */
    private function alerts(User $user, DeliveryPartner $partner, Carbon $now): array
    {
        $alerts = [];

        // (a) Unread delivery lifecycle notifications
        $unreadAssigned = $user->unreadNotifications()
            ->whereIn('data->type', [
                'delivery.assigned',
                'delivery_assigned',
                'delivery.out_for_delivery',
                'delivery.reattempt',
                'delivery.return_to_store',
            ])
            ->latest()
            ->limit(5)
            ->get();

        $assignedOrderIds = $unreadAssigned
            ->pluck('data.related_id')
            ->filter()
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->all();

        $validOrders = $assignedOrderIds === []
            ? collect()
            : Order::query()
                ->where('assigned_delivery_partner_id', $partner->id)
                ->whereIn('id', $assignedOrderIds)
                ->get()
                ->keyBy('id');

        foreach ($unreadAssigned as $notification) {
            $orderId = (int) ($notification->data['related_id'] ?? 0);
            $order = $validOrders->get($orderId);
            if ($order === null) {
                continue;
            }
            $title = (string) ($notification->data['title'] ?? '');
            if (str_contains(mb_strtolower($title), 'unassigned')) {
                continue;
            }
            $type = (string) ($notification->data['type'] ?? '');
            if ($type === 'delivery.out_for_delivery') {
                $alerts[] = [
                    'tone' => 'warning',
                    'icon' => 'local_shipping',
                    'title' => 'Out for delivery · pick up now',
                    'message' => "Order {$order->order_code} is out for delivery. Please pick it up.",
                    'url' => route('admin.partner.deliveries.show', $order),
                ];
            } elseif ($type === 'delivery.reattempt') {
                $alerts[] = [
                    'tone' => 'warning',
                    'icon' => 'replay',
                    'title' => 'Reattempt · deliver again',
                    'message' => "Order {$order->order_code} is back out for delivery. Please deliver again.",
                    'url' => route('admin.partner.deliveries.show', $order),
                ];
            } elseif ($type === 'delivery.return_to_store') {
                $alerts[] = [
                    'tone' => 'error',
                    'icon' => 'assignment_return',
                    'title' => 'Return to store',
                    'message' => "Order {$order->order_code} is being returned to the store.",
                    'url' => route('admin.partner.deliveries.show', $order),
                ];
            } else {
                $alerts[] = [
                    'tone' => 'info',
                    'icon' => 'notifications_active',
                    'title' => 'New order assigned to you',
                    'message' => "Order {$order->order_code} is ready for your review.",
                    'url' => route('admin.partner.deliveries.show', $order),
                ];
            }
        }

        // (b) Slot starting within the next 60 minutes (not yet picked up)
        $slotStartHours = [
            DeliverySlot::Morning->value => 7,
            DeliverySlot::Afternoon->value => 12,
            DeliverySlot::Evening->value => 16,
        ];
        $todayPending = Order::query()
            ->where('assigned_delivery_partner_id', $partner->id)
            ->whereDate('scheduled_delivery_date', $now->toDateString())
            ->whereIn('delivery_status', [
                OrderDeliveryStatus::PartnerAssigned->value,
                OrderDeliveryStatus::StoreAssigned->value,
            ])
            ->whereNotIn('order_status', [
                OrderStatus::Cancelled->value,
                OrderStatus::Completed->value,
                OrderStatus::ReturnedToStore->value,
            ])
            ->get();

        foreach ($todayPending as $order) {
            $slot = $order->delivery_slot instanceof DeliverySlot
                ? $order->delivery_slot
                : (is_string($order->delivery_slot) ? DeliverySlot::tryFrom($order->delivery_slot) : null);
            $slotValue = $slot?->value ?? '';
            if (! array_key_exists($slotValue, $slotStartHours)) {
                continue;
            }
            $slotStart = $now->copy()->startOfDay()->setTime($slotStartHours[$slotValue], 0, 0);
            $minutesUntil = $now->diffInMinutes($slotStart, false);
            if ($minutesUntil >= 0 && $minutesUntil <= 60) {
                $slotLabel = $slot->label().' ('.$slot->window().')';
                $alerts[] = [
                    'tone' => 'warning',
                    'icon' => 'schedule',
                    'title' => 'Slot starting soon',
                    'message' => "Order {$order->order_code} · {$slotLabel}",
                    'url' => route('admin.partner.deliveries.show', $order),
                ];
            }
        }

        // (c) Failed / returned runs needing attention
        $failedOrders = Order::query()
            ->where('assigned_delivery_partner_id', $partner->id)
            ->where(function ($q): void {
                $q->whereIn('delivery_status', [
                    OrderDeliveryStatus::DeliveryFailed->value,
                    OrderDeliveryStatus::ReturnToStore->value,
                ])->orWhereIn('order_status', [
                    OrderStatus::ReturnPending->value,
                    OrderStatus::ReturnedToStore->value,
                ]);
            })
            ->latest('updated_at')
            ->limit(5)
            ->get();

        foreach ($failedOrders as $order) {
            $alerts[] = [
                'tone' => 'error',
                'icon' => 'warning',
                'title' => 'Failed / returned run needs attention',
                'message' => "Order {$order->order_code} · ".($order->delivery_status?->label() ?? 'Needs attention'),
                'url' => route('admin.partner.deliveries.show', $order),
            ];
        }

        return $alerts;
    }

    /**
     * @return list<array{date_label: string, slot_label: string, slot_window: string, count: int}>
     */
    private function upcomingDeliveries(DeliveryPartner $partner, Carbon $now): array
    {
        /** @var Collection<int, Order> $rows */
        $rows = Order::query()
            ->where('assigned_delivery_partner_id', $partner->id)
            ->whereNotNull('scheduled_delivery_date')
            ->whereDate('scheduled_delivery_date', '>=', $now->toDateString())
            ->whereNotIn('order_status', [
                OrderStatus::Cancelled->value,
                OrderStatus::Completed->value,
                OrderStatus::ReturnedToStore->value,
            ])
            ->whereNotIn('delivery_status', [
                OrderDeliveryStatus::Delivered->value,
            ])
            ->orderBy('scheduled_delivery_date')
            ->get(['id', 'scheduled_delivery_date', 'delivery_slot']);

        $grouped = [];
        foreach ($rows as $order) {
            $dateStr = $order->scheduled_delivery_date->toDateString();
            $slot = $order->delivery_slot instanceof DeliverySlot
                ? $order->delivery_slot
                : (is_string($order->delivery_slot) ? DeliverySlot::tryFrom($order->delivery_slot) : null);
            $slotKey = $slot?->value ?? 'unscheduled';
            $key = $dateStr.'|'.$slotKey;

            if (! isset($grouped[$key])) {
                $dateObj = Carbon::parse($dateStr, self::TIMEZONE);
                $grouped[$key] = [
                    'date_label' => $dateObj->isToday()
                        ? 'Today ('.$dateObj->format('d M').')'
                        : ($dateObj->isTomorrow() ? 'Tomorrow ('.$dateObj->format('d M').')' : $dateObj->format('D, d M')),
                    'slot_label' => $slot?->label() ?? 'Scheduled',
                    'slot_window' => $slot?->window() ?? '',
                    'count' => 0,
                ];
            }
            $grouped[$key]['count']++;
        }

        return array_values($grouped);
    }
}
