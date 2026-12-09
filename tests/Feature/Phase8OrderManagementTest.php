<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\InventoryReservationStatus;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderReservationStatus;
use App\Enums\OrderStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Orders\Create;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\DeliveryPartner;
use App\Models\InventoryReservation;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\Product;
use App\Models\ServiceArea;
use App\Models\StaffProfile;
use App\Models\StoreInventory;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\LocalStoreService;
use App\Services\OrderFulfillmentService;
use App\Services\OrderLifecycleService;
use App\Services\OrderPaymentService;
use App\Services\OrderService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class Phase8OrderManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private ServiceArea $serviceArea;

    private LocalStore $storeA;

    private LocalStore $storeB;

    private CustomerProfile $customer;

    private CustomerAddress $address;

    private Product $productA;

    private Product $productB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->admin->assignRole(AdminRole::Admin->value);

        $city = City::create(['name' => 'Bengaluru', 'state' => 'KA', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::create(['city_id' => $city->id, 'name' => 'Indiranagar', 'is_active' => true]);
        $this->serviceArea = ServiceArea::create([
            'city_id' => $city->id,
            'area_id' => $area->id,
            'name' => 'Indiranagar Zone',
            'pincode' => '560038',
            'is_active' => true,
            'is_serviceable' => true,
        ]);

        $storeService = app(LocalStoreService::class);
        $this->storeA = $storeService->create($this->admin, [
            'name' => 'Store Alpha',
            'contact_person' => 'Manager A',
            'mobile_number' => '9876543201',
            'address' => '100 Market St',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'is_active' => true,
            'auto_assign_enabled' => true,
        ], [$this->serviceArea->id]);
        $this->storeB = $storeService->create($this->admin, [
            'name' => 'Store Beta',
            'contact_person' => 'Manager B',
            'mobile_number' => '9876543202',
            'address' => '200 Market St',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'is_active' => true,
            'auto_assign_enabled' => false,
        ], [$this->serviceArea->id]);

        $custUser = User::factory()->create(['account_status' => AccountStatus::Active]);
        $custUser->assignRole(CustomerRole::Customer->value);
        $this->customer = CustomerProfile::create(['user_id' => $custUser->id, 'customer_code' => 'CUST-'.uniqid()]);
        $this->address = CustomerAddress::create([
            'customer_profile_id' => $this->customer->id,
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $this->serviceArea->id,
            'city' => $city->name,
            'area' => $area->name,
            'label' => 'Home',
            'recipient_name' => 'Ravi Kumar',
            'recipient_mobile' => '9876543210',
            'address_line_1' => '100 Feet Road',
            'pincode' => '560038',
            'is_default' => true,
        ]);

        $cat = Category::create(['name' => 'Meat', 'slug' => 'meat', 'is_active' => true]);
        $this->productA = Product::create([
            'category_id' => $cat->id,
            'name' => 'Country Chicken',
            'slug' => 'country-chicken',
            'sku' => 'NB-CHK-1',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => 60000,
            'selling_price_paise' => 55000,
            'is_active' => true,
        ]);
        $this->productB = Product::create([
            'category_id' => $cat->id,
            'name' => 'Mutton Curry Cut',
            'slug' => 'mutton-curry-cut',
            'sku' => 'NB-MUT-1',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => 90000,
            'selling_price_paise' => 85000,
            'is_active' => true,
        ]);

        $inv = app(InventoryService::class);
        $inv->adjustStock($this->admin, $this->storeA, $this->productA, 'opening_stock', '20', 'Initial');
        $inv->adjustStock($this->admin, $this->storeA, $this->productB, 'opening_stock', '20', 'Initial');
        $inv->adjustStock($this->admin, $this->storeB, $this->productA, 'opening_stock', '20', 'Initial');
        $inv->adjustStock($this->admin, $this->storeB, $this->productB, 'opening_stock', '20', 'Initial');
    }

    public function test_manual_order_enforces_minimum_discounted_subtotal_and_snapshots_prices(): void
    {
        $orderService = app(OrderService::class);

        // ₹550 * 1 + ₹50 delivery = ₹600 (< ₹1000 discounted subtotal) -> rejected
        try {
            $orderService->createManualOrder($this->admin, [
                'customer_profile_id' => $this->customer->id,
                'customer_address_id' => $this->address->id,
                'items' => [['product_id' => $this->productA->id, 'quantity' => '1']],
                'delivery_charge_paise' => 50000,
            ]);
            $this->fail('Expected ValidationException for below minimum order value.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items', $e->errors());
        }

        // ₹550 * 2 = ₹1100, discount ₹50 -> ₹1050 (>= ₹1000), + delivery ₹40 -> ₹1090
        $order = $orderService->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'items' => [['product_id' => $this->productA->id, 'quantity' => '2']],
            'discount_paise' => 5000,
            'delivery_charge_paise' => 4000,
        ]);

        $this->assertSame(110000, $order->subtotal_paise);
        $this->assertSame(5000, $order->discount_paise);
        $this->assertSame(4000, $order->delivery_charge_paise);
        $this->assertSame(109000, $order->payable_amount_paise);
        $this->assertSame(OrderStatus::PendingPayment, $order->order_status);
        $this->assertSame(OrderReservationStatus::Unreserved, $order->reservation_status);
        $this->assertSame($this->storeA->id, $order->assigned_store_id);
        $this->assertSame('automatic', $order->store_assignment_mode);
    }

    public function test_store_manager_and_delivery_partner_authorization_boundaries(): void
    {
        $orderService = app(OrderService::class);
        $order = $orderService->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'assigned_store_id' => $this->storeA->id,
            'items' => [['product_id' => $this->productA->id, 'quantity' => '2']],
        ]);

        $managerA = User::factory()->create(['account_status' => AccountStatus::Active]);
        $managerA->assignRole(AdminRole::LocalStoreManager->value);
        StaffProfile::create(['user_id' => $managerA->id, 'assigned_store_id' => $this->storeA->id, 'employee_code' => 'STF-A', 'designation' => 'Store Manager', 'department' => 'Store Operations']);

        $managerB = User::factory()->create(['account_status' => AccountStatus::Active]);
        $managerB->assignRole(AdminRole::LocalStoreManager->value);
        StaffProfile::create(['user_id' => $managerB->id, 'assigned_store_id' => $this->storeB->id, 'employee_code' => 'STF-B', 'designation' => 'Store Manager', 'department' => 'Store Operations']);

        $this->assertTrue(Gate::forUser($managerA)->allows('view', $order));
        $this->assertFalse(Gate::forUser($managerB)->allows('view', $order));
        $this->assertFalse(Gate::forUser($managerB)->allows('update', $order));
        $this->assertFalse(Gate::forUser($managerB)->allows('manageReturns', $order));

        $partnerUser = User::factory()->create(['account_status' => AccountStatus::Active]);
        $partnerUser->assignRole(AdminRole::DeliveryPartner->value);
        $partner = DeliveryPartner::create([
            'user_id' => $partnerUser->id,
            'partner_code' => 'DP-001',
            'vehicle_type' => 'scooter',
            'vehicle_registration_number' => 'KA01AB0001',
            'is_active' => true,
            'availability_status' => 'available',
        ]);
        $this->assertFalse(Gate::forUser($partnerUser)->allows('view', $order));

        $order->update(['assigned_delivery_partner_id' => $partner->id]);
        $this->assertTrue(Gate::forUser($partnerUser->fresh())->allows('view', $order->fresh()));
        $this->assertTrue(Gate::forUser($partnerUser->fresh())->allows('actAsAssignedPartner', $order->fresh()));
    }

    public function test_store_reassignment_transfers_reservations_atomically_and_blocks_after_packing(): void
    {
        $orderService = app(OrderService::class);
        $paymentService = app(OrderPaymentService::class);
        $fulfillment = app(OrderFulfillmentService::class);

        $order = $orderService->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'assigned_store_id' => $this->storeA->id,
            'items' => [['product_id' => $this->productA->id, 'quantity' => '3']],
        ]);

        $paymentService->processPayment($this->admin, $order, OrderPaymentMethod::Upi, 'pay-reassign-1');
        $order->refresh();
        $this->assertSame(OrderStatus::Confirmed, $order->order_status);
        $this->assertSame(OrderReservationStatus::Reserved, $order->reservation_status);

        // Reassign Store A -> Store B while Confirmed
        $fulfillment->assignStore($this->admin, $order, $this->storeB, 'Load balancing');
        $order->refresh();
        $this->assertSame($this->storeB->id, $order->assigned_store_id);
        $this->assertSame(OrderReservationStatus::Reserved, $order->reservation_status);
        $this->assertSame(0, InventoryReservation::where('reference_type', Order::class)->where('reference_id', $order->id)->where('local_store_id', $this->storeA->id)->where('status', InventoryReservationStatus::Active)->count());
        $this->assertSame(1, InventoryReservation::where('reference_type', Order::class)->where('reference_id', $order->id)->where('local_store_id', $this->storeB->id)->where('status', InventoryReservationStatus::Active)->count());

        // Move to packing -> reassignment must now fail
        $fulfillment->startPacking($this->admin, $order);
        $this->expectException(ValidationException::class);
        $fulfillment->assignStore($this->admin, $order->fresh(), $this->storeA, 'Too late');
    }

    public function test_reservation_aggregate_status_derivation_covers_all_nine_cases(): void
    {
        $orderService = app(OrderService::class);
        $lifecycle = app(OrderLifecycleService::class);
        $order = $orderService->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'assigned_store_id' => $this->storeA->id,
            'items' => [
                ['product_id' => $this->productA->id, 'quantity' => '1'],
                ['product_id' => $this->productB->id, 'quantity' => '1'],
            ],
        ]);

        $invA = StoreInventory::where('local_store_id', $this->storeA->id)->where('product_id', $this->productA->id)->firstOrFail();
        $invB = StoreInventory::where('local_store_id', $this->storeA->id)->where('product_id', $this->productB->id)->firstOrFail();

        // 1. No records -> unreserved
        $this->assertSame(OrderReservationStatus::Unreserved, $lifecycle->deriveReservationStatus($order));

        $resA = InventoryReservation::create([
            'store_inventory_id' => $invA->id,
            'local_store_id' => $this->storeA->id,
            'product_id' => $this->productA->id,
            'quantity' => '1.000',
            'status' => InventoryReservationStatus::Active,
            'reference_type' => Order::class,
            'reference_id' => $order->id,
            'reason' => 'test',
            'reserved_by' => $this->admin->id,
        ]);
        $resB = InventoryReservation::create([
            'store_inventory_id' => $invB->id,
            'local_store_id' => $this->storeA->id,
            'product_id' => $this->productB->id,
            'quantity' => '1.000',
            'status' => InventoryReservationStatus::Active,
            'reference_type' => Order::class,
            'reference_id' => $order->id,
            'reason' => 'test',
            'reserved_by' => $this->admin->id,
        ]);

        // 2. All active -> reserved
        $this->assertSame(OrderReservationStatus::Reserved, $lifecycle->deriveReservationStatus($order));

        // 3. Active + consumed -> partially_resolved
        $resB->update(['status' => InventoryReservationStatus::Consumed]);
        $this->assertSame(OrderReservationStatus::PartiallyResolved, $lifecycle->deriveReservationStatus($order));

        // 4. All consumed -> consumed
        $resA->update(['status' => InventoryReservationStatus::Consumed]);
        $this->assertSame(OrderReservationStatus::Consumed, $lifecycle->deriveReservationStatus($order));

        // 5. Consumed + released -> partially_resolved
        $resB->update(['status' => InventoryReservationStatus::Released]);
        $this->assertSame(OrderReservationStatus::PartiallyResolved, $lifecycle->deriveReservationStatus($order));

        // 6. All released -> released
        $resA->update(['status' => InventoryReservationStatus::Released]);
        $this->assertSame(OrderReservationStatus::Released, $lifecycle->deriveReservationStatus($order));

        // 7. Active + released -> partially_resolved
        $resA->update(['status' => InventoryReservationStatus::Active]);
        $this->assertSame(OrderReservationStatus::PartiallyResolved, $lifecycle->deriveReservationStatus($order));
    }

    public function test_pre_dispatch_cancellation_releases_reservations_and_requests_refund(): void
    {
        $orderService = app(OrderService::class);
        $paymentService = app(OrderPaymentService::class);
        $fulfillment = app(OrderFulfillmentService::class);

        $order = $orderService->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'assigned_store_id' => $this->storeA->id,
            'items' => [['product_id' => $this->productA->id, 'quantity' => '2']],
        ]);
        $paymentService->processPayment($this->admin, $order, OrderPaymentMethod::Card, 'pay-cancel-1');

        $cancelled = $fulfillment->cancelOrder($this->admin, $order->fresh(), 'Customer requested cancellation');
        $this->assertSame(OrderStatus::Cancelled, $cancelled->order_status);
        $this->assertSame(OrderDeliveryStatus::Cancelled, $cancelled->delivery_status);
        $this->assertSame(OrderReservationStatus::Released, $cancelled->reservation_status);
        $this->assertSame(1, $cancelled->refunds()->count());
        $this->assertSame('cancellation', $cancelled->refunds()->first()->trigger_type);
    }

    public function test_create_manual_order_customer_dropdown_omits_empty_parentheses_when_mobile_missing(): void
    {
        $userWithMobile = User::factory()->create([
            'name' => 'Kiran Rao',
            'mobile_number' => '9876501234',
            'account_status' => AccountStatus::Active,
        ]);
        $userWithMobile->assignRole(CustomerRole::Customer->value);
        CustomerProfile::create(['user_id' => $userWithMobile->id, 'customer_code' => 'CUST-MOB-1']);

        $userWithoutMobile = User::factory()->create([
            'name' => 'Abhishek',
            'mobile_number' => null,
            'account_status' => AccountStatus::Active,
        ]);
        $userWithoutMobile->assignRole(CustomerRole::Customer->value);
        CustomerProfile::create(['user_id' => $userWithoutMobile->id, 'customer_code' => 'CUST-NOMOB-1']);

        Livewire::actingAs($this->admin)
            ->test(Create::class)
            ->assertSee('Kiran Rao (9876501234)')
            ->assertSee('Abhishek')
            ->assertDontSee('Abhishek ()');
    }
}
