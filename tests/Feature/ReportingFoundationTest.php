<?php

namespace Tests\Feature;

use App\Enums\CustomerType;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderPaymentRecordStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderRefundStatus;
use App\Enums\OrderStatus;
use App\Enums\RazorpayPaymentStatus;
use App\Models\Area;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderPaymentEvent;
use App\Models\OrderRefund;
use App\Models\RazorpayPayment;
use App\Models\ServiceArea;
use App\Models\User;
use App\Services\ReportingMetrics;
use App\Support\ReportPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Tests\TestCase;

class ReportingFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_period_presets_and_ist_boundaries(): void
    {
        $now = Carbon::parse('2026-05-15 14:30:00', ReportPeriod::TIMEZONE);

        $today = ReportPeriod::fromPreset(ReportPeriod::PRESET_TODAY, now: $now);
        $this->assertSame('2026-05-15 00:00:00', $today->start->format('Y-m-d H:i:s'));
        $this->assertSame('2026-05-16 00:00:00', $today->end->format('Y-m-d H:i:s'));
        $this->assertSame(ReportPeriod::TIMEZONE, $today->start->timezoneName);
        $this->assertSame(1, $today->daysCount());

        $yesterday = ReportPeriod::fromPreset(ReportPeriod::PRESET_YESTERDAY, now: $now);
        $this->assertSame('2026-05-14 00:00:00', $yesterday->start->format('Y-m-d H:i:s'));
        $this->assertSame('2026-05-15 00:00:00', $yesterday->end->format('Y-m-d H:i:s'));

        $last7 = ReportPeriod::fromPreset(ReportPeriod::PRESET_LAST_7_DAYS, now: $now);
        $this->assertSame('2026-05-09 00:00:00', $last7->start->format('Y-m-d H:i:s'));
        $this->assertSame('2026-05-16 00:00:00', $last7->end->format('Y-m-d H:i:s'));
        $this->assertSame(7, $last7->daysCount());

        $last30 = ReportPeriod::fromPreset(ReportPeriod::PRESET_LAST_30_DAYS, now: $now);
        $this->assertSame('2026-04-16 00:00:00', $last30->start->format('Y-m-d H:i:s'));
        $this->assertSame('2026-05-16 00:00:00', $last30->end->format('Y-m-d H:i:s'));
        $this->assertSame(30, $last30->daysCount());

        $month = ReportPeriod::fromPreset(ReportPeriod::PRESET_THIS_MONTH, now: $now);
        $this->assertSame('2026-05-01 00:00:00', $month->start->format('Y-m-d H:i:s'));
        $this->assertSame('2026-06-01 00:00:00', $month->end->format('Y-m-d H:i:s'));

        $prevMonth = ReportPeriod::fromPreset(ReportPeriod::PRESET_PREVIOUS_MONTH, now: $now);
        $this->assertSame('2026-04-01 00:00:00', $prevMonth->start->format('Y-m-d H:i:s'));
        $this->assertSame('2026-05-01 00:00:00', $prevMonth->end->format('Y-m-d H:i:s'));
    }

    public function test_financial_year_april_first_and_leap_year_boundaries(): void
    {
        $marchEnd = Carbon::parse('2026-03-31 23:59:59', ReportPeriod::TIMEZONE);
        $aprilStart = Carbon::parse('2026-04-01 00:00:00', ReportPeriod::TIMEZONE);

        $this->assertSame('2025-26', ReportPeriod::financialYearKey($marchEnd));
        $this->assertSame('2026-27', ReportPeriod::financialYearKey($aprilStart));

        $currentFy = ReportPeriod::fromPreset(ReportPeriod::PRESET_CURRENT_FY, now: $aprilStart);
        $this->assertSame('2026-04-01 00:00:00', $currentFy->start->format('Y-m-d H:i:s'));
        $this->assertSame('2027-04-01 00:00:00', $currentFy->end->format('Y-m-d H:i:s'));

        $previousFy = ReportPeriod::fromPreset(ReportPeriod::PRESET_PREVIOUS_FY, now: $aprilStart);
        $this->assertSame('2025-04-01 00:00:00', $previousFy->start->format('Y-m-d H:i:s'));
        $this->assertSame('2026-04-01 00:00:00', $previousFy->end->format('Y-m-d H:i:s'));

        // Leap year February check (2024 has Feb 29, 2026 has Feb 28)
        $leapMarch = Carbon::parse('2024-03-10 10:00:00', ReportPeriod::TIMEZONE);
        $leapPrevMonth = ReportPeriod::fromPreset(ReportPeriod::PRESET_PREVIOUS_MONTH, now: $leapMarch);
        $this->assertSame('2024-03-01 00:00:00', $leapPrevMonth->end->format('Y-m-d H:i:s'));
        $this->assertSame(29, $leapPrevMonth->daysCount());

        $leapMax = ReportPeriod::custom('2024-01-01', '2024-12-31');
        $this->assertSame(366, $leapMax->daysCount());
    }

    public function test_custom_range_validation_rejects_invalid_reversed_or_oversized_ranges(): void
    {
        $valid = ReportPeriod::fromPreset(ReportPeriod::PRESET_CUSTOM, '2026-12-01', '2026-12-10');
        $this->assertSame(10, $valid->daysCount());

        try {
            ReportPeriod::custom('2026-12-10', '2026-12-01');
            $this->fail('Reversed range should throw.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        try {
            ReportPeriod::custom('2025-01-01', '2026-01-02');
            $this->fail('367-day range should throw.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        try {
            ReportPeriod::custom('2026-02-29', '2026-03-01');
            $this->fail('Invalid non-leap calendar date should throw.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        try {
            ReportPeriod::fromPreset('unknown_preset');
            $this->fail('Unsupported preset should throw.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_reporting_metrics_payments_refunds_sandbox_and_orphan_gateway_refunds(): void
    {
        $user = User::factory()->create();
        $profile = CustomerProfile::query()->create([
            'user_id' => $user->id,
            'customer_code' => 'CUST-RPT-1',
            'full_name' => $user->name,
            'mobile_number' => '9876500111',
            'email' => $user->email,
            'account_status' => 'active',
            'customer_type' => CustomerType::cases()[0],
        ]);
        $city = City::query()->create(['name' => 'Bengaluru', 'state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::query()->create(['city_id' => $city->id, 'name' => 'RPT Area', 'is_active' => true]);
        $sa = ServiceArea::query()->create(['area_id' => $area->id, 'pincode' => '560001', 'delivery_charge_paise' => 0, 'is_active' => true]);
        $addr = CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'address_type' => 'home',
            'recipient_name' => $user->name,
            'recipient_mobile' => '9876500111',
            'address_line_1' => 'Line 1',
            'city' => 'Bengaluru',
            'state' => 'Karnataka',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $sa->id,
            'pincode' => '560001',
            'is_default' => true,
        ]);

        $makeOrder = fn (string $code): Order => Order::query()->create([
            'order_code' => $code,
            'customer_profile_id' => $profile->id,
            'customer_address_id' => $addr->id,
            'service_area_id' => $sa->id,
            'delivery_address_snapshot' => ['recipient_name' => $user->name, 'address_line_1' => 'Line 1', 'city' => 'Bengaluru', 'pincode' => '560001'],
            'order_status' => OrderStatus::Confirmed,
            'payment_status' => OrderPaymentStatus::Paid,
            'subtotal_paise' => 100000,
            'payable_amount_paise' => 100000,
            'source_channel' => 'storefront',
            'placed_at' => Carbon::parse('2026-12-10 10:00:00', ReportPeriod::TIMEZONE),
        ]);

        $paidOrder = $makeOrder('NB-RPT-01');
        $sandboxOrder = $makeOrder('NB-RPT-02');
        $failedOrder = $makeOrder('NB-RPT-03');
        $pendingOrder = $makeOrder('NB-RPT-04');
        $reconOrder = $makeOrder('NB-RPT-05');

        $paidAt = Carbon::parse('2026-12-10 12:00:00', ReportPeriod::TIMEZONE);

        // Real captured payment + duplicate webhook events (must count once!)
        $realPay = OrderPayment::query()->create([
            'payment_reference' => 'PAY-REAL-1',
            'order_id' => $paidOrder->id,
            'payment_method' => OrderPaymentMethod::Upi,
            'gateway' => 'razorpay',
            'is_sandbox' => false,
            'status' => OrderPaymentRecordStatus::Paid,
            'expected_amount_paise' => 100000,
            'captured_amount_paise' => 100000,
            'paid_at' => $paidAt,
            'idempotency_key' => 'rpt-real-1',
            'payload_hash' => hash('sha256', 'rpt-real-1'),
            'created_by' => $user->id,
        ]);
        OrderPaymentEvent::query()->create([
            'order_payment_id' => $realPay->id,
            'event_type' => 'webhook.captured',
            'from_status' => 'pending',
            'to_status' => 'paid',
            'gateway_event_id' => 'evt-1',
            'processing_status' => 'processed',
        ]);
        OrderPaymentEvent::query()->create([
            'order_payment_id' => $realPay->id,
            'event_type' => 'webhook.captured',
            'from_status' => 'paid',
            'to_status' => 'paid',
            'gateway_event_id' => 'evt-2',
            'processing_status' => 'processed',
        ]);

        // Sandbox payment (excluded)
        OrderPayment::query()->create([
            'payment_reference' => 'PAY-SB-1',
            'order_id' => $sandboxOrder->id,
            'payment_method' => OrderPaymentMethod::Upi,
            'gateway' => 'sandbox',
            'is_sandbox' => true,
            'status' => OrderPaymentRecordStatus::Paid,
            'expected_amount_paise' => 50000,
            'captured_amount_paise' => 50000,
            'paid_at' => $paidAt,
            'idempotency_key' => 'rpt-sb-1',
            'payload_hash' => hash('sha256', 'rpt-sb-1'),
            'created_by' => $user->id,
        ]);

        // Failed, pending, reconciliation-required payments (excluded)
        foreach ([
            [$failedOrder->id, OrderPaymentRecordStatus::Failed, 'fail'],
            [$pendingOrder->id, OrderPaymentRecordStatus::Pending, 'pend'],
            [$reconOrder->id, OrderPaymentRecordStatus::ReconciliationRequired, 'recon'],
        ] as [$oid, $st, $tag]) {
            OrderPayment::query()->create([
                'payment_reference' => 'PAY-'.$tag,
                'order_id' => $oid,
                'payment_method' => OrderPaymentMethod::Upi,
                'gateway' => 'razorpay',
                'is_sandbox' => false,
                'status' => $st,
                'expected_amount_paise' => 40000,
                'captured_amount_paise' => 40000,
                'paid_at' => $paidAt,
                'idempotency_key' => 'rpt-'.$tag,
                'payload_hash' => hash('sha256', 'rpt-'.$tag),
                'created_by' => $user->id,
            ]);
        }

        // Processed non-sandbox refund (30000) + pending refund (20000) + sandbox refund (15000)
        OrderRefund::query()->create([
            'refund_reference' => 'REF-REAL-1',
            'order_id' => $paidOrder->id,
            'order_payment_id' => $realPay->id,
            'amount_paise' => 30000,
            'status' => OrderRefundStatus::Processed,
            'trigger_type' => 'manual',
            'reason' => 'Short item',
            'gateway' => 'razorpay',
            'is_sandbox' => false,
            'idempotency_key' => 'ref-real-1',
            'payload_hash' => hash('sha256', 'ref-real-1'),
            'processed_at' => Carbon::parse('2026-12-10 15:00:00', ReportPeriod::TIMEZONE),
            'requested_by' => $user->id,
        ]);
        OrderRefund::query()->create([
            'refund_reference' => 'REF-PEND-1',
            'order_id' => $paidOrder->id,
            'order_payment_id' => $realPay->id,
            'amount_paise' => 20000,
            'status' => OrderRefundStatus::Pending,
            'trigger_type' => 'manual',
            'reason' => 'Pending',
            'gateway' => 'razorpay',
            'is_sandbox' => false,
            'idempotency_key' => 'ref-pend-1',
            'payload_hash' => hash('sha256', 'ref-pend-1'),
            'processed_at' => Carbon::parse('2026-12-10 15:00:00', ReportPeriod::TIMEZONE),
            'requested_by' => $user->id,
        ]);
        OrderRefund::query()->create([
            'refund_reference' => 'REF-SB-1',
            'order_id' => $paidOrder->id,
            'order_payment_id' => $realPay->id,
            'amount_paise' => 15000,
            'status' => OrderRefundStatus::Processed,
            'trigger_type' => 'manual',
            'reason' => 'Sandbox',
            'gateway' => 'sandbox',
            'is_sandbox' => true,
            'idempotency_key' => 'ref-sb-1',
            'payload_hash' => hash('sha256', 'ref-sb-1'),
            'processed_at' => Carbon::parse('2026-12-10 15:00:00', ReportPeriod::TIMEZONE),
            'requested_by' => $user->id,
        ]);

        // Orphan Razorpay duplicate-capture auto-refund (kept separate!)
        RazorpayPayment::query()->create([
            'order_id' => $paidOrder->id,
            'order_payment_id' => $realPay->id,
            'attempt_no' => 2,
            'attempt_reference' => 'ATT-ORPHAN-1',
            'razorpay_order_id' => 'order_orphan_1',
            'razorpay_payment_id' => 'pay_orphan_1',
            'amount_paise' => 100000,
            'currency' => 'INR',
            'status' => RazorpayPaymentStatus::Refunded,
            'is_winning_capture' => false,
            'refund_id' => 'rfnd_orphan_1',
            'refund_status' => 'processed',
            'refunded_amount_paise' => 100000,
            'refunded_at' => Carbon::parse('2026-12-10 16:00:00', ReportPeriod::TIMEZONE),
            'idempotency_key' => 'orp-1',
        ]);

        $metrics = app(ReportingMetrics::class);
        $period = ReportPeriod::custom('2026-12-10', '2026-12-10');

        $this->assertSame(100000, $metrics->capturedPaymentsPaise($period));
        $this->assertSame(1, $metrics->capturedPaymentsCount($period));
        $this->assertSame(30000, $metrics->processedRefundsPaise($period));
        $this->assertSame(100000, $metrics->orphanGatewayRefundsPaise($period));
        $this->assertSame(70000, $metrics->netRevenuePaise($period));

        $summary = $metrics->refundSummary($period);
        $this->assertSame(30000, $summary['processed_order_refunds_paise']);
        $this->assertSame(100000, $summary['orphan_gateway_refunds_paise']);
        $this->assertTrue($summary['has_orphan_gateway_refunds']);

        // Negative net revenue is preserved (not clamped to zero) when refund occurs on a later day
        OrderRefund::query()->create([
            'refund_reference' => 'REF-NEXTDAY-1',
            'order_id' => $paidOrder->id,
            'order_payment_id' => $realPay->id,
            'amount_paise' => 25000,
            'status' => OrderRefundStatus::Processed,
            'trigger_type' => 'manual',
            'reason' => 'Next day refund',
            'gateway' => 'razorpay',
            'is_sandbox' => false,
            'idempotency_key' => 'ref-nextday-1',
            'payload_hash' => hash('sha256', 'ref-nextday-1'),
            'processed_at' => Carbon::parse('2026-12-11 11:00:00', ReportPeriod::TIMEZONE),
            'requested_by' => $user->id,
        ]);

        $nextDay = ReportPeriod::custom('2026-12-11', '2026-12-11');
        $this->assertSame(-25000, $metrics->netRevenuePaise($nextDay));
    }

    public function test_half_open_boundary_timestamps_and_fractional_seconds(): void
    {
        $user = User::factory()->create();
        $custUser = User::factory()->create();
        $profile = CustomerProfile::query()->create([
            'user_id' => $custUser->id,
            'customer_code' => 'CUST-RPT-BND',
            'full_name' => $custUser->name,
            'mobile_number' => '9876500112',
            'email' => $custUser->email,
            'account_status' => 'active',
            'customer_type' => CustomerType::cases()[0],
        ]);
        $city = City::query()->create(['name' => 'Bengaluru', 'state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::query()->create(['city_id' => $city->id, 'name' => 'Boundary Area', 'is_active' => true]);
        $sa = ServiceArea::query()->create(['area_id' => $area->id, 'pincode' => '560002', 'delivery_charge_paise' => 0, 'is_active' => true]);
        $addr = CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'address_type' => 'home',
            'recipient_name' => $custUser->name,
            'recipient_mobile' => '9876500112',
            'address_line_1' => '2nd Cross',
            'city' => 'Bengaluru',
            'state' => 'Karnataka',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $sa->id,
            'pincode' => '560002',
            'is_default' => true,
        ]);

        $timestamps = [
            // 1. Start of the first day (included)
            ['code' => 'NB-BND-1', 'ref' => 'PAY-BND-1', 'amount' => 10000, 'at' => Carbon::create(2026, 5, 15, 0, 0, 0, ReportPeriod::TIMEZONE)],
            // 2. Last whole second of the final day (included)
            ['code' => 'NB-BND-2', 'ref' => 'PAY-BND-2', 'amount' => 20000, 'at' => Carbon::create(2026, 5, 15, 23, 59, 59, ReportPeriod::TIMEZONE)],
            // 3. Fractional seconds during the final second (included)
            ['code' => 'NB-BND-3', 'ref' => 'PAY-BND-3', 'amount' => 30000, 'at' => Carbon::parse('2026-05-15 23:59:59.999999', ReportPeriod::TIMEZONE)],
            // 4. Exactly midnight of the following day (excluded from May 15, included in May 16)
            ['code' => 'NB-BND-4', 'ref' => 'PAY-BND-4', 'amount' => 40000, 'at' => Carbon::create(2026, 5, 16, 0, 0, 0, ReportPeriod::TIMEZONE)],
        ];

        foreach ($timestamps as $idx => $item) {
            $order = Order::query()->create([
                'order_code' => $item['code'],
                'customer_profile_id' => $profile->id,
                'customer_address_id' => $addr->id,
                'service_area_id' => $sa->id,
                'delivery_address_snapshot' => ['recipient_name' => $custUser->name, 'address_line_1' => '2nd Cross', 'city' => 'Bengaluru', 'pincode' => '560002'],
                'order_status' => OrderStatus::Confirmed,
                'payment_status' => OrderPaymentStatus::Paid,
                'subtotal_paise' => $item['amount'],
                'payable_amount_paise' => $item['amount'],
                'source_channel' => 'storefront',
                'placed_at' => $item['at'],
            ]);

            OrderPayment::query()->create([
                'payment_reference' => $item['ref'],
                'order_id' => $order->id,
                'payment_method' => OrderPaymentMethod::Upi,
                'gateway' => 'razorpay',
                'is_sandbox' => false,
                'status' => OrderPaymentRecordStatus::Paid,
                'expected_amount_paise' => $item['amount'],
                'captured_amount_paise' => $item['amount'],
                'paid_at' => $item['at'],
                'idempotency_key' => 'bnd-'.($idx + 1),
                'payload_hash' => hash('sha256', 'bnd-'.($idx + 1)),
                'created_by' => $user->id,
            ]);
        }

        $metrics = app(ReportingMetrics::class);
        $may15 = ReportPeriod::custom('2026-05-15', '2026-05-15');
        $may16 = ReportPeriod::custom('2026-05-16', '2026-05-16');

        // Start (00:00:00), last whole second (23:59:59), and fractional second (23:59:59.999999) are all in May 15
        $this->assertSame(60000, $metrics->capturedPaymentsPaise($may15));
        $this->assertSame(3, $metrics->capturedPaymentsCount($may15));

        // Midnight of May 16 (00:00:00) is excluded from May 15 and included in May 16
        $this->assertSame(40000, $metrics->capturedPaymentsPaise($may16));
        $this->assertSame(1, $metrics->capturedPaymentsCount($may16));

        // Verify Carbon half-open check on fractional second directly in PHP as well
        $fractionalEnd = Carbon::parse('2026-05-15 23:59:59.999999', ReportPeriod::TIMEZONE);
        $nextMidnight = Carbon::parse('2026-05-16 00:00:00.000000', ReportPeriod::TIMEZONE);
        $this->assertTrue($fractionalEnd->gte($may15->start) && $fractionalEnd->lt($may15->end));
        $this->assertFalse($nextMidnight->gte($may15->start) && $nextMidnight->lt($may15->end));
        $this->assertTrue($nextMidnight->gte($may16->start) && $nextMidnight->lt($may16->end));
    }
}
