<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\CustomerType;
use App\Enums\OrderItemLineType;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderPaymentRecordStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Dashboard;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\ServiceArea;
use App\Models\User;
use App\Models\WeeklyBasket;
use App\Services\AdminDashboardMetricsService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardCorrectionsAndAuthorizationTest extends TestCase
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

    public function test_sales_sources_and_top_products_exclude_unpaid_sandbox_and_free_gifts_and_keep_packages_and_baskets_accurate(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(AdminRole::SuperAdmin->value);

        $custUser = User::factory()->create();
        $profile = CustomerProfile::query()->create([
            'user_id' => $custUser->id,
            'customer_code' => 'CUST-CORR-1',
            'full_name' => $custUser->name,
            'mobile_number' => '9876500222',
            'email' => $custUser->email,
            'account_status' => 'active',
            'customer_type' => CustomerType::cases()[0],
        ]);
        $city = City::query()->create(['name' => 'Bengaluru', 'state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::query()->create(['city_id' => $city->id, 'name' => 'Corr Area', 'is_active' => true]);
        $sa = ServiceArea::query()->create(['area_id' => $area->id, 'pincode' => '560011', 'delivery_charge_paise' => 0, 'is_active' => true]);
        $addr = CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'address_type' => 'home',
            'recipient_name' => $custUser->name,
            'recipient_mobile' => '9876500222',
            'address_line_1' => '100 Ft Rd',
            'city' => 'Bengaluru',
            'state' => 'Karnataka',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $sa->id,
            'pincode' => '560011',
            'is_default' => true,
        ]);

        $cat = Category::query()->create(['name' => 'Fresh', 'slug' => 'fresh-corr', 'is_active' => true]);
        $tomato = Product::query()->create([
            'name' => 'Country Tomato',
            'slug' => 'country-tomato-corr',
            'sku' => 'SKU-CT-1',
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
            'product_id' => $tomato->id,
            'quantity' => '500.000',
            'unit_of_measure' => UnitOfMeasure::Gram->value,
            'actual_price_paise' => 4500,
            'selling_price_paise' => 3500,
            'is_default' => true,
            'display_order' => 1,
        ]);
        $pkg1kg = ProductPackage::query()->create([
            'product_id' => $tomato->id,
            'quantity' => '1.000',
            'unit_of_measure' => UnitOfMeasure::Kilogram->value,
            'actual_price_paise' => 8000,
            'selling_price_paise' => 6000,
            'is_default' => false,
            'display_order' => 2,
        ]);
        $basket = WeeklyBasket::query()->create([
            'name' => 'Family Farm Box',
            'slug' => 'family-farm-box',
            'selling_price_paise' => 50000,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
            'is_active' => true,
        ]);

        $now = Carbon::parse('2026-12-16 11:00:00', AdminDashboardMetricsService::TIMEZONE);

        // 1. Paid real storefront order with two different package units + weekly basket + free gift
        $paidOrder = Order::query()->create([
            'order_code' => 'NB-CORR-01',
            'customer_profile_id' => $profile->id,
            'customer_address_id' => $addr->id,
            'service_area_id' => $sa->id,
            'delivery_address_snapshot' => ['recipient_name' => $custUser->name, 'address_line_1' => '100 Ft Rd', 'city' => 'Bengaluru', 'pincode' => '560011'],
            'order_status' => OrderStatus::Confirmed,
            'payment_status' => OrderPaymentStatus::Paid,
            'subtotal_paise' => 59500,
            'payable_amount_paise' => 59500,
            'source_channel' => 'storefront',
            'placed_at' => $now,
        ]);
        OrderPayment::query()->create([
            'payment_reference' => 'PAY-CORR-1',
            'order_id' => $paidOrder->id,
            'payment_method' => OrderPaymentMethod::Upi,
            'gateway' => 'razorpay',
            'is_sandbox' => false,
            'status' => OrderPaymentRecordStatus::Paid,
            'expected_amount_paise' => 59500,
            'captured_amount_paise' => 59500,
            'paid_at' => $now,
            'idempotency_key' => 'corr-1',
            'payload_hash' => hash('sha256', 'corr-1'),
            'created_by' => $admin->id,
        ]);

        OrderItem::query()->create([
            'order_id' => $paidOrder->id,
            'line_type' => OrderItemLineType::ProductPackage,
            'product_id' => $tomato->id,
            'product_package_id' => $pkg500g->id,
            'product_name_snapshot' => 'Country Tomato',
            'package_label_snapshot' => '500 g',
            'unit_quantity_snapshot' => 500,
            'unit_of_measure_snapshot' => UnitOfMeasure::Gram->value,
            'unit_price_paise' => 3500,
            'quantity' => '2.000',
            'line_subtotal_paise' => 7000,
            'net_line_paise' => 7000,
            'admin_adjustment_paise' => 0,
        ]);
        OrderItem::query()->create([
            'order_id' => $paidOrder->id,
            'line_type' => OrderItemLineType::ProductPackage,
            'product_id' => $tomato->id,
            'product_package_id' => $pkg1kg->id,
            'product_name_snapshot' => 'Country Tomato',
            'package_label_snapshot' => '1 kg',
            'unit_quantity_snapshot' => 1,
            'unit_of_measure_snapshot' => UnitOfMeasure::Kilogram->value,
            'unit_price_paise' => 6000,
            'quantity' => '1.000',
            'line_subtotal_paise' => 6000,
            'net_line_paise' => 6000,
            'admin_adjustment_paise' => 0,
        ]);
        OrderItem::query()->create([
            'order_id' => $paidOrder->id,
            'line_type' => OrderItemLineType::WeeklyBasket,
            'weekly_basket_id' => $basket->id,
            'product_name_snapshot' => 'Family Farm Box',
            'package_label_snapshot' => 'Weekly Box',
            'unit_quantity_snapshot' => 1,
            'unit_of_measure_snapshot' => 'basket',
            'unit_price_paise' => 50000,
            'quantity' => '1.000',
            'line_subtotal_paise' => 50000,
            'net_line_paise' => 50000,
            'admin_adjustment_paise' => 0,
            'components_snapshot' => [
                ['product_id' => $tomato->id, 'name' => 'Country Tomato', 'qty' => 2],
            ],
        ]);
        OrderItem::query()->create([
            'order_id' => $paidOrder->id,
            'line_type' => OrderItemLineType::FreeGift,
            'product_id' => $tomato->id,
            'product_name_snapshot' => 'Free Coriander Gift',
            'unit_quantity_snapshot' => 1,
            'unit_of_measure_snapshot' => UnitOfMeasure::Bunch->value,
            'unit_price_paise' => 0,
            'quantity' => '1.000',
            'line_subtotal_paise' => 99900,
            'net_line_paise' => 99900,
            'admin_adjustment_paise' => 0,
        ]);

        // 2. Unpaid order + 3. Sandbox-only paid order (both must be excluded from sales_sources and top_products!)
        $unpaidOrder = Order::query()->create([
            'order_code' => 'NB-CORR-02',
            'customer_profile_id' => $profile->id,
            'customer_address_id' => $addr->id,
            'service_area_id' => $sa->id,
            'delivery_address_snapshot' => ['recipient_name' => $custUser->name, 'address_line_1' => '100 Ft Rd', 'city' => 'Bengaluru', 'pincode' => '560011'],
            'order_status' => OrderStatus::PendingPayment,
            'payment_status' => OrderPaymentStatus::Unpaid,
            'subtotal_paise' => 88000,
            'payable_amount_paise' => 88000,
            'source_channel' => 'admin',
            'placed_at' => $now,
        ]);
        OrderItem::query()->create([
            'order_id' => $unpaidOrder->id,
            'line_type' => OrderItemLineType::ProductPackage,
            'product_id' => $tomato->id,
            'product_package_id' => $pkg1kg->id,
            'product_name_snapshot' => 'Unpaid Onion',
            'package_label_snapshot' => '1 kg',
            'unit_quantity_snapshot' => 1,
            'unit_of_measure_snapshot' => UnitOfMeasure::Kilogram->value,
            'unit_price_paise' => 88000,
            'quantity' => '1.000',
            'line_subtotal_paise' => 88000,
            'net_line_paise' => 88000,
            'admin_adjustment_paise' => 0,
        ]);

        $sandboxOrder = Order::query()->create([
            'order_code' => 'NB-CORR-03',
            'customer_profile_id' => $profile->id,
            'customer_address_id' => $addr->id,
            'service_area_id' => $sa->id,
            'delivery_address_snapshot' => ['recipient_name' => $custUser->name, 'address_line_1' => '100 Ft Rd', 'city' => 'Bengaluru', 'pincode' => '560011'],
            'order_status' => OrderStatus::Confirmed,
            'payment_status' => OrderPaymentStatus::Paid,
            'subtotal_paise' => 77000,
            'payable_amount_paise' => 77000,
            'source_channel' => 'admin',
            'placed_at' => $now,
        ]);
        OrderPayment::query()->create([
            'payment_reference' => 'PAY-CORR-SB',
            'order_id' => $sandboxOrder->id,
            'payment_method' => OrderPaymentMethod::Upi,
            'gateway' => 'sandbox',
            'is_sandbox' => true,
            'status' => OrderPaymentRecordStatus::Paid,
            'expected_amount_paise' => 77000,
            'captured_amount_paise' => 77000,
            'paid_at' => $now,
            'idempotency_key' => 'corr-sb',
            'payload_hash' => hash('sha256', 'corr-sb'),
            'created_by' => $admin->id,
        ]);

        // Mutate product & package prices after order placement to verify historical snapshot immutability
        $pkg1kg->update(['actual_price_paise' => 110000, 'selling_price_paise' => 99900]);
        $tomato->update(['actual_price_paise' => 110000, 'selling_price_paise' => 99900, 'name' => 'Renamed Tomato']);

        $metrics = app(AdminDashboardMetricsService::class)->snapshot($admin, 'today', '2026-27', 'hourly');

        // Sales sources: only storefront ₹595.00 (59500 paise); admin unpaid & sandbox excluded
        $sources = collect($metrics['sales_sources'])->keyBy('key');
        $this->assertSame(1, $sources['storefront']['orders']);
        $this->assertSame(59500, $sources['storefront']['revenue_paise']);
        $this->assertSame(0, $sources['admin']['orders']);
        $this->assertSame(0, $sources['admin']['revenue_paise']);

        // Top products: Family Farm Box (₹500.00), Country Tomato 500 g (₹70.00), Country Tomato 1 kg (₹60.00)
        // Free gift & unpaid order excluded; incompatible 500g vs 1kg not combined; snapshot prices & names preserved
        $top = $metrics['top_products'];
        $this->assertCount(3, $top);
        $this->assertSame('Family Farm Box', $top[0]['name']);
        $this->assertSame('₹500.00', $top[0]['val']);
        $this->assertSame('Country Tomato', $top[1]['name']);
        $this->assertSame('500 g', $top[1]['origin']);
        $this->assertSame('2 g', $top[1]['vol']);
        $this->assertSame('₹70.00', $top[1]['val']);
        $this->assertSame('Country Tomato', $top[2]['name']);
        $this->assertSame('1 kg', $top[2]['origin']);
        $this->assertSame('1 kg', $top[2]['vol']);
        $this->assertSame('₹60.00', $top[2]['val']);
    }

    public function test_all_nine_roles_financial_dashboard_visibility_and_redaction(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole(AdminRole::SuperAdmin->value);

        $custUser = User::factory()->create();
        $profile = CustomerProfile::query()->create([
            'user_id' => $custUser->id,
            'customer_code' => 'CUST-AUTH-1',
            'full_name' => $custUser->name,
            'mobile_number' => '9876500333',
            'email' => $custUser->email,
            'account_status' => 'active',
            'customer_type' => CustomerType::cases()[0],
        ]);
        $city = City::query()->create(['name' => 'Bengaluru', 'state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::query()->create(['city_id' => $city->id, 'name' => 'Auth Area', 'is_active' => true]);
        $sa = ServiceArea::query()->create(['area_id' => $area->id, 'pincode' => '560022', 'delivery_charge_paise' => 0, 'is_active' => true]);
        $addr = CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'address_type' => 'home',
            'recipient_name' => $custUser->name,
            'recipient_mobile' => '9876500333',
            'address_line_1' => '100 Ft Rd',
            'city' => 'Bengaluru',
            'state' => 'Karnataka',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $sa->id,
            'pincode' => '560022',
            'is_default' => true,
        ]);

        $now = Carbon::parse('2026-12-16 11:00:00', AdminDashboardMetricsService::TIMEZONE);
        $order = Order::query()->create([
            'order_code' => 'NB-AUTH-99',
            'customer_profile_id' => $profile->id,
            'customer_address_id' => $addr->id,
            'service_area_id' => $sa->id,
            'delivery_address_snapshot' => ['recipient_name' => $custUser->name, 'address_line_1' => '100 Ft Rd', 'city' => 'Bengaluru', 'pincode' => '560022'],
            'order_status' => OrderStatus::Confirmed,
            'payment_status' => OrderPaymentStatus::Paid,
            'subtotal_paise' => 456700,
            'payable_amount_paise' => 456700,
            'source_channel' => 'storefront',
            'placed_at' => $now,
        ]);
        OrderPayment::query()->create([
            'payment_reference' => 'PAY-AUTH-99',
            'order_id' => $order->id,
            'payment_method' => OrderPaymentMethod::Upi,
            'gateway' => 'razorpay',
            'is_sandbox' => false,
            'status' => OrderPaymentRecordStatus::Paid,
            'expected_amount_paise' => 456700,
            'captured_amount_paise' => 456700,
            'paid_at' => $now,
            'idempotency_key' => 'auth-99',
            'payload_hash' => hash('sha256', 'auth-99'),
            'created_by' => $superAdmin->id,
        ]);

        $authorizedRoles = [
            AdminRole::SuperAdmin->value,
            AdminRole::Admin->value,
            AdminRole::AccountsStaff->value,
        ];

        $unauthorizedRoles = [
            AdminRole::OrderManager->value,
            AdminRole::SupportStaff->value,
            AdminRole::PackingStaff->value,
            AdminRole::DeliveryManager->value,
            AdminRole::LocalStoreManager->value,
            AdminRole::DeliveryPartner->value,
        ];

        $this->assertCount(9, AdminRole::cases());
        $this->assertEqualsCanonicalizing(
            AdminRole::values(),
            array_merge($authorizedRoles, $unauthorizedRoles),
        );

        foreach ($authorizedRoles as $roleName) {
            $actor = User::factory()->create();
            $actor->assignRole($roleName);

            $snapshot = app(AdminDashboardMetricsService::class)->snapshot($actor, 'today', '2026-27', 'hourly');
            $this->assertTrue($snapshot['can_view_financial'], "Role {$roleName} should have financial access.");
            $this->assertSame(456700, $snapshot['revenue_paise']);
            $this->assertNotEmpty($snapshot['sales_sources']);

            Livewire::actingAs($actor)
                ->test(Dashboard::class)
                ->assertSee('₹4,567.00')
                ->assertSee('Sales Sources')
                ->assertSee("Today's Revenue");
        }

        foreach ($unauthorizedRoles as $roleName) {
            $actor = User::factory()->create();
            $actor->assignRole($roleName);

            $snapshot = app(AdminDashboardMetricsService::class)->snapshot($actor, 'today', '2026-27', 'hourly');
            $this->assertFalse($snapshot['can_view_financial'], "Role {$roleName} must NOT have financial access.");
            $this->assertNull($snapshot['revenue_paise']);
            $this->assertNull($snapshot['monthly_revenue_paise']);
            $this->assertNull($snapshot['fy_revenue_paise']);
            $this->assertSame([], $snapshot['chart']['revenue']);
            $this->assertSame([], $snapshot['sales_sources']);

            $component = Livewire::actingAs($actor)
                ->test(Dashboard::class)
                ->assertSee("Today's Orders")
                ->assertDontSee('₹4,567.00')
                ->assertDontSee('4,567.00')
                ->assertDontSee('Sales Sources')
                ->assertDontSee("Today's Revenue")
                ->assertDontSee('Monthly Revenue')
                ->assertSee('Order Volume Overview')
                ->call('toggleDemoPreview')
                ->assertSet('showDemoPreview', false)
                ->set('showDemoPreview', true)
                ->assertSet('showDemoPreview', false)
                ->set('dateRange', '7d')
                ->assertSee('Period Orders')
                ->assertDontSee('4,567.00')
                ->assertDontSee('₹1,48,650');
        }
    }
}
