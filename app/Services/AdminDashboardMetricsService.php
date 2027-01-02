<?php

namespace App\Services;

use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderItemLineType;
use App\Enums\OrderStatus;
use App\Enums\PartnerAvailabilityStatus;
use App\Models\CustomerProfile;
use App\Models\DeliveryPartner;
use App\Models\Order;
use App\Models\Product;
use App\Models\StoreInventory;
use App\Models\User;
use App\Support\ReportPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AdminDashboardMetricsService
{
    public const TIMEZONE = ReportPeriod::TIMEZONE;

    private readonly ReportingMetrics $reporting;

    public function __construct(?ReportingMetrics $reporting = null)
    {
        $this->reporting = $reporting ?? app(ReportingMetrics::class);
    }

    /**
     * @return array{
     *     can_view_financial: bool,
     *     period_label: string,
     *     period_start: Carbon,
     *     period_end: Carbon,
     *     fy_label: string,
     *     fy_start: Carbon,
     *     fy_end: Carbon,
     *     revenue_paise: ?int,
     *     revenue_captured_paise: ?int,
     *     revenue_refunded_paise: ?int,
     *     orphan_gateway_refunds_paise: ?int,
     *     monthly_revenue_paise: ?int,
     *     fy_revenue_paise: ?int,
     *     orders_count: int,
     *     delivered_count: int,
     *     pending_count: int,
     *     ready_for_dispatch_count: int,
     *     in_transit_count: int,
     *     customers_count: int,
     *     low_stock_count: int,
     *     active_partners_count: int,
     *     failed_delivery_count: int,
     *     chart: array{labels: list<string>, revenue: list<int>, orders: list<int>},
     *     sales_sources: list<array{key: string, label: string, icon: string, bar: string, supported: bool, orders: int, revenue_paise: int, pct: float}>,
     *     top_products: list<array{rank: int, name: string, origin: string, vol: string, val: ?string, pct: int, icon: string, image_url: ?string}>,
     *     recent_orders: list<array<string, ?string>>,
     *     alerts: list<array{type: string, title: string, body: string}>,
     *     upcoming_waves: list<array{slot: string, label: string, count: int}>,
     *     definitions: array<string, string>
     * }
     */
    public function snapshot(User $actor, string $dateRange, string $financialYear, string $chartView, string $orderSearch = ''): array
    {
        $now = Carbon::now(self::TIMEZONE);
        $period = ReportPeriod::fromPreset($dateRange, now: $now);
        $fyPeriod = ReportPeriod::financialYear($financialYear, $now);
        $monthPeriod = ReportPeriod::fromPreset(ReportPeriod::PRESET_THIS_MONTH, now: $now);

        $canViewFinancial = $actor->can('reports.financial.view');
        $canViewOrders = $actor->can('orders.view');
        $canViewCustomers = $actor->can('customers.view');

        $capturedPeriod = $canViewFinancial ? $this->reporting->capturedPaymentsPaise($period) : null;
        $refundedPeriod = $canViewFinancial ? $this->reporting->processedRefundsPaise($period) : null;
        $orphanRefundsPeriod = $canViewFinancial ? $this->reporting->orphanGatewayRefundsPaise($period) : null;
        $netPeriod = $canViewFinancial ? ($capturedPeriod - $refundedPeriod) : null;
        $netMonth = $canViewFinancial ? $this->reporting->netRevenuePaise($monthPeriod) : null;
        $netFy = $canViewFinancial ? $this->reporting->netRevenuePaise($fyPeriod) : null;

        $salesSources = $canViewFinancial ? $this->salesSources($period) : [];
        $topProducts = $this->topProducts($period, $canViewFinancial);
        $lowStockCount = $this->lowStockProductCount($actor);

        return [
            'can_view_financial' => $canViewFinancial,
            'period_label' => $period->label,
            'period_start' => $period->start,
            'period_end' => $period->end,
            'fy_label' => $fyPeriod->label,
            'fy_start' => $fyPeriod->start,
            'fy_end' => $fyPeriod->end,
            'revenue_paise' => $netPeriod,
            'revenue_captured_paise' => $capturedPeriod,
            'revenue_refunded_paise' => $refundedPeriod,
            'orphan_gateway_refunds_paise' => $orphanRefundsPeriod,
            'monthly_revenue_paise' => $netMonth,
            'fy_revenue_paise' => $netFy,
            'orders_count' => $this->ordersPlacedCount($period->start, $period->end),
            'delivered_count' => $this->deliveredCount($period->start, $period->end),
            'pending_count' => $this->pendingOrdersCount(),
            'ready_for_dispatch_count' => $this->readyForDispatchCount(),
            'in_transit_count' => $this->inTransitCount(),
            'customers_count' => $canViewCustomers ? CustomerProfile::query()->count() : 0,
            'low_stock_count' => $lowStockCount,
            'active_partners_count' => DeliveryPartner::query()
                ->where('is_active', true)
                ->where('availability_status', PartnerAvailabilityStatus::Available)
                ->count(),
            'failed_delivery_count' => Order::query()
                ->whereIn('delivery_status', [
                    OrderDeliveryStatus::DeliveryFailed->value,
                    OrderDeliveryStatus::ReturnToStore->value,
                    OrderDeliveryStatus::ReturnedToStore->value,
                ])
                ->count(),
            'chart' => $this->chartSeries($chartView, $period->start, $period->end, $now, $canViewFinancial),
            'sales_sources' => $salesSources,
            'top_products' => $topProducts,
            'recent_orders' => $canViewOrders ? $this->recentOrders($orderSearch, $canViewFinancial) : [],
            'alerts' => $this->alerts($lowStockCount),
            'upcoming_waves' => $this->upcomingWaves($now),
            'definitions' => [
                'revenue' => 'Net = SUM(paid non-sandbox order_payments.captured_amount_paise by paid_at) − SUM(processed non-sandbox order_refunds.amount_paise by processed_at) in Asia/Kolkata. Orphan gateway auto-refunds are tracked separately.',
                'product_line_sales' => 'Product/package/basket line totals after line discounts and admin line adjustments on paid non-sandbox orders (excludes free gifts, delivery charges, and order-level refunds).',
                'orders' => 'Orders with placed_at in the selected half-open [start, end) period (includes unpaid and later-cancelled checkouts).',
                'delivered' => 'Orders with delivery_status=delivered and delivered_at in the selected half-open [start, end) period.',
                'pending' => 'Current backlog: order_status in pending_payment, placed, confirmed, packing.',
                'ready' => 'Ready for dispatch and not yet out for delivery.',
                'in_transit' => 'delivery_status = out_for_delivery.',
                'sales_sources' => 'Attributed by captured non-sandbox order_payments (paid_at in period) joined to orders.source_channel. Unpaid, failed, and sandbox payments are excluded.',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function financialYearOptions(?Carbon $now = null): array
    {
        return ReportPeriod::financialYearOptions($now);
    }

    public function formatPaise(int $paise): string
    {
        $sign = $paise < 0 ? '-' : '';

        return $sign.'₹'.number_format(abs($paise) / 100, 2);
    }

    public function formatPaiseCompact(int $paise): string
    {
        $sign = $paise < 0 ? '-' : '';
        $rupees = abs($paise) / 100;

        if ($rupees >= 100000) {
            return $sign.'₹'.number_format($rupees / 100000, 2).' L';
        }

        return $this->formatPaise($paise);
    }

    private function ordersPlacedCount(Carbon $start, Carbon $end): int
    {
        return Order::query()
            ->whereNotNull('placed_at')
            ->where('placed_at', '>=', $start)
            ->where('placed_at', '<', $end)
            ->count();
    }

    private function deliveredCount(Carbon $start, Carbon $end): int
    {
        return Order::query()
            ->where('delivery_status', OrderDeliveryStatus::Delivered->value)
            ->whereNotNull('delivered_at')
            ->where('delivered_at', '>=', $start)
            ->where('delivered_at', '<', $end)
            ->count();
    }

    private function pendingOrdersCount(): int
    {
        return Order::query()
            ->whereIn('order_status', [
                OrderStatus::PendingPayment->value,
                OrderStatus::Placed->value,
                OrderStatus::Confirmed->value,
                OrderStatus::Packing->value,
            ])
            ->count();
    }

    private function readyForDispatchCount(): int
    {
        return Order::query()
            ->where('order_status', OrderStatus::ReadyForDispatch->value)
            ->whereIn('delivery_status', [
                OrderDeliveryStatus::Unassigned->value,
                OrderDeliveryStatus::StoreAssigned->value,
                OrderDeliveryStatus::PartnerAssigned->value,
            ])
            ->count();
    }

    private function inTransitCount(): int
    {
        return Order::query()
            ->where('delivery_status', OrderDeliveryStatus::OutForDelivery->value)
            ->count();
    }

    private function lowStockProductCount(User $actor): int
    {
        if (! $actor->can('inventory.view')) {
            return 0;
        }

        return (int) StoreInventory::query()
            ->visibleTo($actor)
            ->lowStock()
            ->selectRaw('COUNT(DISTINCT product_id) as aggregate')
            ->value('aggregate');
    }

    /**
     * @return array{labels: list<string>, revenue: list<int>, orders: list<int>}
     */
    private function chartSeries(string $chartView, Carbon $periodStart, Carbon $periodEnd, Carbon $now, bool $canViewFinancial): array
    {
        if ($chartView === 'hourly') {
            $lastIncludedDay = $periodEnd->copy()->subSecond()->startOfDay();
            $day = $lastIncludedDay;
            if ($periodStart->isSameDay($lastIncludedDay)) {
                $day = $periodStart->copy()->startOfDay();
            } elseif ($now->gte($periodStart) && $now->lt($periodEnd)) {
                $day = $now->copy()->startOfDay();
            }

            $labels = [];
            $buckets = [];

            for ($hour = 0; $hour < 24; $hour++) {
                $start = $day->copy()->setTime($hour, 0, 0);
                $labels[] = sprintf('%02d:00', $hour);
                $buckets[] = [$start, $start->copy()->addHour()];
            }

            return $this->bucketedSeries($labels, $buckets, $canViewFinancial);
        }

        if ($chartView === 'weekly') {
            $periodStart = $now->copy()->subDays(6)->startOfDay();
            $periodEnd = $now->copy()->addDay()->startOfDay();
        }

        $labels = [];
        $buckets = [];
        $cursor = $periodStart->copy()->startOfDay();

        while ($cursor->lt($periodEnd)) {
            $start = $cursor->copy()->startOfDay();
            $labels[] = $cursor->format('d M');
            $buckets[] = [$start, $cursor->copy()->addDay()->startOfDay()];
            $cursor->addDay();
        }

        return $this->bucketedSeries($labels, $buckets, $canViewFinancial);
    }

    /**
     * Revenue and placed-order counts for every chart bucket using one revenue pass and one orders query,
     * rather than a set of aggregate queries per bucket.
     *
     * @param  list<string>  $labels
     * @param  list<array{0: Carbon, 1: Carbon}>  $buckets
     * @return array{labels: list<string>, revenue: list<int>, orders: list<int>}
     */
    private function bucketedSeries(array $labels, array $buckets, bool $canViewFinancial): array
    {
        $revenue = $canViewFinancial ? $this->reporting->netRevenueByBucket($buckets) : [];
        $orders = array_fill(0, count($buckets), 0);

        if ($buckets !== []) {
            $placedAt = Order::query()
                ->whereNotNull('placed_at')
                ->where('placed_at', '>=', $buckets[0][0])
                ->where('placed_at', '<', $buckets[count($buckets) - 1][1])
                ->pluck('placed_at');

            foreach ($placedAt as $moment) {
                $index = $this->reporting->bucketIndex($buckets, $moment);
                if ($index !== null) {
                    $orders[$index]++;
                }
            }
        }

        return compact('labels', 'revenue', 'orders');
    }

    /**
     * @return list<array{key: string, label: string, icon: string, bar: string, supported: bool, orders: int, revenue_paise: int, pct: float}>
     */
    private function salesSources(ReportPeriod $period): array
    {
        $rows = $this->reporting->capturedPaymentsByChannel($period);

        $catalog = [
            'storefront' => ['label' => 'Direct Web Portal', 'icon' => 'language', 'bar' => 'bg-secondary', 'supported' => true],
            'admin' => ['label' => 'Admin Manual POS', 'icon' => 'edit_note', 'bar' => 'bg-outline', 'supported' => true],
            'whatsapp' => ['label' => 'WhatsApp Direct Order', 'icon' => 'chat', 'bar' => 'bg-emerald-600', 'supported' => false],
            'phone' => ['label' => 'Customer Phone Desk', 'icon' => 'call', 'bar' => 'bg-amber-600', 'supported' => false],
            'unknown' => ['label' => 'Unattributed / Other', 'icon' => 'help', 'bar' => 'bg-outline-variant', 'supported' => true],
        ];

        $totalRevenue = (int) $rows->sum(fn ($row) => (int) $row->revenue_paise);
        $result = [];

        foreach (['storefront', 'admin', 'whatsapp', 'phone'] as $key) {
            $meta = $catalog[$key];
            $orders = $meta['supported'] ? (int) ($rows[$key]->order_count ?? 0) : 0;
            $revenue = $meta['supported'] ? (int) ($rows[$key]->revenue_paise ?? 0) : 0;
            $result[] = [
                'key' => $key,
                'label' => $meta['label'],
                'icon' => $meta['icon'],
                'bar' => $meta['bar'],
                'supported' => $meta['supported'],
                'orders' => $orders,
                'revenue_paise' => $revenue,
                'pct' => $totalRevenue > 0 ? round(($revenue / $totalRevenue) * 100, 1) : 0.0,
            ];
        }

        $known = ['storefront', 'admin', 'whatsapp', 'phone'];
        $unknownOrders = 0;
        $unknownRevenue = 0;
        foreach ($rows as $channel => $row) {
            if (! in_array((string) $channel, $known, true)) {
                $unknownOrders += (int) $row->order_count;
                $unknownRevenue += (int) $row->revenue_paise;
            }
        }

        if ($unknownOrders > 0) {
            $meta = $catalog['unknown'];
            $result[] = [
                'key' => 'unknown',
                'label' => $meta['label'],
                'icon' => $meta['icon'],
                'bar' => $meta['bar'],
                'supported' => true,
                'orders' => $unknownOrders,
                'revenue_paise' => $unknownRevenue,
                'pct' => $totalRevenue > 0 ? round(($unknownRevenue / $totalRevenue) * 100, 1) : 0.0,
            ];
        }

        return $result;
    }

    /**
     * @return list<array{rank: int, name: string, origin: string, vol: string, val: ?string, pct: int, icon: string, image_url: ?string}>
     */
    private function topProducts(ReportPeriod $period, bool $canViewFinancial): array
    {
        $rows = $this->reporting->paidOrderLineSales($period, 5);

        if ($rows->isEmpty()) {
            return [];
        }

        $productIds = $rows->pluck('product_id')->filter()->unique()->all();

        $imagePaths = $productIds !== []
            ? Product::query()
                ->with(['primaryImage', 'images'])
                ->whereIn('id', $productIds)
                ->get()
                ->mapWithKeys(function ($product): array {
                    $path = $product->primaryImage?->path ?? $product->images->first()?->path;

                    return [$product->id => $path];
                })
            : collect();

        $max = max(1, (int) $rows->max('sales_paise'));
        $icons = ['nutrition', 'grocery', 'grass', 'grain', 'spa'];
        $media = app(StorefrontCatalogueService::class);

        return $rows->values()->map(function ($row, int $index) use ($max, $icons, $imagePaths, $media, $canViewFinancial): array {
            $sales = (int) $row->sales_paise;
            $qty = (float) $row->qty_sum;
            $lineTypeValue = $row->line_type instanceof OrderItemLineType ? $row->line_type->value : (string) $row->line_type;
            $isBasket = $lineTypeValue === OrderItemLineType::WeeklyBasket->value;
            $unit = trim((string) ($row->unit_label ?: ($isBasket ? 'baskets' : 'units')));
            $packageLabel = trim((string) ($row->package_label ?: ''));
            $origin = $isBasket
                ? ($packageLabel !== '' ? 'Weekly Basket · '.$packageLabel : 'Weekly Basket')
                : ($packageLabel !== '' ? $packageLabel : 'Order-line snapshot');

            $path = $isBasket ? null : ($imagePaths[$row->product_id] ?? null);
            $imageUrl = is_string($path) && $path !== '' ? $media->publicImageUrl($path) : null;

            return [
                'rank' => $index + 1,
                'name' => (string) ($row->product_name ?: ($isBasket ? 'Weekly Basket #'.$row->weekly_basket_id : 'Product #'.$row->product_id)),
                'origin' => $origin,
                'vol' => rtrim(rtrim(number_format($qty, 3, '.', ''), '0'), '.').' '.$unit,
                'val' => $canViewFinancial ? $this->formatPaise($sales) : null,
                'pct' => $canViewFinancial ? (int) round(($sales / $max) * 100) : 0,
                'icon' => $isBasket ? 'shopping_basket' : ($icons[$index] ?? 'spa'),
                'image_url' => $imageUrl,
            ];
        })->all();
    }

    /**
     * @return list<array<string, ?string>>
     */
    private function recentOrders(string $orderSearch, bool $canViewFinancial): array
    {
        $query = Order::query()
            ->with(['customerProfile.user'])
            ->orderByDesc('placed_at')
            ->orderByDesc('id')
            ->limit(8);

        $needle = mb_strtolower(trim($orderSearch));
        if ($needle !== '') {
            $query->where(function ($builder) use ($needle): void {
                $builder->whereRaw('LOWER(order_code) LIKE ?', ['%'.$needle.'%'])
                    ->orWhereHas('customerProfile', function ($profile) use ($needle): void {
                        $profile->whereRaw('LOWER(customer_code) LIKE ?', ['%'.$needle.'%'])
                            ->orWhereHas('user', function ($user) use ($needle): void {
                                $user->whereRaw('LOWER(name) LIKE ?', ['%'.$needle.'%']);
                            });
                    });
            });
        }

        return $query->get()->map(function (Order $order) use ($canViewFinancial): array {
            $channel = (string) ($order->source_channel ?: 'unknown');
            [$sourceLabel, $sourceIcon] = match ($channel) {
                'storefront' => ['Web Store', 'language'],
                'admin' => ['Admin', 'edit_note'],
                default => [ucfirst($channel), 'help'],
            };

            $paymentOk = in_array($order->payment_status->value, ['paid', 'partially_refunded'], true);
            $status = $order->order_status->label();
            $variant = match ($order->order_status) {
                OrderStatus::ReadyForDispatch => 'ready',
                OrderStatus::Completed => 'delivered',
                OrderStatus::Packing => 'preparing',
                OrderStatus::Cancelled => 'danger',
                default => 'new',
            };

            if ($order->delivery_status === OrderDeliveryStatus::OutForDelivery) {
                $status = 'Out for Delivery';
                $variant = 'out_for_delivery';
            }

            return [
                'id' => $order->order_code,
                'customer' => $order->customerProfile?->user?->name
                    ?? $order->customerProfile?->customer_code
                    ?? 'Customer',
                'phone' => (string) ($order->customerProfile?->user?->mobile_number ?? '—'),
                'source' => $sourceLabel,
                'source_icon' => $sourceIcon,
                'amount' => $canViewFinancial ? $this->formatPaise((int) $order->payable_amount_paise) : null,
                'payment' => $order->payment_status->label(),
                'payment_ok' => $paymentOk ? '1' : '0',
                'status' => $status,
                'status_variant' => $variant,
                'action' => 'Open',
                'url' => route('admin.orders.show', $order),
            ];
        })->all();
    }

    /**
     * @return list<array{type: string, title: string, body: string}>
     */
    private function alerts(int $lowStockCount): array
    {
        $alerts = [];

        $unassignedReady = Order::query()
            ->where('order_status', OrderStatus::ReadyForDispatch->value)
            ->where('delivery_status', OrderDeliveryStatus::Unassigned->value)
            ->count();

        if ($unassignedReady > 0) {
            $alerts[] = [
                'type' => 'warning',
                'title' => 'Orders Awaiting Partner Assignment',
                'body' => $unassignedReady.' ready-for-dispatch order(s) still have no delivery partner.',
            ];
        }

        if ($lowStockCount > 0) {
            $alerts[] = [
                'type' => 'error',
                'title' => 'Low Stock Threshold Alert',
                'body' => $lowStockCount.' product(s) are at or below their low-stock threshold across visible stores.',
            ];
        }

        return $alerts;
    }

    /**
     * @return list<array{slot: string, label: string, count: int}>
     */
    private function upcomingWaves(Carbon $now): array
    {
        $from = $now->copy()->startOfDay();
        $to = $now->copy()->addDay()->endOfDay();

        /** @var Collection<int, object> $rows */
        $rows = Order::query()
            ->select([
                'scheduled_delivery_date',
                'delivery_slot',
                DB::raw('COUNT(*) as wave_count'),
            ])
            ->whereNotNull('scheduled_delivery_date')
            ->whereBetween('scheduled_delivery_date', [$from->toDateString(), $to->toDateString()])
            ->whereNotIn('order_status', [
                OrderStatus::Cancelled->value,
                OrderStatus::Completed->value,
            ])
            ->groupBy('scheduled_delivery_date', 'delivery_slot')
            ->orderBy('scheduled_delivery_date')
            ->orderBy('delivery_slot')
            ->limit(6)
            ->get();

        return $rows->map(function ($row): array {
            $date = Carbon::parse((string) $row->scheduled_delivery_date, self::TIMEZONE)->format('d M');
            $slot = (string) ($row->delivery_slot ?: 'unspecified');

            return [
                'slot' => $slot,
                'label' => $date.' · '.ucfirst($slot),
                'count' => (int) $row->wave_count,
            ];
        })->all();
    }
}
