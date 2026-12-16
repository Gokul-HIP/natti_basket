<?php

namespace App\Services;

use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderItemLineType;
use App\Enums\OrderPaymentRecordStatus;
use App\Enums\OrderRefundStatus;
use App\Enums\OrderStatus;
use App\Enums\PartnerAvailabilityStatus;
use App\Models\CustomerProfile;
use App\Models\DeliveryPartner;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\OrderRefund;
use App\Models\Product;
use App\Models\StoreInventory;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AdminDashboardMetricsService
{
    public const TIMEZONE = 'Asia/Kolkata';

    /**
     * @return array{
     *     period_label: string,
     *     period_start: Carbon,
     *     period_end: Carbon,
     *     fy_label: string,
     *     fy_start: Carbon,
     *     fy_end: Carbon,
     *     revenue_paise: int,
     *     revenue_captured_paise: int,
     *     revenue_refunded_paise: int,
     *     monthly_revenue_paise: int,
     *     fy_revenue_paise: int,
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
     *     top_products: list<array{rank: int, name: string, origin: string, vol: string, val: string, pct: int, icon: string}>,
     *     recent_orders: list<array<string, string>>,
     *     alerts: list<array{type: string, title: string, body: string}>,
     *     upcoming_waves: list<array{slot: string, label: string, count: int}>,
     *     definitions: array<string, string>
     * }
     */
    public function snapshot(User $actor, string $dateRange, string $financialYear, string $chartView, string $orderSearch = ''): array
    {
        $now = Carbon::now(self::TIMEZONE);
        [$periodStart, $periodEnd, $periodLabel] = $this->resolvePeriod($dateRange, $now);
        [$fyStart, $fyEnd, $fyLabel] = $this->resolveFinancialYear($financialYear, $now);
        $monthStart = $now->copy()->startOfMonth();
        $monthEnd = $now->copy()->endOfMonth();

        $capturedPeriod = $this->sumCapturedPaise($periodStart, $periodEnd);
        $refundedPeriod = $this->sumRefundedPaise($periodStart, $periodEnd);
        $netPeriod = max(0, $capturedPeriod - $refundedPeriod);

        $capturedMonth = $this->sumCapturedPaise($monthStart, $monthEnd);
        $refundedMonth = $this->sumRefundedPaise($monthStart, $monthEnd);
        $netMonth = max(0, $capturedMonth - $refundedMonth);

        $capturedFy = $this->sumCapturedPaise($fyStart, $fyEnd);
        $refundedFy = $this->sumRefundedPaise($fyStart, $fyEnd);
        $netFy = max(0, $capturedFy - $refundedFy);

        $salesSources = $this->salesSources($periodStart, $periodEnd);
        $topProducts = $this->topProducts($periodStart, $periodEnd);
        $lowStockCount = $this->lowStockProductCount($actor);

        return [
            'period_label' => $periodLabel,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'fy_label' => $fyLabel,
            'fy_start' => $fyStart,
            'fy_end' => $fyEnd,
            'revenue_paise' => $netPeriod,
            'revenue_captured_paise' => $capturedPeriod,
            'revenue_refunded_paise' => $refundedPeriod,
            'monthly_revenue_paise' => $netMonth,
            'fy_revenue_paise' => $netFy,
            'orders_count' => $this->ordersPlacedCount($periodStart, $periodEnd),
            'delivered_count' => $this->deliveredCount($periodStart, $periodEnd),
            'pending_count' => $this->pendingOrdersCount(),
            'ready_for_dispatch_count' => $this->readyForDispatchCount(),
            'in_transit_count' => $this->inTransitCount(),
            'customers_count' => CustomerProfile::query()->count(),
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
            'chart' => $this->chartSeries($chartView, $periodStart, $periodEnd, $now),
            'sales_sources' => $salesSources,
            'top_products' => $topProducts,
            'recent_orders' => $this->recentOrders($orderSearch),
            'alerts' => $this->alerts($lowStockCount),
            'upcoming_waves' => $this->upcomingWaves($now),
            'definitions' => [
                'revenue' => 'Net = SUM(paid order_payments.captured_amount_paise) − SUM(processed order_refunds.amount_paise) in the selected period (Asia/Kolkata). Unpaid and failed payments are excluded.',
                'orders' => 'Orders with placed_at in the selected period (includes unpaid and later-cancelled checkouts).',
                'delivered' => 'Orders with delivery_status=delivered and delivered_at in the selected period.',
                'pending' => 'Current backlog: order_status in pending_payment, placed, confirmed, packing.',
                'ready' => 'Ready for dispatch and not yet out for delivery.',
                'in_transit' => 'delivery_status = out_for_delivery.',
                'sales_sources' => 'Only storefront and admin source_channel values exist in the schema. WhatsApp and Phone Desk are unsupported.',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function financialYearOptions(?Carbon $now = null): array
    {
        $now ??= Carbon::now(self::TIMEZONE);
        $currentKey = $this->financialYearKey($now);
        $previous = $now->copy()->subYear();
        $previousKey = $this->financialYearKey($previous);

        return [
            $currentKey => 'FY '.$currentKey,
            $previousKey => 'FY '.$previousKey,
        ];
    }

    public function formatPaise(int $paise): string
    {
        return '₹'.number_format($paise / 100, 2);
    }

    public function formatPaiseCompact(int $paise): string
    {
        $rupees = $paise / 100;

        if ($rupees >= 100000) {
            return '₹'.number_format($rupees / 100000, 2).' L';
        }

        return $this->formatPaise($paise);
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
                $now->copy()->startOfMonth(),
                $now->copy()->endOfMonth(),
                'This Month ('.$now->format('M Y').')',
            ],
            default => [
                $now->copy()->startOfDay(),
                $now->copy()->endOfDay(),
                'Today ('.$now->format('d M').')',
            ],
        };
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: string}
     */
    private function resolveFinancialYear(string $financialYear, Carbon $now): array
    {
        if (! preg_match('/^(\d{4})-(\d{2})$/', $financialYear, $matches)) {
            $financialYear = $this->financialYearKey($now);
            preg_match('/^(\d{4})-(\d{2})$/', $financialYear, $matches);
        }

        $startYear = (int) $matches[1];
        $start = Carbon::create($startYear, 4, 1, 0, 0, 0, self::TIMEZONE)->startOfDay();
        $end = Carbon::create($startYear + 1, 3, 31, 23, 59, 59, self::TIMEZONE)->endOfDay();

        return [$start, $end, 'FY '.$financialYear];
    }

    private function financialYearKey(Carbon $date): string
    {
        $startYear = $date->month >= 4 ? $date->year : $date->year - 1;
        $endYearShort = substr((string) ($startYear + 1), -2);

        return $startYear.'-'.$endYearShort;
    }

    private function sumCapturedPaise(Carbon $start, Carbon $end): int
    {
        return (int) OrderPayment::query()
            ->where('status', OrderPaymentRecordStatus::Paid->value)
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$start, $end])
            ->sum('captured_amount_paise');
    }

    private function sumRefundedPaise(Carbon $start, Carbon $end): int
    {
        return (int) OrderRefund::query()
            ->where('status', OrderRefundStatus::Processed->value)
            ->whereNotNull('processed_at')
            ->whereBetween('processed_at', [$start, $end])
            ->sum('amount_paise');
    }

    private function ordersPlacedCount(Carbon $start, Carbon $end): int
    {
        return Order::query()
            ->whereNotNull('placed_at')
            ->whereBetween('placed_at', [$start, $end])
            ->count();
    }

    private function deliveredCount(Carbon $start, Carbon $end): int
    {
        return Order::query()
            ->where('delivery_status', OrderDeliveryStatus::Delivered->value)
            ->whereNotNull('delivered_at')
            ->whereBetween('delivered_at', [$start, $end])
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
    private function chartSeries(string $chartView, Carbon $periodStart, Carbon $periodEnd, Carbon $now): array
    {
        if ($chartView === 'hourly') {
            $day = $periodEnd->copy()->startOfDay();
            if ($periodStart->isSameDay($periodEnd)) {
                $day = $periodStart->copy()->startOfDay();
            } elseif ($now->betweenIncluded($periodStart, $periodEnd)) {
                $day = $now->copy()->startOfDay();
            }

            $labels = [];
            $revenue = [];
            $orders = [];

            for ($hour = 0; $hour < 24; $hour++) {
                $start = $day->copy()->setTime($hour, 0, 0);
                $end = $day->copy()->setTime($hour, 59, 59);
                $labels[] = sprintf('%02d:00', $hour);
                $captured = $this->sumCapturedPaise($start, $end);
                $refunded = $this->sumRefundedPaise($start, $end);
                $revenue[] = max(0, $captured - $refunded);
                $orders[] = $this->ordersPlacedCount($start, $end);
            }

            return compact('labels', 'revenue', 'orders');
        }

        $days = max(1, (int) $periodStart->copy()->startOfDay()->diffInDays($periodEnd->copy()->startOfDay()) + 1);
        if ($chartView === 'weekly') {
            $days = 7;
            $periodStart = $now->copy()->subDays(6)->startOfDay();
            $periodEnd = $now->copy()->endOfDay();
        }

        $labels = [];
        $revenue = [];
        $orders = [];
        $cursor = $periodStart->copy()->startOfDay();
        $last = $periodEnd->copy()->startOfDay();

        while ($cursor->lte($last)) {
            $start = $cursor->copy()->startOfDay();
            $end = $cursor->copy()->endOfDay();
            $labels[] = $cursor->format('d M');
            $captured = $this->sumCapturedPaise($start, $end);
            $refunded = $this->sumRefundedPaise($start, $end);
            $revenue[] = max(0, $captured - $refunded);
            $orders[] = $this->ordersPlacedCount($start, $end);
            $cursor->addDay();
        }

        return compact('labels', 'revenue', 'orders');
    }

    /**
     * @return list<array{key: string, label: string, icon: string, bar: string, supported: bool, orders: int, revenue_paise: int, pct: float}>
     */
    private function salesSources(Carbon $start, Carbon $end): array
    {
        $rows = Order::query()
            ->select([
                DB::raw("COALESCE(NULLIF(source_channel, ''), 'unknown') as channel"),
                DB::raw('COUNT(*) as order_count'),
                DB::raw('COALESCE(SUM(payable_amount_paise), 0) as revenue_paise'),
            ])
            ->whereNotNull('placed_at')
            ->whereBetween('placed_at', [$start, $end])
            ->where('order_status', '!=', OrderStatus::Cancelled->value)
            ->groupBy('channel')
            ->get()
            ->keyBy('channel');

        $catalog = [
            'storefront' => ['label' => 'Direct Web Portal', 'icon' => 'language', 'bar' => 'bg-secondary', 'supported' => true],
            'admin' => ['label' => 'Admin Manual POS', 'icon' => 'edit_note', 'bar' => 'bg-outline', 'supported' => true],
            'whatsapp' => ['label' => 'WhatsApp Direct Order', 'icon' => 'chat', 'bar' => 'bg-emerald-600', 'supported' => false],
            'phone' => ['label' => 'Customer Phone Desk', 'icon' => 'call', 'bar' => 'bg-amber-600', 'supported' => false],
            'unknown' => ['label' => 'Unattributed / Other', 'icon' => 'help', 'bar' => 'bg-outline-variant', 'supported' => true],
        ];

        $totalOrders = (int) $rows->sum(fn ($row) => (int) $row->order_count);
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
                'pct' => $totalOrders > 0 ? round(($orders / $totalOrders) * 100, 1) : 0.0,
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
                'pct' => $totalOrders > 0 ? round(($unknownOrders / $totalOrders) * 100, 1) : 0.0,
            ];
        }

        return $result;
    }

    /**
     * @return list<array{rank: int, name: string, origin: string, vol: string, val: string, pct: int, icon: string, image_url: ?string}>
     */
    private function topProducts(Carbon $start, Carbon $end): array
    {
        $rows = OrderItem::query()
            ->select([
                'order_items.product_id',
                DB::raw('MAX(order_items.product_name_snapshot) as product_name'),
                DB::raw('MAX(order_items.unit_of_measure_snapshot) as unit_label'),
                DB::raw('MAX(order_items.package_label_snapshot) as package_label'),
                DB::raw('COALESCE(SUM(order_items.quantity), 0) as qty_sum'),
                DB::raw('COALESCE(SUM(GREATEST(0, COALESCE(order_items.net_line_paise, order_items.line_subtotal_paise) - COALESCE(order_items.admin_adjustment_paise, 0))), 0) as sales_paise'),
            ])
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereNotNull('order_items.product_id')
            ->where('order_items.line_type', '!=', OrderItemLineType::FreeGift->value)
            ->where('orders.order_status', '!=', OrderStatus::Cancelled->value)
            ->whereNotNull('orders.placed_at')
            ->whereBetween('orders.placed_at', [$start, $end])
            ->groupBy('order_items.product_id')
            ->orderByDesc('sales_paise')
            ->limit(5)
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $productIds = $rows->pluck('product_id')->filter()->all();
        $imagePaths = Product::query()
            ->with(['primaryImage', 'images'])
            ->whereIn('id', $productIds)
            ->get()
            ->mapWithKeys(function ($product): array {
                $path = $product->primaryImage?->path ?? $product->images->first()?->path;

                return [$product->id => $path];
            });

        $max = max(1, (int) $rows->max('sales_paise'));
        $icons = ['nutrition', 'grocery', 'grass', 'grain', 'spa'];
        $media = app(CatalogueMediaService::class);

        return $rows->values()->map(function ($row, int $index) use ($max, $icons, $imagePaths, $media): array {
            $sales = (int) $row->sales_paise;
            $qty = (float) $row->qty_sum;
            $unit = trim((string) ($row->unit_label ?: 'units'));
            $origin = trim((string) ($row->package_label ?: ''));
            $path = $imagePaths[$row->product_id] ?? null;
            $imageUrl = is_string($path) && $path !== '' ? $media->urlFor($path) : null;

            return [
                'rank' => $index + 1,
                'name' => (string) ($row->product_name ?: 'Product #'.$row->product_id),
                'origin' => $origin !== '' ? $origin : 'Order-line snapshot',
                'vol' => rtrim(rtrim(number_format($qty, 3, '.', ''), '0'), '.').' '.$unit,
                'val' => $this->formatPaise($sales),
                'pct' => (int) round(($sales / $max) * 100),
                'icon' => $icons[$index] ?? 'spa',
                'image_url' => $imageUrl,
            ];
        })->all();
    }

    /**
     * @return list<array<string, string>>
     */
    private function recentOrders(string $orderSearch): array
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

        return $query->get()->map(function (Order $order): array {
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
                'amount' => $this->formatPaise((int) $order->payable_amount_paise),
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
