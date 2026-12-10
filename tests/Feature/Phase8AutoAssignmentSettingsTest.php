<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\InventoryMovementType;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderReservationStatus;
use App\Enums\OrderStatus;
use App\Enums\StorePartnerAssignmentMode;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Deliveries\Index as DeliveriesIndex;
use App\Livewire\Admin\Orders\Create as OrdersCreate;
use App\Livewire\Admin\Orders\Index as OrdersIndex;
use App\Livewire\Admin\Orders\Show as OrdersShow;
use App\Livewire\Admin\Settings\DeliveryRefundPolicies;
use App\Livewire\Admin\Settings\Index as SettingsIndex;
use App\Models\AdminAuditLog;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\DeliveryFailureRefundPolicy;
use App\Models\DeliveryPartner;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\OrderAssignmentHistory;
use App\Models\Product;
use App\Models\ServiceArea;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\DeliveryPartnerService;
use App\Services\InventoryService;
use App\Services\LocalStoreService;
use App\Services\OrderPaymentService;
use App\Services\OrderService;
use App\Services\SystemSettingService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class Phase8AutoAssignmentSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $orderManager;

    private ServiceArea $serviceArea;

    private CustomerProfile $customer;

    private CustomerAddress $address;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->admin->assignRole(AdminRole::Admin->value);

        $this->orderManager = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->orderManager->assignRole(AdminRole::OrderManager->value);

        $city = City::create(['name' => 'AutoCity', 'state' => 'KA', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::create(['city_id' => $city->id, 'name' => 'AutoArea', 'is_active' => true]);
        $this->serviceArea = ServiceArea::create([
            'city_id' => $city->id,
            'area_id' => $area->id,
            'name' => 'AutoZone',
            'pincode' => '560002',
            'is_active' => true,
            'is_serviceable' => true,
        ]);

        $custUser = User::factory()->create(['account_status' => AccountStatus::Active]);
        $custUser->assignRole(CustomerRole::Customer->value);
        $this->customer = CustomerProfile::create(['user_id' => $custUser->id, 'customer_code' => 'CUST-AUTO-1']);
        $this->address = CustomerAddress::create([
            'customer_profile_id' => $this->customer->id,
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $this->serviceArea->id,
            'city' => $city->name,
            'area' => $area->name,
            'label' => 'Home',
            'recipient_name' => 'Kiran',
            'recipient_mobile' => '9900112244',
            'address_line_1' => '100 Feet Road',
            'pincode' => '560002',
            'is_default' => true,
        ]);

        $cat = Category::create(['name' => 'Staples', 'slug' => 'staples', 'is_active' => true]);
        $this->product = Product::create([
            'category_id' => $cat->id,
            'name' => 'Sona Masoori Rice',
            'slug' => 'sona-masoori-rice',
            'sku' => 'NB-RICE-1',
            'unit_quantity' => 5,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => 65000,
            'selling_price_paise' => 60000,
            'is_active' => true,
        ]);
    }

    public function test_global_auto_assign_settings_default_to_false_and_require_settings_update_permission(): void
    {
        $settings = app(SystemSettingService::class);

        $this->assertFalse($settings->isAutoAssignStoreEnabled());
        $this->assertFalse($settings->isAutoAssignDeliveryPartnerEnabled());

        // Unauthorized user (OrderManager lacks settings.update) receives 403
        try {
            $settings->updateAutoAssignStore($this->orderManager, true);
            $this->fail('Expected 403 HttpException for unauthorized auto-assign store toggle.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        Livewire::actingAs($this->orderManager)
            ->test(OrdersIndex::class)
            ->call('toggleAutoAssignStore')
            ->assertForbidden();

        // Authorized Admin can toggle each switch with server-side & UI mutual exclusion
        $component = Livewire::actingAs($this->admin)
            ->test(OrdersIndex::class)
            ->assertSee('Automatic Order Assignment')
            ->assertSee('Automatically Assign Store')
            ->assertSee('Automatically Assign Independent Delivery Partner')
            ->assertSee('Disabled')
            ->call('toggleAutoAssignStore');

        $this->assertTrue($settings->isAutoAssignStoreEnabled());
        $this->assertFalse($settings->isAutoAssignDeliveryPartnerEnabled());

        // Enabling Independent Partner mode automatically disables Store mode
        $component->call('toggleAutoAssignDeliveryPartner');
        $this->assertFalse($settings->isAutoAssignStoreEnabled());
        $this->assertTrue($settings->isAutoAssignDeliveryPartnerEnabled());

        $this->assertSame('0', SystemSetting::query()->where('key', SystemSettingService::KEY_AUTO_ASSIGN_STORE_ENABLED)->value('value'));
        $this->assertSame('1', SystemSetting::query()->where('key', SystemSettingService::KEY_AUTO_ASSIGN_DELIVERY_PARTNER_ENABLED)->value('value'));

        // Disabling active mode leaves both disabled (Manual mode)
        $component->call('toggleAutoAssignDeliveryPartner');
        $this->assertFalse($settings->isAutoAssignStoreEnabled());
        $this->assertFalse($settings->isAutoAssignDeliveryPartnerEnabled());

        // Enabling Store mode disables Independent Partner mode
        $settings->updateAutoAssignDeliveryPartner($this->admin, true);
        $settings->updateAutoAssignStore($this->admin, true);
        $this->assertTrue($settings->isAutoAssignStoreEnabled());
        $this->assertFalse($settings->isAutoAssignDeliveryPartnerEnabled());

        $this->assertGreaterThanOrEqual(2, AdminAuditLog::query()->where('action', 'settings.auto_assign_store_updated')->count());
        $this->assertGreaterThanOrEqual(2, AdminAuditLog::query()->where('action', 'settings.auto_assign_delivery_partner_updated')->count());
    }

    public function test_orders_and_deliveries_tables_remove_per_row_auto_assign_buttons(): void
    {
        $store = $this->createStore('Table Store', StorePartnerAssignmentMode::Automatic);
        $this->stockStore($store, 20);

        app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'assigned_store_id' => $store->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
        ]);

        Livewire::actingAs($this->admin)
            ->test(OrdersIndex::class)
            ->assertSee('Automatic Order Assignment')
            ->assertDontSee('wire:click="autoAssignStore', false)
            ->assertDontSee('wire:click="autoAssignPartner', false);

        Livewire::actingAs($this->admin)
            ->test(DeliveriesIndex::class)
            ->assertDontSee('wire:click="autoAssignStore', false)
            ->assertDontSee('wire:click="autoAssignPartner', false);
    }

    public function test_both_toggles_off_leaves_order_unassigned_on_creation_and_payment(): void
    {
        $store = $this->createStore('Off Store', StorePartnerAssignmentMode::Automatic);
        $this->stockStore($store, 20);
        $this->createPartner('Off Linked Partner', 'offlinked@example.test', '9800000001', $store, true);
        $this->createPartner('Off Indep Partner', 'offindep@example.test', '9800000002', null, true);

        $order = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
        ]);

        $this->assertSame(OrderStatus::PendingPayment, $order->order_status);
        $this->assertNull($order->assigned_store_id);
        $this->assertNull($order->assigned_delivery_partner_id);

        app(OrderPaymentService::class)->processPayment($this->admin, $order, OrderPaymentMethod::Upi, 'both-off-1');
        $paid = $order->fresh();

        $this->assertSame(OrderPaymentStatus::Paid, $paid->payment_status);
        $this->assertSame(OrderStatus::Placed, $paid->order_status);
        $this->assertSame(OrderDeliveryStatus::Unassigned, $paid->delivery_status);
        $this->assertNull($paid->assigned_store_id);
        $this->assertNull($paid->assigned_delivery_partner_id);
    }

    public function test_store_on_partner_off_assigns_store_and_reserves_without_assigning_partner(): void
    {
        $store = $this->createStore('Store Only', StorePartnerAssignmentMode::Manual);
        $this->stockStore($store, 20);
        $this->createPartner('Store Only Partner', 'storeonlyp@example.test', '9800000003', $store, true);

        app(SystemSettingService::class)->updateAutoAssignStore($this->admin, true);
        app(SystemSettingService::class)->updateAutoAssignDeliveryPartner($this->admin, false);

        $order = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
        ]);

        // Creation must NOT prematurely assign store
        $this->assertNull($order->assigned_store_id);

        app(OrderPaymentService::class)->processPayment($this->admin, $order, OrderPaymentMethod::Upi, 'store-only-1');
        $paid = $order->fresh();

        $this->assertSame($store->id, $paid->assigned_store_id);
        $this->assertSame('automatic', $paid->store_assignment_mode);
        $this->assertSame(OrderStatus::Confirmed, $paid->order_status);
        $this->assertSame(OrderReservationStatus::Reserved, $paid->reservation_status);
        $this->assertSame(OrderDeliveryStatus::StoreAssigned, $paid->delivery_status);
        $this->assertNull($paid->assigned_delivery_partner_id);
    }

    public function test_store_off_partner_on_assigns_independent_partner_and_never_store_linked_partner(): void
    {
        $store = $this->createStore('Fulfillment Hub', StorePartnerAssignmentMode::Manual);
        $this->stockStore($store, 20);
        // Only a store-linked partner exists first -> must NOT be assigned independently
        $linkedPartner = $this->createPartner('Linked Only Partner', 'linkedonly@example.test', '9800000004', $store, false);

        app(SystemSettingService::class)->updateAutoAssignDeliveryPartner($this->admin, true);

        $orderNoIndep = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
        ]);

        app(OrderPaymentService::class)->processPayment($this->admin, $orderNoIndep, OrderPaymentMethod::Upi, 'no-indep-1');
        $paidNoIndep = $orderNoIndep->fresh();
        $this->assertSame($store->id, $paidNoIndep->assigned_store_id);
        $this->assertNull($paidNoIndep->assigned_delivery_partner_id);
        $this->assertNotSame($linkedPartner->id, $paidNoIndep->assigned_delivery_partner_id);

        // Now add an eligible independent partner (store_id null, auto_assign_enabled true)
        $indepPartner = $this->createPartner('Independent Partner', 'indep@example.test', '9800000005', null, true);

        $orderWithIndep = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
        ]);

        app(OrderPaymentService::class)->processPayment($this->admin, $orderWithIndep, OrderPaymentMethod::Upi, 'with-indep-1');
        $paidWithIndep = $orderWithIndep->fresh();
        $this->assertSame($store->id, $paidWithIndep->assigned_store_id);
        $this->assertSame('automatic', $paidWithIndep->store_assignment_mode);
        $this->assertSame($indepPartner->id, $paidWithIndep->assigned_delivery_partner_id);
        $this->assertSame('automatic', $paidWithIndep->partner_assignment_mode);
        $this->assertSame(OrderStatus::Confirmed, $paidWithIndep->order_status);
        $this->assertSame(OrderDeliveryStatus::PartnerAssigned, $paidWithIndep->delivery_status);
        $this->assertNull($indepPartner->fresh('activeStoreLink')->activeStoreLink);
    }

    public function test_both_toggles_on_respects_store_partner_assignment_mode_and_is_idempotent(): void
    {
        $autoStore = $this->createStore('Auto Partner Store', StorePartnerAssignmentMode::Automatic);
        $this->stockStore($autoStore, 20);
        $autoPartner = $this->createPartner('Store Auto Partner', 'storeautop@example.test', '9800000006', $autoStore, false);

        app(SystemSettingService::class)->updateAutoAssignStore($this->admin, true);

        $order = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
        ]);

        app(OrderPaymentService::class)->processPayment($this->admin, $order, OrderPaymentMethod::Upi, 'both-on-1');
        $paid = $order->fresh();
        $this->assertSame($autoStore->id, $paid->assigned_store_id);
        $this->assertSame($autoPartner->id, $paid->assigned_delivery_partner_id);
        $this->assertSame(OrderStatus::Confirmed, $paid->order_status);
        $this->assertSame(OrderDeliveryStatus::PartnerAssigned, $paid->delivery_status);

        // Idempotent replay with same key does not duplicate assignment history
        app(OrderPaymentService::class)->processPayment($this->admin, $paid->fresh(), OrderPaymentMethod::Upi, 'both-on-1');
        $this->assertSame(1, OrderAssignmentHistory::query()->where('order_id', $order->id)->where('assignment_type', 'store')->count());
        $this->assertSame(1, OrderAssignmentHistory::query()->where('order_id', $order->id)->where('assignment_type', 'partner')->count());

        // Now switch store to Manual partner mode: store auto-assigns, partner does NOT auto-assign
        $autoStore->update(['partner_assignment_mode' => StorePartnerAssignmentMode::Manual]);

        $manualModeOrder = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
        ]);

        app(OrderPaymentService::class)->processPayment($this->admin, $manualModeOrder, OrderPaymentMethod::Upi, 'both-on-manual-store');
        $paidManualMode = $manualModeOrder->fresh();
        $this->assertSame($autoStore->id, $paidManualMode->assigned_store_id);
        $this->assertNull($paidManualMode->assigned_delivery_partner_id);
        $this->assertSame(OrderDeliveryStatus::StoreAssigned, $paidManualMode->delivery_status);

        // Manual assignment on Order Details continues to work regardless of global toggles
        Livewire::actingAs($this->admin)
            ->test(OrdersShow::class, ['order' => $paidManualMode->fresh()])
            ->set('selectedPartnerId', (string) $autoPartner->id)
            ->call('assignPartner', false)
            ->assertSet('selectedPartnerId', (string) $autoPartner->id);

        $this->assertSame($autoPartner->id, $paidManualMode->fresh()->assigned_delivery_partner_id);
    }

    public function test_no_eligible_store_and_existing_assignments_preserved(): void
    {
        app(SystemSettingService::class)->updateAutoAssignStore($this->admin, true);
        app(SystemSettingService::class)->updateAutoAssignDeliveryPartner($this->admin, true);

        // No stores exist at all -> payment succeeds, order remains placed & unassigned
        $noStoreOrder = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
        ]);
        app(OrderPaymentService::class)->processPayment($this->admin, $noStoreOrder, OrderPaymentMethod::Upi, 'no-store-1');
        $paidNoStore = $noStoreOrder->fresh();
        $this->assertSame(OrderStatus::Placed, $paidNoStore->order_status);
        $this->assertNull($paidNoStore->assigned_store_id);
        $this->assertNull($paidNoStore->assigned_delivery_partner_id);

        // Existing manual store & partner are NOT overwritten during payment confirmation
        $manualStore = $this->createStore('Manual Chosen Store', StorePartnerAssignmentMode::Automatic);
        $this->stockStore($manualStore, 20);
        $manualPartner = $this->createPartner('Manual Chosen Partner', 'manualp@example.test', '9800000007', $manualStore, false);
        $otherAutoStore = $this->createStore('Other Auto Store', StorePartnerAssignmentMode::Automatic);
        $this->stockStore($otherAutoStore, 20);

        $preAssignedOrder = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'assigned_store_id' => $manualStore->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
        ]);
        $preAssignedOrder->update([
            'assigned_delivery_partner_id' => $manualPartner->id,
            'partner_assignment_mode' => 'manual',
            'delivery_status' => OrderDeliveryStatus::PartnerAssigned,
        ]);

        app(OrderPaymentService::class)->processPayment($this->admin, $preAssignedOrder->fresh(), OrderPaymentMethod::Upi, 'pre-assigned-1');
        $paidPreAssigned = $preAssignedOrder->fresh();
        $this->assertSame($manualStore->id, $paidPreAssigned->assigned_store_id);
        $this->assertSame($manualPartner->id, $paidPreAssigned->assigned_delivery_partner_id);
        $this->assertSame('manual', $paidPreAssigned->store_assignment_mode);
        $this->assertSame('manual', $paidPreAssigned->partner_assignment_mode);
    }

    public function test_toast_notifications_and_inline_banner_removal_across_admin_workflows(): void
    {
        $store = $this->createStore('Toast Store', StorePartnerAssignmentMode::Automatic);
        $this->stockStore($store, 20);
        $partner = $this->createPartner('Toast Partner', 'toastp@example.test', '9800000008', $store, false);

        // 1. Toggling auto-assignment dispatches naati-toast and renders no inline status banner
        Livewire::actingAs($this->admin)
            ->test(OrdersIndex::class)
            ->call('toggleAutoAssignStore')
            ->assertDispatched('naati-toast', type: 'success', title: 'Auto-Assignment Updated')
            ->assertDontSee('Automatic store assignment enabled for future eligible orders.');

        Livewire::actingAs($this->admin)
            ->test(OrdersIndex::class)
            ->call('toggleAutoAssignDeliveryPartner')
            ->assertDispatched('naati-toast', type: 'success', title: 'Auto-Assignment Updated')
            ->assertDontSee('Automatic delivery partner assignment enabled for future eligible orders.');

        // 2. Manual order creation flashes naati_toast (not status) and keeps field validation errors on invalid submit
        Livewire::actingAs($this->admin)
            ->test(OrdersCreate::class)
            ->set('customerProfileId', $this->customer->id)
            ->set('customerAddressId', $this->address->id)
            ->set('items', [['product_id' => $this->product->id, 'quantity' => '2']])
            ->call('submit')
            ->assertSessionHas('naati_toast')
            ->assertSessionMissing('status');

        $order = Order::query()->where('customer_profile_id', $this->customer->id)->latest('id')->firstOrFail();

        // 3. Order Details actions dispatch naati-toast on success and error toast + field errors on failure
        Livewire::actingAs($this->admin)
            ->test(OrdersShow::class, ['order' => $order])
            ->set('selectedStoreId', (string) $store->id)
            ->call('assignStore', false)
            ->assertDispatched('naati-toast', type: 'success', title: 'Store Assigned')
            ->set('selectedPartnerId', (string) $partner->id)
            ->call('assignPartner', false)
            ->assertDispatched('naati-toast', type: 'success', title: 'Partner Assigned')
            ->call('processSandboxPayment')
            ->assertDispatched('naati-toast', type: 'success', title: 'Payment Updated')
            ->set('refundAmountRupees', '999999')
            ->set('refundReason', 'Over-limit check')
            ->call('requestRefund')
            ->assertDispatched('naati-toast', type: 'error', title: 'Action Failed');

        // 4. Settings & Delivery Refund Policies dispatch naati-toast and keep field validation errors
        Livewire::actingAs($this->admin)
            ->test(SettingsIndex::class)
            ->set('minimumOrderValueRupees', '-10')
            ->call('saveMinimumOrderValue')
            ->assertHasErrors(['minimumOrderValueRupees'])
            ->set('minimumOrderValueRupees', '1200')
            ->call('saveMinimumOrderValue')
            ->assertDispatched('naati-toast', type: 'success', title: 'Settings Updated')
            ->set('maintenanceEnabled', true)
            ->call('saveMaintenanceMode')
            ->assertDispatched('naati-toast', type: 'warning', title: 'Maintenance Mode Updated');

        $policy = DeliveryFailureRefundPolicy::query()->first();
        if ($policy !== null) {
            Livewire::actingAs($this->admin)
                ->test(DeliveryRefundPolicies::class)
                ->call('savePolicy', $policy->id)
                ->assertDispatched('naati-toast', type: 'success', title: 'Refund Policy Updated');
        }
    }

    public function test_orders_table_delivery_column_displays_four_cases_and_opens_store_and_partner_modals(): void
    {
        $store = $this->createStore('Indiranagar Fresh Hub', StorePartnerAssignmentMode::Automatic);
        $otherStore = $this->createStore('Koramangala Store', StorePartnerAssignmentMode::Manual);
        $linkedPartner = $this->createPartner('Abhishek', 'abhishek@example.test', '9800000011', $store, false);
        $independentPartner = $this->createPartner('Ramesh Independent', 'ramesh@example.test', '9800000012', null, true);

        $orderService = app(OrderService::class);

        // Case 1: Unassigned (no store, no partner)
        $unassignedOrder = $orderService->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
        ]);

        // Case 2: Store only
        $storeOnlyOrder = $orderService->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'assigned_store_id' => $store->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
        ]);

        // Case 3: Independent partner only
        $indepPartnerOrder = $orderService->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
        ]);
        $indepPartnerOrder->update([
            'assigned_delivery_partner_id' => $independentPartner->id,
            'partner_assignment_mode' => 'manual',
            'delivery_status' => OrderDeliveryStatus::PartnerAssigned,
        ]);

        // Case 4: Store + linked partner
        $storeAndPartnerOrder = $orderService->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'assigned_store_id' => $store->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
        ]);
        $storeAndPartnerOrder->update([
            'assigned_delivery_partner_id' => $linkedPartner->id,
            'partner_assignment_mode' => 'automatic',
            'delivery_status' => OrderDeliveryStatus::PartnerAssigned,
        ]);

        // Verify all 4 display cases and independent store & partner modals
        Livewire::actingAs($this->admin)
            ->test(OrdersIndex::class)
            ->assertSee('Unassigned')
            ->assertSee('Indiranagar Fresh Hub')
            ->assertSee('Ramesh Independent')
            ->assertSee('Abhishek')
            ->assertSee('Partner Assigned')
            ->assertSeeHtml("wire:click=\"inspectStore({$storeOnlyOrder->id})\"")
            ->assertSeeHtml("wire:click=\"inspectPartner({$indepPartnerOrder->id})\"")
            ->assertSeeHtml("wire:click=\"inspectStore({$storeAndPartnerOrder->id})\"")
            ->assertSeeHtml("wire:click=\"inspectPartner({$storeAndPartnerOrder->id})\"")
            ->call('inspectStore', $storeAndPartnerOrder->id)
            ->assertDispatched('open-modal', name: 'order-store-details-modal')
            ->assertSet('inspectedStore.name', 'Indiranagar Fresh Hub')
            ->assertSet('inspectedStore.order.order_code', $storeAndPartnerOrder->order_code)
            ->assertSet('inspectedStore.order.assigned_partner', 'Abhishek (Linked to Store)')
            ->call('inspectPartner', $storeAndPartnerOrder->id)
            ->assertDispatched('open-modal', name: 'order-partner-details-modal')
            ->assertSet('inspectedPartner.name', 'Abhishek')
            ->assertSet('inspectedPartner.linked_store', "Indiranagar Fresh Hub ({$store->store_code})")
            ->assertSet('inspectedPartner.order.assigned_store', 'Indiranagar Fresh Hub')
            ->call('inspectPartner', $indepPartnerOrder->id)
            ->assertDispatched('open-modal', name: 'order-partner-details-modal')
            ->assertSet('inspectedPartner.name', 'Ramesh Independent')
            ->assertSet('inspectedPartner.linked_store', null)
            ->assertSet('inspectedPartner.auto_assign_enabled', true)
            ->call('closeDetailsModal')
            ->assertSet('inspectedStore', null)
            ->assertSet('inspectedPartner', null);

        // Missing store on unassigned order warns gracefully without opening modal
        Livewire::actingAs($this->admin)
            ->test(OrdersIndex::class)
            ->call('inspectStore', $unassignedOrder->id)
            ->assertSet('inspectedStore', null)
            ->assertDispatched('naati-toast', type: 'warning', title: 'Store Unavailable');

        // Store manager scoped strictly to own store cannot inspect another store's order
        $otherManager = User::factory()->create(['account_status' => AccountStatus::Active]);
        $otherManager->assignRole(AdminRole::LocalStoreManager->value);
        $otherManager->staffProfile()->create([
            'employee_code' => 'EMP-MGR-OTHER',
            'designation' => 'Store Manager',
            'department' => 'Store Operations',
            'assigned_store_id' => $otherStore->id,
        ]);

        Livewire::actingAs($otherManager)
            ->test(OrdersIndex::class)
            ->call('inspectStore', $storeAndPartnerOrder->id)
            ->assertForbidden();
    }

    public function test_create_manual_order_mutually_exclusive_assignment_controls_and_validation(): void
    {
        $autoStore = $this->createStore('JP Nagar Fresh Hub', StorePartnerAssignmentMode::Automatic);
        $this->stockStore($autoStore, 20);
        $linkedPartner = $this->createPartner('Linked Rider', 'linkedrider@example.test', '9800000021', $autoStore, false);
        $indepPartner = $this->createPartner('Ronald', 'ronald@example.test', '9800000022', null, false);

        // 1. Livewire mutual exclusion & stale ID clearing
        Livewire::actingAs($this->admin)
            ->test(OrdersCreate::class)
            ->set('customerProfileId', $this->customer->id)
            ->set('customerAddressId', $this->address->id)
            ->call('selectAssignmentMode', 'store')
            ->assertSet('assignmentMode', 'store')
            ->set('assignedStoreId', $autoStore->id)
            ->call('selectAssignmentMode', 'independent_partner')
            ->assertSet('assignmentMode', 'independent_partner')
            ->assertSet('assignedStoreId', null)
            ->set('assignedPartnerId', $indepPartner->id)
            ->assertSee('Fulfillment Store:')
            ->assertSee('JP Nagar Fresh Hub')
            ->assertSee('Independent — '.$indepPartner->partner_code)
            ->call('selectAssignmentMode', 'independent_partner')
            ->assertSet('assignmentMode', '')
            ->assertSet('assignedPartnerId', null);

        // 2. Option A (Assign to Store with Automatic partner mode) assigns store + linked partner
        Livewire::actingAs($this->admin)
            ->test(OrdersCreate::class)
            ->set('customerProfileId', $this->customer->id)
            ->set('customerAddressId', $this->address->id)
            ->call('selectAssignmentMode', 'store')
            ->set('assignedStoreId', $autoStore->id)
            ->set('items', [['product_id' => $this->product->id, 'quantity' => '2']])
            ->call('submit')
            ->assertSessionHas('naati_toast');

        $storeOrder = Order::query()->latest('id')->firstOrFail();
        $this->assertSame($autoStore->id, $storeOrder->assigned_store_id);
        $this->assertSame($linkedPartner->id, $storeOrder->assigned_delivery_partner_id);
        $this->assertSame('manual', $storeOrder->store_assignment_mode);
        $this->assertSame('automatic', $storeOrder->partner_assignment_mode);

        // 3. Option B (Assign to Independent Delivery Partner) derives fulfillment store without linking partner
        Livewire::actingAs($this->admin)
            ->test(OrdersCreate::class)
            ->set('customerProfileId', $this->customer->id)
            ->set('customerAddressId', $this->address->id)
            ->call('selectAssignmentMode', 'independent_partner')
            ->set('assignedPartnerId', $indepPartner->id)
            ->set('items', [['product_id' => $this->product->id, 'quantity' => '2']])
            ->call('submit')
            ->assertSessionHas('naati_toast');

        $indepOrder = Order::query()->latest('id')->firstOrFail();
        $this->assertSame($autoStore->id, $indepOrder->assigned_store_id);
        $this->assertSame('automatic', $indepOrder->store_assignment_mode);
        $this->assertSame($indepPartner->id, $indepOrder->assigned_delivery_partner_id);
        $this->assertSame('manual', $indepOrder->partner_assignment_mode);
        $this->assertNull($indepPartner->fresh('activeStoreLink')->activeStoreLink);

        // OrdersIndex displays Store (Fulfillment) + Partner (Independent Partner) clearly
        Livewire::actingAs($this->admin)
            ->test(OrdersIndex::class)
            ->assertSee('JP Nagar Fresh Hub')
            ->assertSee('(Fulfillment)')
            ->assertSee('Ronald')
            ->assertSee('(Independent Partner)')
            ->call('inspectStore', $indepOrder->id)
            ->assertSet('inspectedStore.order.assigned_partner', 'Ronald (Independent Partner)')
            ->call('inspectPartner', $indepOrder->id)
            ->assertSee('Independent Partner — Not Linked to a Store');

        // 4. Server-side validation rejects conflicting or ineligible assignments
        $orderService = app(OrderService::class);
        try {
            $orderService->createManualOrder($this->admin, [
                'customer_profile_id' => $this->customer->id,
                'customer_address_id' => $this->address->id,
                'assignment_mode' => 'independent_partner',
                'assigned_store_id' => $autoStore->id,
                'assigned_delivery_partner_id' => $indepPartner->id,
                'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
            ]);
            $this->fail('Expected ValidationException when client supplies store_id in independent_partner mode.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('assignment_mode', $e->errors());
        }

        try {
            $orderService->createManualOrder($this->admin, [
                'customer_profile_id' => $this->customer->id,
                'customer_address_id' => $this->address->id,
                'assignment_mode' => 'independent_partner',
                'assigned_delivery_partner_id' => $linkedPartner->id,
                'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
            ]);
            $this->fail('Expected ValidationException when store-linked partner is passed in independent_partner mode.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('assigned_delivery_partner_id', $e->errors());
        }
    }

    private function createStore(string $name, StorePartnerAssignmentMode $mode): LocalStore
    {
        return app(LocalStoreService::class)->create($this->admin, [
            'name' => $name,
            'contact_person' => 'Store Mgr',
            'mobile_number' => (string) random_int(9000000000, 9999999999),
            'address' => '12 Main St',
            'city_id' => $this->serviceArea->area->city_id,
            'area_id' => $this->serviceArea->area_id,
            'is_active' => true,
            'auto_assign_enabled' => true,
            'partner_assignment_mode' => $mode->value,
        ], [$this->serviceArea->id]);
    }

    private function createPartner(
        string $name,
        string $email,
        string $mobile,
        ?LocalStore $store,
        bool $independentAutoAssign,
    ): DeliveryPartner {
        return app(DeliveryPartnerService::class)->create($this->admin, [
            'name' => $name,
            'email' => $email,
            'mobile_number' => $mobile,
            'password' => 'Secret123!',
            'vehicle_type' => 'scooter',
            'vehicle_registration_number' => 'KA01AA'.random_int(1000, 9999),
            'is_active' => true,
            'availability_status' => 'available',
            'auto_assign_enabled' => $independentAutoAssign,
        ], [$this->serviceArea->id], $store?->id);
    }

    private function stockStore(LocalStore $store, int $qty): void
    {
        app(InventoryService::class)->adjustStock(
            actor: $this->admin,
            store: $store,
            product: $this->product,
            movementTypeValue: InventoryMovementType::StockIn->value,
            quantityInput: (string) $qty,
            reason: 'Initial test stock',
        );
    }
}
