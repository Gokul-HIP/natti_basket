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
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReportingMetrics
{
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
            ->whereBetween('paid_at', [$period->start, $period->end])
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
            ->whereBetween('paid_at', [$period->start, $period->end])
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
            ->whereBetween('processed_at', [$period->start, $period->end])
            ->sum('amount_paise');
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
            ->whereBetween('refunded_at', [$period->start, $period->end])
            ->sum('refunded_amount_paise');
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
            ->where('order_payments.status', OrderPaymentRecordStatus::Paid->value)
            ->where('order_payments.is_sandbox', false)
            ->whereNotNull('order_payments.paid_at')
            ->whereBetween('order_payments.paid_at', [$period->start, $period->end])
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
        return OrderItem::query()
            ->select([
                'order_items.line_type',
                'order_items.product_id',
                'order_items.product_package_id',
                'order_items.weekly_basket_id',
                'order_items.product_name_snapshot as product_name',
                'order_items.package_label_snapshot as package_label',
                'order_items.unit_of_measure_snapshot as unit_label',
                DB::raw('COALESCE(SUM(order_items.quantity), 0) as qty_sum'),
                DB::raw('COALESCE(SUM(GREATEST(0, COALESCE(order_items.net_line_paise, order_items.line_subtotal_paise) - COALESCE(order_items.admin_adjustment_paise, 0))), 0) as sales_paise'),
            ])
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('order_items.line_type', '!=', OrderItemLineType::FreeGift->value)
            ->where('orders.order_status', '!=', OrderStatus::Cancelled->value)
            ->whereNotIn('orders.payment_status', [
                OrderPaymentStatus::Unpaid->value,
                OrderPaymentStatus::Failed->value,
            ])
            ->whereExists(function ($query) use ($period): void {
                $query->select(DB::raw(1))
                    ->from('order_payments')
                    ->whereColumn('order_payments.order_id', 'orders.id')
                    ->where('order_payments.status', OrderPaymentRecordStatus::Paid->value)
                    ->where('order_payments.is_sandbox', false)
                    ->whereNotNull('order_payments.paid_at')
                    ->whereBetween('order_payments.paid_at', [$period->start, $period->end]);
            })
            ->groupBy([
                'order_items.line_type',
                'order_items.product_id',
                'order_items.product_package_id',
                'order_items.weekly_basket_id',
                'order_items.product_name_snapshot',
                'order_items.package_label_snapshot',
                'order_items.unit_of_measure_snapshot',
            ])
            ->orderByDesc('sales_paise')
            ->limit($limit)
            ->get();
    }
}
