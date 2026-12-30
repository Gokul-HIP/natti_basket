<?php

namespace App\Services;

use App\Enums\OrderItemLineType;
use App\Enums\OrderPaymentRecordStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderRefundStatus;
use App\Enums\OrderStatus;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\OrderRefund;
use App\Models\RazorpayPayment;
use App\Support\ReportPeriod;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReportingMetrics
{
    public function formatPaise(int $paise): string
    {
        $sign = $paise < 0 ? '-' : '';

        return $sign.'₹'.number_format(abs($paise) / 100, 2);
    }

    public function resolvePeriod(
        string $preset,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?Carbon $now = null,
    ): ReportPeriod {
        return ReportPeriod::fromPreset($preset, $fromDate, $toDate, $now);
    }

    /**
     * Sum of successfully captured, non-sandbox payment amounts (paise) by paid_at event date.
     */
    public function capturedPaymentsPaise(ReportPeriod $period): int
    {
        return (int) OrderPayment::query()
            ->where('status', OrderPaymentRecordStatus::Paid->value)
            ->where('is_sandbox', false)
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', $period->start)
            ->where('paid_at', '<', $period->end)
            ->sum('captured_amount_paise');
    }

    /**
     * Count of successfully captured, non-sandbox payments by paid_at event date.
     */
    public function capturedPaymentsCount(ReportPeriod $period): int
    {
        return (int) OrderPayment::query()
            ->where('status', OrderPaymentRecordStatus::Paid->value)
            ->where('is_sandbox', false)
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', $period->start)
            ->where('paid_at', '<', $period->end)
            ->count();
    }

    /**
     * Sum of processed, non-sandbox order refunds (paise) by processed_at event date.
     */
    public function processedRefundsPaise(ReportPeriod $period): int
    {
        return (int) OrderRefund::query()
            ->where('status', OrderRefundStatus::Processed->value)
            ->where('is_sandbox', false)
            ->whereNotNull('processed_at')
            ->where('processed_at', '>=', $period->start)
            ->where('processed_at', '<', $period->end)
            ->sum('amount_paise');
    }

    /**
     * Count of processed, non-sandbox order refunds by processed_at event date.
     */
    public function processedRefundsCount(ReportPeriod $period): int
    {
        return (int) OrderRefund::query()
            ->where('status', OrderRefundStatus::Processed->value)
            ->where('is_sandbox', false)
            ->whereNotNull('processed_at')
            ->where('processed_at', '>=', $period->start)
            ->where('processed_at', '<', $period->end)
            ->count();
    }

    /**
     * Sum of orphan / duplicate-capture Razorpay gateway refunds recorded outside order_refunds.
     * Kept separate from processedRefundsPaise() so non-winning duplicate captures are never
     * subtracted from or double-counted against normal order revenue.
     */
    public function orphanGatewayRefundsPaise(ReportPeriod $period): int
    {
        return (int) RazorpayPayment::query()
            ->where('is_winning_capture', false)
            ->where('refund_status', 'processed')
            ->where('refunded_amount_paise', '>', 0)
            ->whereNotNull('refunded_at')
            ->where('refunded_at', '>=', $period->start)
            ->where('refunded_at', '<', $period->end)
            ->sum('refunded_amount_paise');
    }

    /**
     * Count of orphan / duplicate-capture Razorpay gateway refunds by refunded_at event date.
     */
    public function orphanGatewayRefundsCount(ReportPeriod $period): int
    {
        return (int) RazorpayPayment::query()
            ->where('is_winning_capture', false)
            ->where('refund_status', 'processed')
            ->where('refunded_amount_paise', '>', 0)
            ->whereNotNull('refunded_at')
            ->where('refunded_at', '>=', $period->start)
            ->where('refunded_at', '<', $period->end)
            ->count();
    }

    /**
     * @return array{
     *     processed_order_refunds_paise: int,
     *     orphan_gateway_refunds_paise: int,
     *     total_refunded_paise: int,
     *     has_orphan_gateway_refunds: bool
     * }
     */
    public function refundSummary(ReportPeriod $period): array
    {
        $orderRefunds = $this->processedRefundsPaise($period);
        $orphanRefunds = $this->orphanGatewayRefundsPaise($period);

        return [
            'processed_order_refunds_paise' => $orderRefunds,
            'orphan_gateway_refunds_paise' => $orphanRefunds,
            'total_refunded_paise' => $orderRefunds + $orphanRefunds,
            'has_orphan_gateway_refunds' => $orphanRefunds > 0,
        ];
    }

    /**
     * Net revenue in integer paise: captured non-sandbox payments minus processed non-sandbox order refunds.
     * Negative values are preserved accurately without silent clamping to zero.
     */
    public function netRevenuePaise(ReportPeriod $period): int
    {
        return $this->capturedPaymentsPaise($period) - $this->processedRefundsPaise($period);
    }

    /**
     * Net revenue (same rules as netRevenuePaise) for many contiguous half-open [start, end) buckets in two
     * queries instead of two per bucket. Used by the dashboard chart.
     *
     * @param  list<array{0: Carbon, 1: Carbon}>  $buckets
     * @return list<int>
     */
    public function netRevenueByBucket(array $buckets): array
    {
        $totals = array_fill(0, count($buckets), 0);
        if ($buckets === []) {
            return [];
        }

        $rangeStart = $buckets[0][0];
        $rangeEnd = $buckets[count($buckets) - 1][1];

        $payments = OrderPayment::query()
            ->where('status', OrderPaymentRecordStatus::Paid->value)
            ->where('is_sandbox', false)
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', $rangeStart)
            ->where('paid_at', '<', $rangeEnd)
            ->get(['paid_at', 'captured_amount_paise']);

        foreach ($payments as $payment) {
            $index = $this->bucketIndex($buckets, $payment->paid_at);
            if ($index !== null) {
                $totals[$index] += (int) $payment->captured_amount_paise;
            }
        }

        $refunds = OrderRefund::query()
            ->where('status', OrderRefundStatus::Processed->value)
            ->where('is_sandbox', false)
            ->whereNotNull('processed_at')
            ->where('processed_at', '>=', $rangeStart)
            ->where('processed_at', '<', $rangeEnd)
            ->get(['processed_at', 'amount_paise']);

        foreach ($refunds as $refund) {
            $index = $this->bucketIndex($buckets, $refund->processed_at);
            if ($index !== null) {
                $totals[$index] -= (int) $refund->amount_paise;
            }
        }

        return $totals;
    }

    /**
     * Index of the half-open bucket that contains the moment, or null.
     *
     * @param  list<array{0: Carbon, 1: Carbon}>  $buckets
     */
    public function bucketIndex(array $buckets, \DateTimeInterface|string|null $moment): ?int
    {
        if ($moment === null) {
            return null;
        }

        $timestamp = Carbon::parse($moment)->getTimestamp();
        foreach ($buckets as $index => [$start, $end]) {
            if ($timestamp >= $start->getTimestamp() && $timestamp < $end->getTimestamp()) {
                return $index;
            }
        }

        return null;
    }

    /**
     * Captured non-sandbox payment totals grouped by order source_channel (using paid_at event date).
     *
     * @return Collection<string, object{channel: string, order_count: int|string, revenue_paise: int|string}>
     */
    public function capturedPaymentsByChannel(ReportPeriod $period): Collection
    {
        return OrderPayment::query()
            ->select([
                DB::raw("COALESCE(NULLIF(orders.source_channel, ''), 'unknown') as channel"),
                DB::raw('COUNT(DISTINCT order_payments.order_id) as order_count'),
                DB::raw('COALESCE(SUM(order_payments.captured_amount_paise), 0) as revenue_paise'),
            ])
            ->join('orders', 'orders.id', '=', 'order_payments.order_id')
            ->where('orders.is_subscription', false)
            ->where('order_payments.status', OrderPaymentRecordStatus::Paid->value)
            ->where('order_payments.is_sandbox', false)
            ->whereNotNull('order_payments.paid_at')
            ->where('order_payments.paid_at', '>=', $period->start)
            ->where('order_payments.paid_at', '<', $period->end)
            ->groupBy('channel')
            ->get()
            ->keyBy('channel');
    }

    /**
     * Paid, non-sandbox, non-free-gift order line sales grouped by product/package/basket identity.
     * Incompatible package units are never combined; weekly baskets are counted once as their own line.
     *
     * @return Collection<int, object>
     */
    public function paidOrderLineSales(ReportPeriod $period, int $limit = 5): Collection
    {
        return $this->paidOrderLinesBaseQuery($period, includeFinancial: true)
            ->orderByDesc('sales_paise')
            ->limit($limit)
            ->get();
    }

    /**
     * @return array{
     *     captured_paise: int,
     *     captured_count: int,
     *     distinct_paid_orders_count: int,
     *     processed_refunds_paise: int,
     *     processed_refunds_count: int,
     *     net_revenue_paise: int,
     *     orphan_gateway_refunds_paise: int,
     *     orphan_gateway_refunds_count: int,
     *     has_orphan_gateway_refunds: bool
     * }
     */
    public function revenueSummary(ReportPeriod $period): array
    {
        $captured = $this->capturedPaymentsPaise($period);
        $refunded = $this->processedRefundsPaise($period);
        $orphan = $this->orphanGatewayRefundsPaise($period);

        return [
            'captured_paise' => $captured,
            'captured_count' => $this->capturedPaymentsCount($period),
            'distinct_paid_orders_count' => $this->distinctPaidOrdersCount($period),
            'processed_refunds_paise' => $refunded,
            'processed_refunds_count' => $this->processedRefundsCount($period),
            'net_revenue_paise' => $captured - $refunded,
            'orphan_gateway_refunds_paise' => $orphan,
            'orphan_gateway_refunds_count' => $this->orphanGatewayRefundsCount($period),
            'has_orphan_gateway_refunds' => $orphan > 0,
        ];
    }

    public function distinctPaidOrdersCount(ReportPeriod $period): int
    {
        return (int) OrderPayment::query()
            ->where('status', OrderPaymentRecordStatus::Paid->value)
            ->where('is_sandbox', false)
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', $period->start)
            ->where('paid_at', '<', $period->end)
            ->distinct('order_id')
            ->count('order_id');
    }

    /**
     * Daily financial breakdown aggregated in SQL by Asia/Kolkata event date.
     *
     * @return Collection<int, array{day: string, captured_paise: int, payment_count: int, refunded_paise: int, refund_count: int, net_paise: int, orphan_paise: int}>
     */
    public function dailyRevenueBreakdown(ReportPeriod $period): Collection
    {
        $captures = OrderPayment::query()
            ->select([
                DB::raw('DATE(paid_at) as day'),
                DB::raw('COALESCE(SUM(captured_amount_paise), 0) as captured_paise'),
                DB::raw('COUNT(*) as payment_count'),
            ])
            ->where('status', OrderPaymentRecordStatus::Paid->value)
            ->where('is_sandbox', false)
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', $period->start)
            ->where('paid_at', '<', $period->end)
            ->groupBy('day')
            ->get()
            ->keyBy('day');

        $refunds = OrderRefund::query()
            ->select([
                DB::raw('DATE(processed_at) as day'),
                DB::raw('COALESCE(SUM(amount_paise), 0) as refunded_paise'),
                DB::raw('COUNT(*) as refund_count'),
            ])
            ->where('status', OrderRefundStatus::Processed->value)
            ->where('is_sandbox', false)
            ->whereNotNull('processed_at')
            ->where('processed_at', '>=', $period->start)
            ->where('processed_at', '<', $period->end)
            ->groupBy('day')
            ->get()
            ->keyBy('day');

        $orphans = RazorpayPayment::query()
            ->select([
                DB::raw('DATE(refunded_at) as day'),
                DB::raw('COALESCE(SUM(refunded_amount_paise), 0) as orphan_paise'),
            ])
            ->where('is_winning_capture', false)
            ->where('refund_status', 'processed')
            ->where('refunded_amount_paise', '>', 0)
            ->whereNotNull('refunded_at')
            ->where('refunded_at', '>=', $period->start)
            ->where('refunded_at', '<', $period->end)
            ->groupBy('day')
            ->get()
            ->keyBy('day');

        $days = $captures->keys()
            ->merge($refunds->keys())
            ->merge($orphans->keys())
            ->unique()
            ->sort()
            ->values();

        return $days->map(function (string $day) use ($captures, $refunds, $orphans): array {
            $cap = (int) ($captures[$day]->captured_paise ?? 0);
            $ref = (int) ($refunds[$day]->refunded_paise ?? 0);

            return [
                'day' => $day,
                'captured_paise' => $cap,
                'payment_count' => (int) ($captures[$day]->payment_count ?? 0),
                'refunded_paise' => $ref,
                'refund_count' => (int) ($refunds[$day]->refund_count ?? 0),
                'net_paise' => $cap - $ref,
                'orphan_paise' => (int) ($orphans[$day]->orphan_paise ?? 0),
            ];
        });
    }

    /**
     * Captured non-sandbox payments grouped by payment_method and gateway.
     *
     * @return Collection<int, object{payment_method: mixed, gateway: ?string, payment_count: int|string, order_count: int|string, captured_paise: int|string}>
     */
    public function paymentCollectionsBreakdown(ReportPeriod $period): Collection
    {
        return OrderPayment::query()
            ->select([
                'payment_method',
                'gateway',
                DB::raw('COUNT(*) as payment_count'),
                DB::raw('COUNT(DISTINCT order_id) as order_count'),
                DB::raw('COALESCE(SUM(captured_amount_paise), 0) as captured_paise'),
            ])
            ->where('status', OrderPaymentRecordStatus::Paid->value)
            ->where('is_sandbox', false)
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', $period->start)
            ->where('paid_at', '<', $period->end)
            ->groupBy(['payment_method', 'gateway'])
            ->orderByDesc('captured_paise')
            ->get();
    }

    public function paginatedPaymentCollections(ReportPeriod $period, ?string $methodFilter = null, int $perPage = 15): LengthAwarePaginator
    {
        return OrderPayment::query()
            ->with(['order:id,order_code,source_channel'])
            ->where('status', OrderPaymentRecordStatus::Paid->value)
            ->where('is_sandbox', false)
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', $period->start)
            ->where('paid_at', '<', $period->end)
            ->when($methodFilter !== null && $methodFilter !== '', fn (Builder $q) => $q->where('payment_method', $methodFilter))
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function paginatedProcessedRefunds(ReportPeriod $period, int $perPage = 15): LengthAwarePaginator
    {
        return OrderRefund::query()
            ->with(['order:id,order_code', 'payment:id,payment_reference,payment_method'])
            ->where('status', OrderRefundStatus::Processed->value)
            ->where('is_sandbox', false)
            ->whereNotNull('processed_at')
            ->where('processed_at', '>=', $period->start)
            ->where('processed_at', '<', $period->end)
            ->orderByDesc('processed_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function paginatedOrphanGatewayRefunds(ReportPeriod $period, int $perPage = 10): LengthAwarePaginator
    {
        return RazorpayPayment::query()
            ->with(['order:id,order_code'])
            ->where('is_winning_capture', false)
            ->where('refund_status', 'processed')
            ->where('refunded_amount_paise', '>', 0)
            ->whereNotNull('refunded_at')
            ->where('refunded_at', '>=', $period->start)
            ->where('refunded_at', '<', $period->end)
            ->orderByDesc('refunded_at')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'orphanPage');
    }

    public function paginatedProductSales(
        ReportPeriod $period,
        bool $includeFinancial,
        ?string $search = null,
        int $perPage = 15,
    ): LengthAwarePaginator {
        $query = $this->paidOrderLinesBaseQuery($period, $includeFinancial, null, $search, includeCategory: true);

        return ($includeFinancial ? $query->orderByDesc('sales_paise') : $query->orderByDesc('qty_sum'))
            ->orderBy('order_items.product_name_snapshot')
            ->paginate($perPage);
    }

    public function paginatedPackageSales(
        ReportPeriod $period,
        bool $includeFinancial,
        ?string $search = null,
        int $perPage = 15,
    ): LengthAwarePaginator {
        $query = $this->paidOrderLinesBaseQuery(
            $period,
            $includeFinancial,
            [OrderItemLineType::ProductPackage->value],
            $search,
            includeCategory: true,
        );

        return ($includeFinancial ? $query->orderByDesc('sales_paise') : $query->orderByDesc('qty_sum'))
            ->orderBy('order_items.product_name_snapshot')
            ->paginate($perPage);
    }

    public function paginatedWeeklyBasketSales(
        ReportPeriod $period,
        bool $includeFinancial,
        ?string $search = null,
        int $perPage = 15,
    ): LengthAwarePaginator {
        $query = $this->paidOrderLinesBaseQuery(
            $period,
            $includeFinancial,
            [OrderItemLineType::WeeklyBasket->value],
            $search,
            includeCategory: false,
        );

        return ($includeFinancial ? $query->orderByDesc('sales_paise') : $query->orderByDesc('qty_sum'))
            ->orderBy('order_items.product_name_snapshot')
            ->paginate($perPage);
    }

    /**
     * @param  list<string>|null  $lineTypes
     */
    private function paidOrderLinesBaseQuery(
        ReportPeriod $period,
        bool $includeFinancial,
        ?array $lineTypes = null,
        ?string $search = null,
        bool $includeCategory = false,
    ): Builder {
        $select = [
            'order_items.line_type',
            'order_items.product_id',
            'order_items.product_package_id',
            'order_items.weekly_basket_id',
            'order_items.product_name_snapshot as product_name',
            'order_items.package_label_snapshot as package_label',
            'order_items.unit_of_measure_snapshot as unit_label',
            DB::raw('COALESCE(SUM(order_items.quantity), 0) as qty_sum'),
            DB::raw('COUNT(DISTINCT order_items.order_id) as order_count'),
        ];

        $groupBy = [
            'order_items.line_type',
            'order_items.product_id',
            'order_items.product_package_id',
            'order_items.weekly_basket_id',
            'order_items.product_name_snapshot',
            'order_items.package_label_snapshot',
            'order_items.unit_of_measure_snapshot',
        ];

        if ($includeCategory) {
            $select[] = DB::raw("COALESCE(categories.name, CASE WHEN order_items.line_type = 'weekly_basket' THEN 'Weekly Baskets' ELSE 'Uncategorized' END) as category_name");
            $groupBy[] = 'categories.name';
        }

        if ($includeFinancial) {
            $select[] = DB::raw('COALESCE(SUM(GREATEST(0, COALESCE(order_items.net_line_paise, order_items.line_subtotal_paise) - COALESCE(order_items.admin_adjustment_paise, 0))), 0) as sales_paise');
        }

        $query = OrderItem::query()
            ->select($select)
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->when($includeCategory, function (Builder $q): void {
                $q->leftJoin('products', 'products.id', '=', 'order_items.product_id')
                    ->leftJoin('categories', 'categories.id', '=', 'products.category_id');
            })
            ->where('order_items.line_type', '!=', OrderItemLineType::FreeGift->value)
            ->when($lineTypes !== null && $lineTypes !== [], fn (Builder $q) => $q->whereIn('order_items.line_type', $lineTypes))
            ->where('orders.order_status', '!=', OrderStatus::Cancelled->value)
            ->whereNotIn('orders.payment_status', [
                OrderPaymentStatus::Unpaid->value,
                OrderPaymentStatus::Failed->value,
            ])
            ->whereExists(function ($sub) use ($period): void {
                $sub->select(DB::raw(1))
                    ->from('order_payments')
                    ->whereColumn('order_payments.order_id', 'orders.id')
                    ->where('order_payments.status', OrderPaymentRecordStatus::Paid->value)
                    ->where('order_payments.is_sandbox', false)
                    ->whereNotNull('order_payments.paid_at')
                    ->where('order_payments.paid_at', '>=', $period->start)
                    ->where('order_payments.paid_at', '<', $period->end);
            });

        $needle = mb_strtolower(trim((string) $search));
        if ($needle !== '') {
            $query->where(function (Builder $q) use ($needle): void {
                $q->whereRaw('LOWER(order_items.product_name_snapshot) LIKE ?', ['%'.$needle.'%'])
                    ->orWhereRaw('LOWER(COALESCE(order_items.package_label_snapshot, \'\')) LIKE ?', ['%'.$needle.'%']);
            });
        }

        return $query->groupBy($groupBy);
    }
}
