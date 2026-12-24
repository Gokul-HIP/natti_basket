<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderReservationStatus;
use App\Enums\OrderStatus;
use App\Enums\StorePartnerAssignmentMode;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Deliveries\Index as DeliveriesIndex;
use App\Livewire\Admin\Orders\Index as OrdersIndex;
use App\Livewire\Admin\Orders\Show as OrdersShow;
use App\Livewire\Admin\PartnerWorkspace\DeliveryShow;
use App\Livewire\Admin\Payments\Index as PaymentsIndex;
use App\Livewire\Admin\Refunds\Index as RefundsIndex;
use App\Livewire\Admin\Settings\Index as SettingsIndex;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\Order;
use App\Models\OrderAssignmentHistory;
use App\Models\OrderRefund;
use App\Models\Product;
use App\Models\ServiceArea;
use App\Models\User;
use App\Services\DeliveryPartnerService;
use App\Services\LocalStoreService;
use App\Services\OrderDeliveryService;
use App\Services\OrderFulfillmentService;
use App\Services\OrderPaymentService;
use App\Services\OrderRefundService;
use App\Services\OrderService;
use App\Services\SystemSettingService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use Tests\TestCase;

class Phase8SettingsAndMaintenanceTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private User $admin;

    private User $accountsStaff;

    private ServiceArea $serviceArea;

    private CustomerProfile $customer;

    private CustomerAddress $address;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->superAdmin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->superAdmin->assignRole(AdminRole::SuperAdmin->value);

        $this->admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->admin->assignRole(AdminRole::Admin->value);

        $this->accountsStaff = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->accountsStaff->assignRole(AdminRole::AccountsStaff->value);

        $city = City::create(['name' => 'SettingsCity', 'state' => 'KA', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::create(['city_id' => $city->id, 'name' => 'SettingsArea', 'is_active' => true]);
        $this->serviceArea = ServiceArea::create([
            'city_id' => $city->id,
            'area_id' => $area->id,
            'name' => 'SettingsZone',
            'pincode' => '560001',
            'is_active' => true,
            'is_serviceable' => true,
        ]);

        $custUser = User::factory()->create(['account_status' => AccountStatus::Active]);
        $custUser->assignRole(CustomerRole::Customer->value);
        $this->customer = CustomerProfile::create(['user_id' => $custUser->id, 'customer_code' => 'CUST-SET-1']);
        $this->address = CustomerAddress::create([
            'customer_profile_id' => $this->customer->id,
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $this->serviceArea->id,
            'city' => $city->name,
            'area' => $area->name,
            'label' => 'Home',
            'recipient_name' => 'Suresh',
            'recipient_mobile' => '9900112233',
            'address_line_1' => 'MG Road',
            'pincode' => '560001',
            'is_default' => true,
        ]);

        $cat = Category::create(['name' => 'Groceries', 'slug' => 'groceries', 'is_active' => true]);
        $this->product = Product::create([
            'category_id' => $cat->id,
            'name' => 'Organic Ghee',
            'slug' => 'organic-ghee',
            'sku' => 'NB-GHEE-1',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => 70000,
            'selling_price_paise' => 60000,
            'is_active' => true,
        ]);
    }

    public function test_configurable_minimum_order_value_option_a_and_historical_order_preservation(): void
    {
        $settings = app(SystemSettingService::class);
        $orderService = app(OrderService::class);

        // Default is ₹1,000.00 (100000 paise)
        $this->assertSame(100000, $settings->minimumOrderValuePaise());

        // Create historical order at ₹1,200 (2 x ₹600)
        $historicalOrder = $orderService->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
            'delivery_charge_paise' => 5000,
        ]);
        $this->assertSame(125000, $historicalOrder->payable_amount_paise);

        // Non-admin cannot access Settings
        $this->actingAs($this->accountsStaff)->get(route('admin.settings.index'))->assertForbidden();

        // Admin updates Minimum Order Value to ₹1,500.00 via Livewire Settings page
        Livewire::actingAs($this->admin)
            ->test(SettingsIndex::class)
            ->set('minimumOrderValueRupees', '1500.00')
            ->call('saveMinimumOrderValue')
            ->assertHasNoErrors();

        $this->assertSame(150000, $settings->minimumOrderValuePaise());

        // Historical order remains untouched
        $this->assertSame(125000, $historicalOrder->fresh()->payable_amount_paise);

        // New order with ₹1,200 product + ₹400 delivery (total ₹1,600, but product subtotal < ₹1,500) -> rejected
        try {
            $orderService->createManualOrder($this->admin, [
                'customer_profile_id' => $this->customer->id,
                'customer_address_id' => $this->address->id,
                'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
                'delivery_charge_paise' => 40000,
            ]);
            $this->fail('Expected ValidationException when product subtotal is below configurable minimum.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items', $e->errors());
        }

        // Option A: ₹1,800 product - ₹400 discount = ₹1,400 (< ₹1,500) -> rejected
        try {
            $orderService->createManualOrder($this->admin, [
                'customer_profile_id' => $this->customer->id,
                'customer_address_id' => $this->address->id,
                'items' => [['product_id' => $this->product->id, 'quantity' => '3']],
                'discount_paise' => 40000,
            ]);
            $this->fail('Expected ValidationException under Option A after-discount calculation.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items', $e->errors());
        }

        // ₹1,800 product - ₹200 discount = ₹1,600 (>= ₹1,500) -> succeeds
        $validOrder = $orderService->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => '3']],
            'discount_paise' => 20000,
        ]);
        $this->assertSame(160000, $validOrder->payable_amount_paise);
    }

    public function test_maintenance_mode_allows_admin_and_super_admin_and_blocks_other_roles(): void
    {
        $storeManager = User::factory()->create(['account_status' => AccountStatus::Active]);
        $storeManager->assignRole(AdminRole::LocalStoreManager->value);

        $partnerUser = User::factory()->create(['account_status' => AccountStatus::Active]);
        $partnerUser->assignRole(AdminRole::DeliveryPartner->value);

        // Admin enables maintenance mode via UI
        Livewire::actingAs($this->admin)
            ->test(SettingsIndex::class)
            ->set('maintenanceEnabled', true)
            ->set('maintenanceMessage', 'Upgrading Naatibasket servers.')
            ->call('saveMaintenanceMode')
            ->assertHasNoErrors();

        // Super Admin and Admin retain full access
        $this->actingAs($this->superAdmin)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.settings.index'))->assertOk();

        // Other roles see 503 maintenance page on normal routes and 503 JSON on Livewire/JSON requests
        $this->actingAs($storeManager)
            ->get(route('admin.dashboard'))
            ->assertStatus(503)
            ->assertSee('Upgrading '.brand()->name().' servers.');

        $this->actingAs($partnerUser)
            ->get(route('admin.partner.dashboard'))
            ->assertStatus(503)
            ->assertSee('Upgrading '.brand()->name().' servers.');

        $updateUri = app(HandleRequests::class)->getUpdateUri();

        $this->actingAs($storeManager)
            ->withHeaders(['X-Livewire' => 'true'])
            ->post($updateUri, [])
            ->assertStatus(503)
            ->assertJson(['maintenance' => true]);

        // Admin disables maintenance mode from UI -> access restored
        Livewire::actingAs($this->admin)
            ->test(SettingsIndex::class)
            ->set('maintenanceEnabled', false)
            ->set('maintenanceMessage', 'Upgrading Naatibasket servers.')
            ->call('saveMaintenanceMode')
            ->assertHasNoErrors();

        $this->actingAs($storeManager)->get(route('admin.dashboard'))->assertOk();
    }

    public function test_maintenance_mode_scopes_and_end_time_work_independently(): void
    {
        $storeManager = User::factory()->create(['account_status' => AccountStatus::Active]);
        $storeManager->assignRole(AdminRole::LocalStoreManager->value);

        // Enabling without any target scope fails validation
        Livewire::actingAs($this->admin)
            ->test(SettingsIndex::class)
            ->set('maintenanceEnabled', true)
            ->set('maintenanceScopeAdminDashboard', false)
            ->set('maintenanceScopeStorefront', false)
            ->set('maintenanceMessage', 'Scheduled maintenance.')
            ->call('saveMaintenanceMode')
            ->assertHasErrors(['maintenanceScopeAdminDashboard']);

        $futureEnd = now('Asia/Kolkata')->addHours(2);
        $expectedLabel = $futureEnd->isToday()
            ? $futureEnd->format('g:i A')
            : $futureEnd->format('j M, g:i A');

        // 1. Admin dashboard only (storefront stays open)
        Livewire::actingAs($this->admin)
            ->test(SettingsIndex::class)
            ->set('maintenanceEnabled', true)
            ->set('maintenanceScopeAdminDashboard', true)
            ->set('maintenanceScopeStorefront', false)
            ->set('maintenanceEndTime', $futureEnd->format('Y-m-d\TH:i'))
            ->set('maintenanceMessage', 'Admin maintenance only.')
            ->call('saveMaintenanceMode')
            ->assertHasNoErrors();

        $this->actingAs($storeManager)->get(route('admin.dashboard'))->assertStatus(503);
        $this->get('/')->assertOk();

        // 2. Storefront only (other admin dashboard roles stay open, storefront sees animated page + end time)
        Livewire::actingAs($this->admin)
            ->test(SettingsIndex::class)
            ->set('maintenanceEnabled', true)
            ->set('maintenanceScopeAdminDashboard', false)
            ->set('maintenanceScopeStorefront', true)
            ->set('maintenanceEndTime', $futureEnd->format('Y-m-d\TH:i'))
            ->set('maintenanceMessage', 'Storefront restocking.')
            ->call('saveMaintenanceMode')
            ->assertHasNoErrors();

        $this->actingAs($storeManager)->get(route('admin.dashboard'))->assertOk();
        $this->get('/')
            ->assertStatus(503)
            ->assertSee("We're restocking the shelves", false)
            ->assertSee('Storefront restocking.')
            ->assertSee('Expected back by '.$expectedLabel);

        // 3. Both scopes enabled
        Livewire::actingAs($this->admin)
            ->test(SettingsIndex::class)
            ->set('maintenanceEnabled', true)
            ->set('maintenanceScopeAdminDashboard', true)
            ->set('maintenanceScopeStorefront', true)
            ->set('maintenanceEndTime', '')
            ->set('maintenanceMessage', 'Full platform maintenance.')
            ->call('saveMaintenanceMode')
            ->assertHasNoErrors();

        $this->actingAs($storeManager)->get(route('admin.dashboard'))->assertStatus(503);
        $this->get('/')->assertStatus(503);
        $this->actingAs($this->superAdmin)->get(route('admin.dashboard'))->assertOk();
    }

    public function test_maintenance_mode_ends_automatically_at_configured_end_time(): void
    {
        $storeManager = User::factory()->create(['account_status' => AccountStatus::Active]);
        $storeManager->assignRole(AdminRole::LocalStoreManager->value);

        // Past end time is rejected when enabling maintenance mode
        Livewire::actingAs($this->admin)
            ->test(SettingsIndex::class)
            ->set('maintenanceEnabled', true)
            ->set('maintenanceScopeAdminDashboard', true)
            ->set('maintenanceScopeStorefront', true)
            ->set('maintenanceEndTime', now('Asia/Kolkata')->subMinutes(5)->format('Y-m-d\TH:i'))
            ->set('maintenanceMessage', 'Scheduled maintenance.')
            ->call('saveMaintenanceMode')
            ->assertHasErrors(['maintenanceEndTime']);

        // Future end time enables maintenance and auto-ends once time passes
        $endTime = now('Asia/Kolkata')->addMinutes(10);

        Livewire::actingAs($this->admin)
            ->test(SettingsIndex::class)
            ->set('maintenanceEnabled', true)
            ->set('maintenanceScopeAdminDashboard', true)
            ->set('maintenanceScopeStorefront', true)
            ->set('maintenanceEndTime', $endTime->format('Y-m-d\TH:i'))
            ->set('maintenanceMessage', 'Timed maintenance.')
            ->call('saveMaintenanceMode')
            ->assertHasNoErrors();

        auth()->logout();
        $this->get('/')->assertStatus(503);
        $this->actingAs($storeManager)->get(route('admin.dashboard'))->assertStatus(503);

        // Travel past the configured end time -> maintenance automatically ends
        $this->travel(11)->minutes();

        $this->assertFalse(app(SystemSettingService::class)->isMaintenanceEnabled());
        auth()->logout();
        $this->get('/')->assertOk();
        $this->actingAs($storeManager)->get(route('admin.dashboard'))->assertOk();
    }

    public function test_delivery_partner_opens_assigned_order_via_partner_workspace_and_cannot_access_others(): void
    {
        $store = app(LocalStoreService::class)->create($this->admin, [
            'name' => 'Partner Scope Store',
            'contact_person' => 'Mgr',
            'mobile_number' => '9876500100',
            'address' => '10 Main Rd',
            'city_id' => $this->serviceArea->area->city_id,
            'area_id' => $this->serviceArea->area_id,
            'is_active' => true,
            'auto_assign_enabled' => true,
        ], [$this->serviceArea->id]);

        $partnerSvc = app(DeliveryPartnerService::class);
        $partnerA = $partnerSvc->create($this->admin, [
            'name' => 'Partner Alpha',
            'email' => 'pa@example.test',
            'mobile_number' => '9876500101',
            'password' => 'Secret123!',
            'vehicle_type' => 'scooter',
            'vehicle_registration_number' => 'KA01PA1111',
            'is_active' => true,
            'availability_status' => 'available',
        ], [$this->serviceArea->id], $store->id);

        $partnerB = $partnerSvc->create($this->admin, [
            'name' => 'Partner Beta',
            'email' => 'pb@example.test',
            'mobile_number' => '9876500102',
            'password' => 'Secret123!',
            'vehicle_type' => 'scooter',
            'vehicle_registration_number' => 'KA01PB2222',
            'is_active' => true,
            'availability_status' => 'available',
        ], [$this->serviceArea->id], $store->id);

        $order = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'assigned_store_id' => $store->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
        ]);
        app(OrderDeliveryService::class)->assignPartner($this->admin, $order, $partnerA);

        // Deliveries list shows Open Order pointing to partner workspace for Partner A
        Livewire::actingAs($partnerA->user)
            ->test(DeliveriesIndex::class)
            ->assertSee($order->order_code)
            ->assertSee(route('admin.partner.deliveries.show', $order->id));

        // Assigned partner can open via Partner Workspace
        $this->actingAs($partnerA->user)
            ->get(route('admin.partner.deliveries.show', $order->id))
            ->assertOk()
            ->assertSee($order->order_code);

        // Partner A still cannot access Admin Order detail route (no orders.view)
        $this->actingAs($partnerA->user)
            ->get(route('admin.orders.show', $order))
            ->assertForbidden();

        // Unassigned Partner B gets 403 on URL and Livewire mount
        $this->actingAs($partnerB->user)
            ->get(route('admin.partner.deliveries.show', $order->id))
            ->assertForbidden();

        Livewire::actingAs($partnerB->user)
            ->test(DeliveryShow::class, ['delivery' => (string) $order->id])
            ->assertForbidden();

        // Admin retains access
        $this->actingAs($this->admin)
            ->get(route('admin.orders.show', $order))
            ->assertOk();
    }

    public function test_separate_auto_assign_store_and_partner_and_reservation_failure_refund_terminal_state(): void
    {
        $store = app(LocalStoreService::class)->create($this->admin, [
            'name' => 'Auto Store',
            'contact_person' => 'Auto Mgr',
            'mobile_number' => '9876500200',
            'address' => '20 Auto Rd',
            'city_id' => $this->serviceArea->area->city_id,
            'area_id' => $this->serviceArea->area_id,
            'is_active' => true,
            'auto_assign_enabled' => true,
            'partner_assignment_mode' => StorePartnerAssignmentMode::Automatic->value,
        ], [$this->serviceArea->id]);

        $partner = app(DeliveryPartnerService::class)->create($this->admin, [
            'name' => 'Auto Partner',
            'email' => 'autop@example.test',
            'mobile_number' => '9876500201',
            'password' => 'Secret123!',
            'vehicle_type' => 'scooter',
            'vehicle_registration_number' => 'KA01AP3333',
            'is_active' => true,
            'availability_status' => 'available',
        ], [$this->serviceArea->id], $store->id);

        // Zero stock so reservation fails after payment
        $order = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
        ]);

        // Assign Store & Partner via fulfillment/delivery services before payment
        app(OrderFulfillmentService::class)->assignStore($this->admin, $order, $store, 'Manual store assignment');
        app(OrderDeliveryService::class)->assignPartner($this->admin, $order->fresh(), $partner, 'Manual partner assignment');

        $this->assertSame(1, OrderAssignmentHistory::where('order_id', $order->id)->where('assignment_type', 'partner')->count());

        // Payment succeeds -> reservation fails -> pending refund created (existing partner not duplicated)
        app(OrderPaymentService::class)->processPayment($this->admin, $order->fresh(), OrderPaymentMethod::Upi, 'res-fail-pay-1');
        $refund = OrderRefund::where('order_id', $order->id)->firstOrFail();

        // AccountsStaff processes full refund -> order & delivery become cancelled, partner cleared, history preserved
        app(OrderRefundService::class)->approveAndProcessRefund($this->accountsStaff, $refund);
        $finalOrder = $order->fresh();

        $this->assertSame(OrderPaymentStatus::Refunded, $finalOrder->payment_status);
        $this->assertSame(OrderStatus::Cancelled, $finalOrder->order_status);
        $this->assertSame(OrderDeliveryStatus::Cancelled, $finalOrder->delivery_status);
        $this->assertSame(OrderReservationStatus::Unreserved, $finalOrder->reservation_status);
        $this->assertNull($finalOrder->assigned_delivery_partner_id);
        $this->assertSame(2, OrderAssignmentHistory::where('order_id', $order->id)->where('assignment_type', 'partner')->count());

        // Clicking Process Sandbox Payment again on refunded order is blocked cleanly (no 1062 exception)
        try {
            app(OrderPaymentService::class)->processPayment($this->admin, $finalOrder, OrderPaymentMethod::Upi, 'res-fail-pay-2');
            $this->fail('Expected ValidationException when retrying payment on refunded order.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('payment', $e->errors());
        }

        // Fulfillment is blocked on refunded terminal order
        try {
            app(OrderFulfillmentService::class)->confirmOrder($this->admin, $finalOrder);
            $this->fail('Expected ValidationException when confirming refunded order.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('order', $e->errors());
        }
    }

    public function test_order_detail_immediately_updates_partner_and_orders_list_shows_both_auto_assign_buttons(): void
    {
        $store = app(LocalStoreService::class)->create($this->admin, [
            'name' => 'Immediate UI Store',
            'contact_person' => 'UI Mgr',
            'mobile_number' => '9876500300',
            'address' => '30 UI Rd',
            'city_id' => $this->serviceArea->area->city_id,
            'area_id' => $this->serviceArea->area_id,
            'is_active' => true,
            'auto_assign_enabled' => true,
            'partner_assignment_mode' => StorePartnerAssignmentMode::Automatic->value,
        ], [$this->serviceArea->id]);

        $partnerSvc = app(DeliveryPartnerService::class);
        $partner1 = $partnerSvc->create($this->admin, [
            'name' => 'Immediate Partner One',
            'email' => 'imm1@example.test',
            'mobile_number' => '9876500301',
            'password' => 'Secret123!',
            'vehicle_type' => 'scooter',
            'vehicle_registration_number' => 'KA01IM1111',
            'is_active' => true,
            'availability_status' => 'available',
        ], [$this->serviceArea->id], $store->id);

        $partner2 = $partnerSvc->create($this->admin, [
            'name' => 'Manual Partner Two',
            'email' => 'imm2@example.test',
            'mobile_number' => '9876500302',
            'password' => 'Secret123!',
            'vehicle_type' => 'scooter',
            'vehicle_registration_number' => 'KA01IM2222',
            'is_active' => true,
            'availability_status' => 'available',
        ], [$this->serviceArea->id], $store->id);

        $order = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'assigned_store_id' => $store->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
        ]);

        // Orders list shows global Automatic Order Assignment card + Manage, and NO per-row auto-assign buttons
        Livewire::actingAs($this->admin)
            ->test(OrdersIndex::class)
            ->assertSee('Automatic Order Assignment')
            ->assertSee('Automatically Assign Store')
            ->assertSee('Automatically Assign Independent Delivery Partner')
            ->assertSee('Manage')
            ->assertDontSee('wire:click="autoAssignStore', false)
            ->assertDontSee('wire:click="autoAssignPartner', false);

        // Order Detail: Auto-Assign Partner immediately updates selectedPartnerId and displayed partner name
        Livewire::actingAs($this->admin)
            ->test(OrdersShow::class, ['order' => $order])
            ->call('assignPartner', true)
            ->assertSet('selectedPartnerId', (string) $partner1->id)
            ->assertSee('Immediate Partner One')
            ->set('selectedPartnerId', (string) $partner2->id)
            ->call('assignPartner', false)
            ->assertSet('selectedPartnerId', (string) $partner2->id)
            ->assertSee('Manual Partner Two');

        // Payments & Refunds pages render operational actions properly
        app(OrderPaymentService::class)->processPayment($this->admin, $order->fresh(), OrderPaymentMethod::Upi, 'ui-list-pay-1');
        Livewire::actingAs($this->accountsStaff)
            ->test(PaymentsIndex::class)
            ->assertSee('View Details')
            ->assertSee('View Order');
        Livewire::actingAs($this->accountsStaff)
            ->test(RefundsIndex::class)
            ->assertSee('Refunds');
    }
}
