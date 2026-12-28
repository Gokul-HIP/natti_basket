<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AddressType;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderItemLineType;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderPaymentRecordStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderRefundStatus;
use App\Enums\OrderReservationStatus;
use App\Enums\OrderStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Dashboard;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\OrderRefund;
use App\Models\Product;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\User;
use App\Services\AdminDashboardMetricsService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class AdminDashboardMetricsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Carbon::setTestNow(Carbon::parse('2026-12-16 14:30:00', AdminDashboardMetricsService::TIMEZONE));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_guests_cannot_view_dashboard(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }

    public function test_empty_database_shows_zero_metrics_without_demo_data(): void
    {
        $admin = $this->makeAdmin();

        Livewire::actingAs($admin)
            ->test(Dashboard::class)
            ->assertSee('Live Operations Dashboard')
            ->assertSee('₹0.00')
            ->assertSee('0')
            ->assertDontSee('DEMO-1001')
            ->assertSee('No Recent Orders');
    }

    public function test_revenue_orders_delivered_customers_and_refund_accounting(): void
    {
        $admin = $this->makeAdmin();
        [$customer] = $this->makeCustomer('DASH-1');
        $product = $this->makeProduct('Tomato', 'dash-tomato', 100000);
        $this->stockProduct($product, '10.000', '1.000');

        $paid = $this->makeOrder($customer, $product, [
            'order_code' => 'NB-DASH-0001',
            'payable_amount_paise' => 150000,
            'payment_status' => OrderPaymentStatus::Paid,
            'order_status' => OrderStatus::Completed,
            'delivery_status' => OrderDeliveryStatus::Delivered,
            'source_channel' => 'storefront',
            'placed_at' => Carbon::parse('2026-12-16 10:00:00', AdminDashboardMetricsService::TIMEZONE),
            'delivered_at' => Carbon::parse('2026-12-16 12:00:00', AdminDashboardMetricsService::TIMEZONE),
        ]);
        $this->makePaidPayment($paid, 150000, Carbon::parse('2026-12-16 10:05:00', AdminDashboardMetricsService::TIMEZONE));

        $unpaid = $this->makeOrder($customer, $product, [
            'order_code' => 'NB-DASH-0002',
            'payable_amount_paise' => 90000,
            'payment_status' => OrderPaymentStatus::Unpaid,
            'order_status' => OrderStatus::PendingPayment,
            'source_channel' => 'storefront',
            'placed_at' => Carbon::parse('2026-12-16 11:00:00', AdminDashboardMetricsService::TIMEZONE),
        ]);
        OrderPayment::query()->create([
            'payment_reference' => 'NB-PAY-FAIL1',
            'order_id' => $unpaid->id,
            'payment_method' => OrderPaymentMethod::Upi,
            'gateway' => 'razorpay',
            'is_sandbox' => false,
            'status' => OrderPaymentRecordStatus::Failed,
            'expected_amount_paise' => 90000,
            'captured_amount_paise' => 0,
            'idempotency_key' => 'fail-1',
            'payload_hash' => hash('sha256', 'fail-1'),
            'created_by' => $admin->id,
        ]);

        $refunded = $this->makeOrder($customer, $product, [
            'order_code' => 'NB-DASH-0003',
            'payable_amount_paise' => 50000,
            'payment_status' => OrderPaymentStatus::PartiallyRefunded,
            'order_status' => OrderStatus::Confirmed,
            'source_channel' => 'admin',
            'placed_at' => Carbon::parse('2026-12-16 09:00:00', AdminDashboardMetricsService::TIMEZONE),
        ]);
        $payment = $this->makePaidPayment($refunded, 50000, Carbon::parse('2026-12-16 09:05:00', AdminDashboardMetricsService::TIMEZONE));
        OrderRefund::query()->create([
            'refund_reference' => 'NB-REF-0001',
            'order_id' => $refunded->id,
            'order_payment_id' => $payment->id,
            'amount_paise' => 20000,
            'status' => OrderRefundStatus::Processed,
            'trigger_type' => 'manual',
            'reason' => 'Partial return',
            'gateway' => 'razorpay',
            'is_sandbox' => false,
            'idempotency_key' => 'refund-dash-1',
            'payload_hash' => hash('sha256', 'refund-dash-1'),
            'processed_at' => Carbon::parse('2026-12-16 13:00:00', AdminDashboardMetricsService::TIMEZONE),
            'requested_by' => $admin->id,
        ]);

        $metrics = app(AdminDashboardMetricsService::class)->snapshot(
            $admin,
            'today',
            '2026-27',
            'hourly',
        );

        $this->assertSame(200000, $metrics['revenue_captured_paise']);
        $this->assertSame(20000, $metrics['revenue_refunded_paise']);
        $this->assertSame(180000, $metrics['revenue_paise']);
        $this->assertSame(3, $metrics['orders_count']);
        $this->assertSame(1, $metrics['delivered_count']);
        $this->assertSame(1, $metrics['customers_count']);
        $this->assertGreaterThanOrEqual(1, $metrics['pending_count']);
    }

    public function test_hourly_daily_weekly_and_financial_year_filters(): void
    {
        $admin = $this->makeAdmin();
        [$customer] = $this->makeCustomer('DASH-2');
        $product = $this->makeProduct('Onion', 'dash-onion', 80000);

        $today = $this->makeOrder($customer, $product, [
            'order_code' => 'NB-DASH-H1',
            'payable_amount_paise' => 80000,
            'payment_status' => OrderPaymentStatus::Paid,
            'order_status' => OrderStatus::Placed,
            'placed_at' => Carbon::parse('2026-12-16 08:15:00', AdminDashboardMetricsService::TIMEZONE),
            'source_channel' => 'storefront',
        ]);
        $this->makePaidPayment($today, 80000, Carbon::parse('2026-12-16 08:20:00', AdminDashboardMetricsService::TIMEZONE));

        $yesterday = $this->makeOrder($customer, $product, [
            'order_code' => 'NB-DASH-H2',
            'payable_amount_paise' => 40000,
            'payment_status' => OrderPaymentStatus::Paid,
            'order_status' => OrderStatus::Placed,
            'placed_at' => Carbon::parse('2026-12-15 18:00:00', AdminDashboardMetricsService::TIMEZONE),
            'source_channel' => 'admin',
        ]);
        $this->makePaidPayment($yesterday, 40000, Carbon::parse('2026-12-15 18:05:00', AdminDashboardMetricsService::TIMEZONE));

        $service = app(AdminDashboardMetricsService::class);

        $hourly = $service->snapshot($admin, 'today', '2026-27', 'hourly');
        $this->assertCount(24, $hourly['chart']['labels']);
        $this->assertSame(80000, $hourly['chart']['revenue'][8]);
        $this->assertSame(1, $hourly['chart']['orders'][8]);
        $this->assertSame(80000, $hourly['revenue_paise']);

        $weekly = $service->snapshot($admin, '7d', '2026-27', 'weekly');
        $this->assertSame(120000, $weekly['revenue_paise']);
        $this->assertSame(2, $weekly['orders_count']);
        $this->assertCount(7, $weekly['chart']['labels']);
        $this->assertCount(7, $weekly['chart']['revenue']);
        $this->assertCount(7, $weekly['chart']['orders']);
        $this->assertContains(0, $weekly['chart']['revenue']);
        $this->assertContains(0, $weekly['chart']['orders']);
        $this->assertSame(0, $hourly['chart']['revenue'][0]);
        $this->assertSame(0, $hourly['chart']['orders'][0]);

        $fy = $service->snapshot($admin, 'today', '2025-26', 'daily');
        $this->assertSame(0, $fy['fy_revenue_paise']);

        $currentFy = $service->snapshot($admin, 'today', '2026-27', 'daily');
        $this->assertSame(120000, $currentFy['fy_revenue_paise']);
    }

    public function test_sales_sources_and_unsupported_channels_are_honest(): void
    {
        $admin = $this->makeAdmin();
        [$customer] = $this->makeCustomer('DASH-3');
        $product = $this->makeProduct('Beans', 'dash-beans', 60000);

        $web = $this->makeOrder($customer, $product, [
            'order_code' => 'NB-DASH-S1',
            'payable_amount_paise' => 60000,
            'source_channel' => 'storefront',
            'placed_at' => now(),
            'order_status' => OrderStatus::Placed,
            'payment_status' => OrderPaymentStatus::Paid,
        ]);
        $this->makePaidPayment($web, 60000, now());

        $pos = $this->makeOrder($customer, $product, [
            'order_code' => 'NB-DASH-S2',
            'payable_amount_paise' => 60000,
            'source_channel' => 'admin',
            'placed_at' => now(),
            'order_status' => OrderStatus::Placed,
            'payment_status' => OrderPaymentStatus::Paid,
        ]);
        $this->makePaidPayment($pos, 60000, now());

        $metrics = app(AdminDashboardMetricsService::class)->snapshot($admin, 'today', '2026-27', 'daily');
        $byKey = collect($metrics['sales_sources'])->keyBy('key');

        $this->assertSame(1, $byKey['storefront']['orders']);
        $this->assertSame(1, $byKey['admin']['orders']);
        $this->assertFalse($byKey['whatsapp']['supported']);
        $this->assertSame(0, $byKey['whatsapp']['orders']);
        $this->assertFalse($byKey['phone']['supported']);
        $this->assertSame(50.0, $byKey['storefront']['pct']);
    }

    public function test_top_selling_products_and_low_stock(): void
    {
        $admin = $this->makeAdmin();
        [$customer] = $this->makeCustomer('DASH-4');
        $tomato = $this->makeProduct('Dash Tomato', 'dash-top-tomato', 10000);
        $onion = $this->makeProduct('Dash Onion', 'dash-top-onion', 20000);
        $this->stockProduct($tomato, '2.000', '5.000');
        $this->stockProduct($onion, '20.000', null);

        $order = $this->makeOrder($customer, $tomato, [
            'order_code' => 'NB-DASH-T1',
            'payable_amount_paise' => 50000,
            'placed_at' => now(),
            'order_status' => OrderStatus::Placed,
            'payment_status' => OrderPaymentStatus::Paid,
            'source_channel' => 'storefront',
        ]);
        OrderItem::query()->where('order_id', $order->id)->update([
            'quantity' => '3.000',
            'line_subtotal_paise' => 30000,
            'net_line_paise' => 30000,
        ]);
        OrderItem::query()->create([
            'order_id' => $order->id,
            'line_type' => OrderItemLineType::ProductPackage,
            'product_id' => $onion->id,
            'product_name_snapshot' => $onion->name,
            'unit_quantity_snapshot' => 1,
            'unit_of_measure_snapshot' => UnitOfMeasure::Kilogram->value,
            'unit_price_paise' => 20000,
            'quantity' => '1.000',
            'line_subtotal_paise' => 20000,
            'net_line_paise' => 20000,
            'admin_adjustment_paise' => 0,
        ]);
        $this->makePaidPayment($order, 50000, Carbon::parse('2026-12-16 10:05:00', AdminDashboardMetricsService::TIMEZONE));

        $metrics = app(AdminDashboardMetricsService::class)->snapshot($admin, 'today', '2026-27', 'daily');

        $this->assertSame('Dash Tomato', $metrics['top_products'][0]['name']);
        $this->assertSame(1, $metrics['low_stock_count']);
    }

    public function test_livewire_filters_and_demo_preview_still_work(): void
    {
        $admin = $this->makeAdmin(['name' => 'Anand Rao']);

        Livewire::actingAs($admin)
            ->test(Dashboard::class)
            ->assertSee('Anand!')
            ->assertSet('showDemoPreview', false)
            ->call('setChartView', 'weekly')
            ->assertSet('chartView', 'weekly')
            ->set('dateRange', '7d')
            ->assertSet('dateRange', '7d')
            ->call('toggleDemoPreview')
            ->assertSet('showDemoPreview', true)
            ->assertSee('DEMO-1001')
            ->set('orderSearch', 'Ananya')
            ->assertSee('DEMO-1002')
            ->assertDontSee('DEMO-1001')
            ->call('refreshSnapshot')
            ->assertDispatched('naati-toast');
    }

    private function makeAdmin(array $overrides = []): User
    {
        $admin = User::factory()->create(array_merge([
            'account_status' => AccountStatus::Active,
        ], $overrides));
        $admin->assignRole(AdminRole::Admin->value);

        return $admin;
    }

    /**
     * @return array{0: CustomerProfile}
     */
    private function makeCustomer(string $code): array
    {
        $user = User::factory()->create(['account_status' => AccountStatus::Active]);
        $user->assignRole(CustomerRole::Customer->value);
        $profile = CustomerProfile::query()->create([
            'user_id' => $user->id,
            'customer_code' => $code,
        ]);

        return [$profile];
    }

    private function makeProduct(string $name, string $slug, int $sellPaise): Product
    {
        $category = Category::query()->firstOrCreate(
            ['slug' => 'dash-greens'],
            ['name' => 'Greens', 'is_active' => true],
        );

        return Product::query()->create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'sku' => 'DSH-'.strtoupper(substr(md5($slug), 0, 8)),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => $sellPaise + 1000,
            'selling_price_paise' => $sellPaise,
            'is_active' => true,
            'short_description' => $name,
        ]);
    }

    private function stockProduct(Product $product, string $onHand, ?string $threshold): void
    {
        $city = City::query()->firstOrCreate(
            ['name' => 'Bengaluru'],
            ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true],
        );
        $area = Area::query()->firstOrCreate(
            ['city_id' => $city->id, 'name' => 'Dash Area'],
            ['is_active' => true],
        );
        $store = LocalStore::query()->firstOrCreate(
            ['name' => 'Dash Hub'],
            [
                'store_code' => 'DSH01',
                'contact_person' => 'Lead',
                'mobile_number' => '9876500999',
                'email' => 'dash@naatibasket.test',
                'address' => 'Dash Rd',
                'city_id' => $city->id,
                'area_id' => $area->id,
                'is_active' => true,
            ],
        );

        StoreInventory::query()->updateOrCreate(
            ['local_store_id' => $store->id, 'product_id' => $product->id],
            [
                'quantity_on_hand' => $onHand,
                'reserved_quantity' => '0.000',
                'low_stock_threshold' => $threshold,
                'is_active' => true,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeOrder(CustomerProfile $profile, Product $product, array $overrides): Order
    {
        $serviceArea = $this->makeServiceArea();
        $address = CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'address_type' => AddressType::Home,
            'recipient_name' => 'Dash Customer',
            'recipient_mobile' => '+919876540010',
            'address_line_1' => '10 Dash Lane',
            'city_id' => $serviceArea->area->city_id,
            'area_id' => $serviceArea->area_id,
            'service_area_id' => $serviceArea->id,
            'city' => $serviceArea->area->city->name,
            'area' => $serviceArea->area->name,
            'pincode' => $serviceArea->pincode,
            'is_default' => true,
            'is_active' => true,
        ]);

        $payable = (int) ($overrides['payable_amount_paise'] ?? 100000);

        $order = Order::query()->create(array_merge([
            'order_code' => 'NB-DASH-'.substr(uniqid(), -5),
            'customer_profile_id' => $profile->id,
            'customer_address_id' => $address->id,
            'service_area_id' => $serviceArea->id,
            'delivery_address_snapshot' => ['recipient_name' => 'Dash Customer'],
            'order_status' => OrderStatus::PendingPayment,
            'payment_status' => OrderPaymentStatus::Unpaid,
            'reservation_status' => OrderReservationStatus::Unreserved,
            'delivery_status' => OrderDeliveryStatus::Unassigned,
            'subtotal_paise' => $payable,
            'discount_paise' => 0,
            'deal_discount_paise' => 0,
            'main_coupon_discount_paise' => 0,
            'alternative_coupon_discount_paise' => 0,
            'coupon_discount_paise' => 0,
            'admin_adjustment_paise' => 0,
            'delivery_charge_paise' => 0,
            'payable_amount_paise' => $payable,
            'currency' => 'INR',
            'scheduled_delivery_date' => '2026-12-17',
            'delivery_slot' => 'morning',
            'source_channel' => 'storefront',
            'created_by' => $profile->user_id,
            'updated_by' => $profile->user_id,
        ], $overrides));

        OrderItem::query()->create([
            'order_id' => $order->id,
            'line_type' => OrderItemLineType::ProductPackage,
            'product_id' => $product->id,
            'product_name_snapshot' => $product->name,
            'unit_quantity_snapshot' => 1,
            'unit_of_measure_snapshot' => UnitOfMeasure::Kilogram->value,
            'unit_price_paise' => $product->selling_price_paise,
            'quantity' => '1.000',
            'line_subtotal_paise' => $product->selling_price_paise,
            'net_line_paise' => $product->selling_price_paise,
            'admin_adjustment_paise' => 0,
        ]);

        return $order->fresh();
    }

    private function makePaidPayment(Order $order, int $amountPaise, Carbon $paidAt): OrderPayment
    {
        return OrderPayment::query()->create([
            'payment_reference' => 'NB-PAY-'.substr(uniqid(), -5),
            'order_id' => $order->id,
            'payment_method' => OrderPaymentMethod::Upi,
            'gateway' => 'razorpay',
            'is_sandbox' => false,
            'status' => OrderPaymentRecordStatus::Paid,
            'expected_amount_paise' => $amountPaise,
            'captured_amount_paise' => $amountPaise,
            'paid_at' => $paidAt,
            'idempotency_key' => 'pay-'.$order->id.'-'.uniqid(),
            'payload_hash' => hash('sha256', 'pay-'.$order->id.uniqid()),
            'created_by' => $order->created_by,
        ]);
    }

    private static int $nextPincode = 560100;

    private function makeServiceArea(): ServiceArea
    {
        $city = City::query()->firstOrCreate(
            ['name' => 'Bengaluru'],
            ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true],
        );
        $area = Area::query()->firstOrCreate(
            ['city_id' => $city->id, 'name' => 'Dash Checkout Area'],
            ['is_active' => true],
        );

        do {
            $pincode = (string) (self::$nextPincode++);
        } while (ServiceArea::query()->where('area_id', $area->id)->where('pincode', $pincode)->exists());

        return ServiceArea::query()->create([
            'area_id' => $area->id,
            'pincode' => $pincode,
            'delivery_charge_paise' => 0,
            'is_active' => true,
        ])->fresh(['area.city']);
    }
}
