<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\CustomerType;
use App\Enums\OrderItemLineType;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderPaymentRecordStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderRefundStatus;
use App\Enums\OrderStatus;
use App\Enums\RazorpayPaymentStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Reports\Index as ReportsIndex;
use App\Livewire\Admin\Reports\PackageSales;
use App\Livewire\Admin\Reports\PaymentCollections;
use App\Livewire\Admin\Reports\ProductSales;
use App\Livewire\Admin\Reports\RefundSummary;
use App\Livewire\Admin\Reports\RevenueSummary;
use App\Livewire\Admin\Reports\WeeklyBasketSales;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\OrderRefund;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\RazorpayPayment;
use App\Models\ServiceArea;
use App\Models\User;
use App\Models\WeeklyBasket;
use App\Services\ReportingMetrics;
use App\Support\ReportPeriod;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class ReportsAnalyticsStage3Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Carbon::setTestNow(Carbon::parse('2026-12-16 14:30:00', ReportPeriod::TIMEZONE));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_all_nine_roles_and_financial_permission_boundaries_across_reports(): void
    {
        $authorizedRoles = [
            AdminRole::SuperAdmin->value,
            AdminRole::Admin->value,
            AdminRole::AccountsStaff->value,
        ];

        $unauthorizedRoles = [
            AdminRole::OrderManager->value,
            AdminRole::PackingStaff->value,
            AdminRole::DeliveryManager->value,
            AdminRole::LocalStoreManager->value,
            AdminRole::DeliveryPartner->value,
            AdminRole::SupportStaff->value,
        ];

        $this->assertCount(9, AdminRole::cases());
        $this->assertEqualsCanonicalizing(AdminRole::values(), array_merge($authorizedRoles, $unauthorizedRoles));

        $reportRoutes = [
            'admin.reports.index',
            'admin.reports.revenue',
            'admin.reports.collections',
            'admin.reports.refunds',
            'admin.reports.products',
            'admin.reports.packages',
            'admin.reports.weekly-baskets',
        ];

        foreach ($authorizedRoles as $roleName) {
            $user = User::factory()->create();
            $user->assignRole($roleName);

            foreach ($reportRoutes as $routeName) {
                $this->actingAs($user)->get(route($routeName))->assertOk();
            }
        }

        foreach ($unauthorizedRoles as $roleName) {
            $user = User::factory()->create();
            $user->assignRole($roleName);

            foreach ($reportRoutes as $routeName) {
                $this->actingAs($user)->get(route($routeName))->assertForbidden();
            }
        }

        // User with ONLY reports.view (NO dashboard.view and NO reports.financial.view)
        $fixture = $this->seedFixtureData();
        $reportsOnlyUser = User::factory()->create();
        $reportsOnlyUser->givePermissionTo('reports.view');

        $this->actingAs($reportsOnlyUser)->get(route('admin.dashboard'))->assertForbidden();

        $this->actingAs($reportsOnlyUser)->get(route('admin.reports.index'))
            ->assertOk()
            ->assertDontSee('Back to Dashboard')
            ->assertSee('Product &amp; Package Sales Reports', false)
            ->assertDontSee('Financial Reports')
            ->assertDontSee('1,234.00');

        $this->actingAs($reportsOnlyUser)->get(route('admin.reports.products'))
            ->assertOk()
            ->assertSee('Snapshot Tomato')
            ->assertSee('Current Category')
            ->assertSee("Category reflects the product's current category; historical category snapshots are not available.", false)
            ->assertDontSee('1,234.00')
            ->assertDontSee('Line Sales Amount');

        $this->actingAs($reportsOnlyUser)->get(route('admin.reports.packages'))
            ->assertOk()
            ->assertSee('500 g')
            ->assertSee('Current Category')
            ->assertSee("Category reflects the product's current category; historical category snapshots are not available.", false)
            ->assertDontSee('Package Line Sales');

        $this->actingAs($reportsOnlyUser)->get(route('admin.reports.weekly-baskets'))
            ->assertOk()
            ->assertSee('Family Harvest Box')
            ->assertDontSee('Basket Line Sales');

        foreach (['admin.reports.revenue', 'admin.reports.collections', 'admin.reports.refunds'] as $finRoute) {
            $this->actingAs($reportsOnlyUser)->get(route($finRoute))->assertForbidden();
        }

        // Order Manager given ONLY reports.view (no reports.financial.view)
        $opsWithReportsView = User::factory()->create();
        $opsWithReportsView->assignRole(AdminRole::OrderManager->value);
        $opsWithReportsView->givePermissionTo('reports.view');

        // Allowed non-financial routes
        $this->actingAs($opsWithReportsView)->get(route('admin.reports.index'))
            ->assertOk()
            ->assertSee('Product &amp; Package Sales Reports', false)
            ->assertDontSee('Financial Reports')
            ->assertDontSee('1,234.00');

        $this->actingAs($opsWithReportsView)->get(route('admin.reports.products'))
            ->assertOk()
            ->assertSee('Snapshot Tomato')
            ->assertDontSee('1,234.00')
            ->assertDontSee('Line Sales Amount');

        $this->actingAs($opsWithReportsView)->get(route('admin.reports.packages'))
            ->assertOk()
            ->assertSee('500 g')
            ->assertDontSee('Package Line Sales');

        $this->actingAs($opsWithReportsView)->get(route('admin.reports.weekly-baskets'))
            ->assertOk()
            ->assertSee('Family Harvest Box')
            ->assertDontSee('Basket Line Sales');

        // Denied financial routes
        foreach (['admin.reports.revenue', 'admin.reports.collections', 'admin.reports.refunds'] as $finRoute) {
            $this->actingAs($opsWithReportsView)->get(route($finRoute))->assertForbidden();
        }

        // Livewire direct check for unauthorized financial values
        Livewire::actingAs($opsWithReportsView)
            ->test(ReportsIndex::class)
            ->assertDontSee('1,234.00')
            ->assertDontSee('Open Revenue Summary');

        Livewire::actingAs($opsWithReportsView)
            ->test(ProductSales::class)
            ->assertSee('Snapshot Tomato')
            ->assertDontSee('₹500.00')
            ->assertDontSee('₹734.00');
    }

    public function test_financial_reports_accuracy_negative_net_revenue_and_orphan_refunds(): void
    {
        $this->seedFixtureData();

        $accounts = User::factory()->create();
        $accounts->assignRole(AdminRole::AccountsStaff->value);

        $period7d = ReportPeriod::fromPreset(ReportPeriod::PRESET_LAST_7_DAYS, now: Carbon::parse('2026-12-16 14:30:00', ReportPeriod::TIMEZONE));
        $reporting = app(ReportingMetrics::class);
        $summary7d = $reporting->revenueSummary($period7d);
        $this->assertSame(123400, $summary7d['captured_paise']);
        $this->assertSame(1, $summary7d['captured_count']);
        $this->assertSame(1, $summary7d['distinct_paid_orders_count']);
        $this->assertSame(50000, $summary7d['processed_refunds_paise']);
        $this->assertSame(2, $summary7d['processed_refunds_count']);
        $this->assertSame(73400, $summary7d['net_revenue_paise']);
        $this->assertSame(90000, $summary7d['orphan_gateway_refunds_paise']);

        $periodToday = ReportPeriod::fromPreset(ReportPeriod::PRESET_TODAY, now: Carbon::parse('2026-12-16 14:30:00', ReportPeriod::TIMEZONE));
        $summaryToday = $reporting->revenueSummary($periodToday);
        $this->assertSame(-30000, $summaryToday['net_revenue_paise']);

        // Revenue Summary on 2026-12-16 (7d):
        // Captured = 123400 (₹1,234.00) on 2026-12-15
        // Processed refund = 20000 (₹200.00) on 2026-12-15
        // Orphan gateway refund = 90000 (₹900.00) on 2026-12-15 (separate!)
        // Net Revenue = 123400 - 20000 = 103400 (₹1,034.00)
        Livewire::actingAs($accounts)
            ->test(RevenueSummary::class)
            ->assertSee('₹1,234.00')
            ->assertSee('₹200.00')
            ->assertSee('₹1,034.00')
            ->assertSee('₹900.00')
            ->assertDontSee('Sandbox Capture');

        // Negative net revenue preserved on 2026-12-16 (today only has a ₹300.00 refund, ₹0 captured)
        Livewire::actingAs($accounts)
            ->test(RevenueSummary::class)
            ->set('preset', ReportPeriod::PRESET_TODAY)
            ->assertSee('-₹300.00')
            ->assertSee('Negative');

        // Payment Collections: distinct paid orders = 1 even with multiple attempts/methods, sandbox/failed excluded
        Livewire::actingAs($accounts)
            ->test(PaymentCollections::class)
            ->assertSee('₹1,234.00')
            ->assertSee('PAY-RPT-WIN')
            ->assertDontSee('PAY-RPT-SANDBOX')
            ->assertDontSee('PAY-RPT-FAILED')
            ->set('methodFilter', OrderPaymentMethod::Card->value)
            ->assertSee('No captured payments');

        // Refund Summary: processed refunds shown, pending/failed/sandbox excluded, orphan shown separately
        Livewire::actingAs($accounts)
            ->test(RefundSummary::class)
            ->assertSee('REF-RPT-DONE')
            ->assertSee('REF-RPT-TODAY')
            ->assertSee('pay_orphan_rpt')
            ->assertDontSee('REF-RPT-PENDING')
            ->assertDontSee('REF-RPT-SANDBOX');
    }

    public function test_product_package_and_weekly_basket_reports_preserve_snapshots_and_units(): void
    {
        $fixture = $this->seedFixtureData();

        // Mutate product name & price AFTER order placement to prove historical snapshots are preserved
        $fixture['product']->update([
            'name' => 'Renamed Current Product',
            'actual_price_paise' => 1099900,
            'selling_price_paise' => 999900,
        ]);

        $admin = User::factory()->create();
        $admin->assignRole(AdminRole::Admin->value);

        // Product Sales: includes Snapshot Tomato (500 g & 1 kg separately) + Family Harvest Box (counted once),
        // excludes Unpaid, Cancelled, Sandbox, FreeGift, and Renamed Current Product
        Livewire::actingAs($admin)
            ->test(ProductSales::class)
            ->assertSee('Snapshot Tomato')
            ->assertSee('500 g')
            ->assertSee('1 kg')
            ->assertSee('Family Harvest Box')
            ->assertSee('₹73.40')
            ->assertSee('₹660.60')
            ->assertSee('₹500.00')
            ->assertDontSee('₹734.00')
            ->assertDontSee('Renamed Current Product')
            ->assertDontSee('Free Mint Gift')
            ->assertDontSee('Cancelled Spinach')
            ->assertDontSee('Unpaid Potato')
            ->set('search', 'Family Harvest')
            ->assertSee('Family Harvest Box')
            ->assertDontSee('Snapshot Tomato');

        // Package Sales: keeps 500 g and 1 kg distinct, excludes Weekly Basket and Free Gift
        Livewire::actingAs($admin)
            ->test(PackageSales::class)
            ->assertSee('Snapshot Tomato')
            ->assertSee('500 g')
            ->assertSee('1 kg')
            ->assertDontSee('Family Harvest Box');

        // Weekly Basket Sales: counted once (2 baskets), component snapshot not expanded
        Livewire::actingAs($admin)
            ->test(WeeklyBasketSales::class)
            ->assertSee('Family Harvest Box')
            ->assertSee('₹500.00')
            ->assertDontSee('Basket Component Carrot');
    }

    public function test_shared_period_filter_presets_custom_validation_and_pagination(): void
    {
        $this->seedFixtureData();

        $admin = User::factory()->create();
        $admin->assignRole(AdminRole::Admin->value);

        $component = Livewire::actingAs($admin)->test(RevenueSummary::class);

        foreach ([
            ReportPeriod::PRESET_TODAY,
            ReportPeriod::PRESET_YESTERDAY,
            ReportPeriod::PRESET_LAST_7_DAYS,
            ReportPeriod::PRESET_LAST_30_DAYS,
            ReportPeriod::PRESET_THIS_MONTH,
            ReportPeriod::PRESET_PREVIOUS_MONTH,
            ReportPeriod::PRESET_CURRENT_FY,
            ReportPeriod::PRESET_PREVIOUS_FY,
        ] as $preset) {
            $component->set('preset', $preset)->assertSet('periodError', null);
        }

        // Reversed custom date range
        $component
            ->set('preset', ReportPeriod::PRESET_CUSTOM)
            ->set('fromDate', '2026-12-20')
            ->set('toDate', '2026-12-10')
            ->call('applyCustomRange')
            ->assertSee('Invalid Custom Date Range')
            ->assertSee('on or before end date');

        // Oversized custom range (> 366 days)
        $component
            ->set('fromDate', '2025-01-01')
            ->set('toDate', '2026-12-16')
            ->call('applyCustomRange')
            ->assertSee('cannot exceed 366 days');

        // Valid custom range
        $component
            ->set('fromDate', '2026-12-15')
            ->set('toDate', '2026-12-15')
            ->call('applyCustomRange')
            ->assertSet('periodError', null)
            ->assertSee('₹1,234.00');
    }

    /**
     * @return array{product: Product}
     */
    private function seedFixtureData(): array
    {
        $admin = User::factory()->create();
        $admin->assignRole(AdminRole::SuperAdmin->value);

        $custUser = User::factory()->create();
        $profile = CustomerProfile::query()->create([
            'user_id' => $custUser->id,
            'customer_code' => 'CUST-STG3-1',
            'full_name' => $custUser->name,
            'mobile_number' => '9876500444',
            'email' => $custUser->email,
            'account_status' => 'active',
            'customer_type' => CustomerType::cases()[0],
        ]);
        $city = City::query()->create(['name' => 'Bengaluru', 'state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::query()->create(['city_id' => $city->id, 'name' => 'Stage3 Area', 'is_active' => true]);
        $sa = ServiceArea::query()->create(['area_id' => $area->id, 'pincode' => '560033', 'delivery_charge_paise' => 0, 'is_active' => true]);
        $addr = CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'address_type' => 'home',
            'recipient_name' => $custUser->name,
            'recipient_mobile' => '9876500444',
            'address_line_1' => '3rd Main',
            'city' => 'Bengaluru',
            'state' => 'Karnataka',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $sa->id,
            'pincode' => '560033',
            'is_default' => true,
        ]);

        $cat = Category::query()->create(['name' => 'Organic Vegetables', 'slug' => 'organic-veg-stg3', 'is_active' => true]);
        $product = Product::query()->create([
            'name' => 'Snapshot Tomato',
            'slug' => 'snapshot-tomato-stg3',
            'sku' => 'SKU-STG3-1',
            'category_id' => $cat->id,
            'unit_label' => '1 kg',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram->value,
            'actual_price_paise' => 8000,
            'selling_price_paise' => 6000,
            'is_active' => true,
            'is_published' => true,
        ]);
        $pkg500g = ProductPackage::query()->create([
            'product_id' => $product->id,
            'quantity' => '500.000',
            'unit_of_measure' => UnitOfMeasure::Gram->value,
            'actual_price_paise' => 4500,
            'selling_price_paise' => 3670,
            'is_default' => true,
            'is_active' => true,
        ]);
        $pkg1kg = ProductPackage::query()->create([
            'product_id' => $product->id,
            'quantity' => '1.000',
            'unit_of_measure' => UnitOfMeasure::Kilogram->value,
            'actual_price_paise' => 8000,
            'selling_price_paise' => 7000,
            'is_default' => false,
            'is_active' => true,
        ]);
        $basket = WeeklyBasket::query()->create([
            'name' => 'Family Harvest Box',
            'slug' => 'family-harvest-box-stg3',
            'selling_price_paise' => 25000,
            'starts_at' => now()->subDays(5),
            'ends_at' => now()->addDays(5),
            'is_active' => true,
            'is_published' => true,
        ]);

        $yesterday = Carbon::parse('2026-12-15 11:00:00', ReportPeriod::TIMEZONE);
        $today = Carbon::parse('2026-12-16 10:00:00', ReportPeriod::TIMEZONE);

        // 1. Valid paid non-sandbox order on 2026-12-15
        $paidOrder = Order::query()->create([
            'order_code' => 'NB-STG3-01',
            'customer_profile_id' => $profile->id,
            'customer_address_id' => $addr->id,
            'service_area_id' => $sa->id,
            'delivery_address_snapshot' => ['recipient_name' => $custUser->name, 'address_line_1' => '3rd Main', 'city' => 'Bengaluru', 'pincode' => '560033'],
            'order_status' => OrderStatus::Confirmed,
            'payment_status' => OrderPaymentStatus::Paid,
            'subtotal_paise' => 123400,
            'payable_amount_paise' => 123400,
            'source_channel' => 'storefront',
            'placed_at' => $yesterday,
        ]);
        $winPay = OrderPayment::query()->create([
            'payment_reference' => 'PAY-RPT-WIN',
            'order_id' => $paidOrder->id,
            'payment_method' => OrderPaymentMethod::Upi,
            'gateway' => 'razorpay',
            'is_sandbox' => false,
            'status' => OrderPaymentRecordStatus::Paid,
            'expected_amount_paise' => 123400,
            'captured_amount_paise' => 123400,
            'paid_at' => $yesterday,
            'idempotency_key' => 'stg3-win',
            'payload_hash' => hash('sha256', 'stg3-win'),
            'created_by' => $admin->id,
        ]);
        // Failed payment on same order must be excluded
        OrderPayment::query()->create([
            'payment_reference' => 'PAY-RPT-FAILED',
            'order_id' => $paidOrder->id,
            'payment_method' => OrderPaymentMethod::Card,
            'gateway' => 'razorpay',
            'is_sandbox' => false,
            'status' => OrderPaymentRecordStatus::Failed,
            'expected_amount_paise' => 123400,
            'captured_amount_paise' => 0,
            'idempotency_key' => 'stg3-fail',
            'payload_hash' => hash('sha256', 'stg3-fail'),
            'created_by' => $admin->id,
        ]);

        OrderItem::query()->create([
            'order_id' => $paidOrder->id,
            'line_type' => OrderItemLineType::ProductPackage,
            'product_id' => $product->id,
            'product_package_id' => $pkg500g->id,
            'product_name_snapshot' => 'Snapshot Tomato',
            'package_label_snapshot' => '500 g',
            'unit_quantity_snapshot' => 500,
            'unit_of_measure_snapshot' => UnitOfMeasure::Gram->value,
            'unit_price_paise' => 3670,
            'quantity' => '2.000',
            'line_subtotal_paise' => 7340,
            'net_line_paise' => 7340,
            'admin_adjustment_paise' => 0,
        ]);
        OrderItem::query()->create([
            'order_id' => $paidOrder->id,
            'line_type' => OrderItemLineType::ProductPackage,
            'product_id' => $product->id,
            'product_package_id' => $pkg1kg->id,
            'product_name_snapshot' => 'Snapshot Tomato',
            'package_label_snapshot' => '1 kg',
            'unit_quantity_snapshot' => 1,
            'unit_of_measure_snapshot' => UnitOfMeasure::Kilogram->value,
            'unit_price_paise' => 66060,
            'quantity' => '1.000',
            'line_subtotal_paise' => 66060,
            'net_line_paise' => 66060,
            'admin_adjustment_paise' => 0,
        ]);
        OrderItem::query()->create([
            'order_id' => $paidOrder->id,
            'line_type' => OrderItemLineType::WeeklyBasket,
            'weekly_basket_id' => $basket->id,
            'product_name_snapshot' => 'Family Harvest Box',
            'package_label_snapshot' => 'Weekly Box',
            'unit_quantity_snapshot' => 1,
            'unit_of_measure_snapshot' => 'basket',
            'unit_price_paise' => 25000,
            'quantity' => '2.000',
            'line_subtotal_paise' => 50000,
            'net_line_paise' => 50000,
            'admin_adjustment_paise' => 0,
            'components_snapshot' => [['name' => 'Basket Component Carrot', 'qty' => 2]],
        ]);
        OrderItem::query()->create([
            'order_id' => $paidOrder->id,
            'line_type' => OrderItemLineType::FreeGift,
            'product_id' => $product->id,
            'product_name_snapshot' => 'Free Mint Gift',
            'unit_quantity_snapshot' => 1,
            'unit_of_measure_snapshot' => UnitOfMeasure::Bunch->value,
            'unit_price_paise' => 0,
            'quantity' => '1.000',
            'line_subtotal_paise' => 0,
            'net_line_paise' => 0,
            'admin_adjustment_paise' => 0,
        ]);

        // Processed refund on 2026-12-15 + another on 2026-12-16 (for negative net revenue test)
        OrderRefund::query()->create([
            'refund_reference' => 'REF-RPT-DONE',
            'order_id' => $paidOrder->id,
            'order_payment_id' => $winPay->id,
            'amount_paise' => 20000,
            'status' => OrderRefundStatus::Processed,
            'trigger_type' => 'manual',
            'reason' => 'Partial quality refund',
            'gateway' => 'razorpay',
            'is_sandbox' => false,
            'idempotency_key' => 'ref-rpt-done',
            'payload_hash' => hash('sha256', 'ref-rpt-done'),
            'processed_at' => $yesterday,
            'requested_by' => $admin->id,
        ]);
        OrderRefund::query()->create([
            'refund_reference' => 'REF-RPT-TODAY',
            'order_id' => $paidOrder->id,
            'order_payment_id' => $winPay->id,
            'amount_paise' => 30000,
            'status' => OrderRefundStatus::Processed,
            'trigger_type' => 'manual',
            'reason' => 'Next day refund',
            'gateway' => 'razorpay',
            'is_sandbox' => false,
            'idempotency_key' => 'ref-rpt-today',
            'payload_hash' => hash('sha256', 'ref-rpt-today'),
            'processed_at' => $today,
            'requested_by' => $admin->id,
        ]);
        // Pending refund must be excluded
        OrderRefund::query()->create([
            'refund_reference' => 'REF-RPT-PENDING',
            'order_id' => $paidOrder->id,
            'order_payment_id' => $winPay->id,
            'amount_paise' => 15000,
            'status' => OrderRefundStatus::Pending,
            'trigger_type' => 'manual',
            'reason' => 'Pending approval',
            'gateway' => 'razorpay',
            'is_sandbox' => false,
            'idempotency_key' => 'ref-rpt-pend',
            'payload_hash' => hash('sha256', 'ref-rpt-pend'),
            'requested_by' => $admin->id,
        ]);

        // Orphan gateway refund on 2026-12-15 (separate!)
        RazorpayPayment::query()->create([
            'order_id' => $paidOrder->id,
            'order_payment_id' => $winPay->id,
            'attempt_no' => 2,
            'attempt_reference' => 'ATT-ORPHAN-RPT-1',
            'razorpay_order_id' => 'order_orphan_rpt',
            'razorpay_payment_id' => 'pay_orphan_rpt',
            'amount_paise' => 90000,
            'currency' => 'INR',
            'status' => RazorpayPaymentStatus::Refunded,
            'is_winning_capture' => false,
            'refund_id' => 'rfnd_orphan_rpt',
            'refund_status' => 'processed',
            'refunded_amount_paise' => 90000,
            'refunded_at' => $yesterday,
            'idempotency_key' => 'orp-rpt-1',
        ]);

        // 2. Sandbox order + sandbox payment + sandbox refund (all excluded)
        $sandboxOrder = Order::query()->create([
            'order_code' => 'NB-STG3-SB',
            'customer_profile_id' => $profile->id,
            'customer_address_id' => $addr->id,
            'service_area_id' => $sa->id,
            'delivery_address_snapshot' => ['recipient_name' => $custUser->name, 'address_line_1' => '3rd Main', 'city' => 'Bengaluru', 'pincode' => '560033'],
            'order_status' => OrderStatus::Confirmed,
            'payment_status' => OrderPaymentStatus::Paid,
            'subtotal_paise' => 44000,
            'payable_amount_paise' => 44000,
            'source_channel' => 'storefront',
            'placed_at' => $yesterday,
        ]);
        $sbPay = OrderPayment::query()->create([
            'payment_reference' => 'PAY-RPT-SANDBOX',
            'order_id' => $sandboxOrder->id,
            'payment_method' => OrderPaymentMethod::Upi,
            'gateway' => 'sandbox',
            'is_sandbox' => true,
            'status' => OrderPaymentRecordStatus::Paid,
            'expected_amount_paise' => 44000,
            'captured_amount_paise' => 44000,
            'paid_at' => $yesterday,
            'idempotency_key' => 'stg3-sb',
            'payload_hash' => hash('sha256', 'stg3-sb'),
            'created_by' => $admin->id,
        ]);
        OrderRefund::query()->create([
            'refund_reference' => 'REF-RPT-SANDBOX',
            'order_id' => $sandboxOrder->id,
            'order_payment_id' => $sbPay->id,
            'amount_paise' => 44000,
            'status' => OrderRefundStatus::Processed,
            'trigger_type' => 'manual',
            'reason' => 'Sandbox refund',
            'gateway' => 'sandbox',
            'is_sandbox' => true,
            'idempotency_key' => 'ref-rpt-sb',
            'payload_hash' => hash('sha256', 'ref-rpt-sb'),
            'processed_at' => $yesterday,
            'requested_by' => $admin->id,
        ]);

        // 3. Unpaid order + Cancelled order (both excluded from product sales)
        $unpaidOrder = Order::query()->create([
            'order_code' => 'NB-STG3-UNPAID',
            'customer_profile_id' => $profile->id,
            'customer_address_id' => $addr->id,
            'service_area_id' => $sa->id,
            'delivery_address_snapshot' => ['recipient_name' => $custUser->name, 'address_line_1' => '3rd Main', 'city' => 'Bengaluru', 'pincode' => '560033'],
            'order_status' => OrderStatus::PendingPayment,
            'payment_status' => OrderPaymentStatus::Unpaid,
            'subtotal_paise' => 11000,
            'payable_amount_paise' => 11000,
            'source_channel' => 'storefront',
            'placed_at' => $yesterday,
        ]);
        OrderItem::query()->create([
            'order_id' => $unpaidOrder->id,
            'line_type' => OrderItemLineType::ProductPackage,
            'product_id' => $product->id,
            'product_package_id' => $pkg500g->id,
            'product_name_snapshot' => 'Unpaid Potato',
            'package_label_snapshot' => '500 g',
            'unit_quantity_snapshot' => 500,
            'unit_of_measure_snapshot' => UnitOfMeasure::Gram->value,
            'unit_price_paise' => 11000,
            'quantity' => '1.000',
            'line_subtotal_paise' => 11000,
            'net_line_paise' => 11000,
            'admin_adjustment_paise' => 0,
        ]);

        $cancelledOrder = Order::query()->create([
            'order_code' => 'NB-STG3-CANCEL',
            'customer_profile_id' => $profile->id,
            'customer_address_id' => $addr->id,
            'service_area_id' => $sa->id,
            'delivery_address_snapshot' => ['recipient_name' => $custUser->name, 'address_line_1' => '3rd Main', 'city' => 'Bengaluru', 'pincode' => '560033'],
            'order_status' => OrderStatus::Cancelled,
            'payment_status' => OrderPaymentStatus::Paid,
            'subtotal_paise' => 12000,
            'payable_amount_paise' => 12000,
            'source_channel' => 'storefront',
            'placed_at' => $yesterday,
        ]);
        OrderItem::query()->create([
            'order_id' => $cancelledOrder->id,
            'line_type' => OrderItemLineType::ProductPackage,
            'product_id' => $product->id,
            'product_package_id' => $pkg500g->id,
            'product_name_snapshot' => 'Cancelled Spinach',
            'package_label_snapshot' => '500 g',
            'unit_quantity_snapshot' => 500,
            'unit_of_measure_snapshot' => UnitOfMeasure::Gram->value,
            'unit_price_paise' => 12000,
            'quantity' => '1.000',
            'line_subtotal_paise' => 12000,
            'net_line_paise' => 12000,
            'admin_adjustment_paise' => 0,
        ]);

        return ['product' => $product];
    }
}
