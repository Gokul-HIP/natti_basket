<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\DeliveryFailureReason;
use App\Enums\InventoryMovementType;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderReservationStatus;
use App\Enums\OrderReturnStatus;
use App\Enums\OrderStatus;
use App\Enums\UnitOfMeasure;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\DeliveryPartner;
use App\Models\InventoryMovement;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\OrderReturnInspectionLine;
use App\Models\OrderReturnItem;
use App\Models\Product;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\User;
use App\Services\DeliveryPartnerService;
use App\Services\InventoryService;
use App\Services\LocalStoreService;
use App\Services\OrderDeliveryService;
use App\Services\OrderFulfillmentService;
use App\Services\OrderPaymentService;
use App\Services\OrderReturnService;
use App\Services\OrderService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase8ReturnsAndFulfillmentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private LocalStore $store;

    private DeliveryPartner $partner;

    private User $partnerUser;

    private CustomerProfile $customer;

    private CustomerAddress $address;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->admin->assignRole(AdminRole::Admin->value);

        $city = City::create(['name' => 'Hubballi', 'state' => 'KA', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::create(['city_id' => $city->id, 'name' => 'Vidyanagar', 'is_active' => true]);
        $serviceArea = ServiceArea::create([
            'city_id' => $city->id,
            'area_id' => $area->id,
            'name' => 'Vidyanagar Zone',
            'pincode' => '580021',
            'is_active' => true,
            'is_serviceable' => true,
        ]);

        $this->store = app(LocalStoreService::class)->create($this->admin, [
            'name' => 'Hubballi Store',
            'contact_person' => 'Hubballi Manager',
            'mobile_number' => '9876543204',
            'address' => '20 PB Rd',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'is_active' => true,
            'auto_assign_orders' => true,
        ], [$serviceArea->id]);

        $this->partner = app(DeliveryPartnerService::class)->create($this->admin, [
            'name' => 'Hubballi Partner',
            'email' => 'hub-partner-'.uniqid().'@example.test',
            'mobile_number' => '9876500001',
            'password' => 'Secret123!',
            'vehicle_type' => 'scooter',
            'vehicle_registration_number' => 'KA25AB1234',
            'is_active' => true,
            'availability_status' => 'available',
        ], [$serviceArea->id], $this->store->id);
        $this->partnerUser = $this->partner->user;

        $custUser = User::factory()->create(['account_status' => AccountStatus::Active]);
        $custUser->assignRole(CustomerRole::Customer->value);
        $this->customer = CustomerProfile::create(['user_id' => $custUser->id, 'customer_code' => 'CUST-'.uniqid()]);
        $this->address = CustomerAddress::create([
            'customer_profile_id' => $this->customer->id,
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $serviceArea->id,
            'city' => $city->name,
            'area' => $area->name,
            'label' => 'Home',
            'recipient_name' => 'Kiran',
            'recipient_mobile' => '9112233445',
            'address_line_1' => 'PB Road',
            'pincode' => '580021',
            'is_default' => true,
        ]);

        $cat = Category::create(['name' => 'Fresh', 'slug' => 'fresh', 'is_active' => true]);
        $this->product = Product::create([
            'category_id' => $cat->id,
            'name' => 'Fresh Fish Pack',
            'slug' => 'fresh-fish-pack',
            'sku' => 'NB-FSH-1',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Pack,
            'actual_price_paise' => 30000,
            'selling_price_paise' => 25000,
            'is_active' => true,
        ]);

        app(InventoryService::class)->adjustStock($this->admin, $this->store, $this->product, 'opening_stock', '50', 'Initial');
    }

    private function createReadyToDispatchOrder(string $qty = '10', int $deliveryChargePaise = 0): Order
    {
        $order = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'assigned_store_id' => $this->store->id,
            'delivery_charge_paise' => $deliveryChargePaise,
            'items' => [['product_id' => $this->product->id, 'quantity' => $qty]],
        ]);

        app(OrderPaymentService::class)->processPayment($this->admin, $order, OrderPaymentMethod::Upi, 'pay-ret-'.uniqid());
        $fulfillment = app(OrderFulfillmentService::class);
        $fulfillment->startPacking($this->admin, $order->fresh());
        $fulfillment->markReadyForDispatch($this->admin, $order->fresh());
        app(OrderDeliveryService::class)->assignPartner($this->admin, $order->fresh(), $this->partner);

        return $order->fresh(['items']);
    }

    public function test_dispatch_deducts_once_and_reattempt_and_delivery_deduct_zero_additional_stock(): void
    {
        $order = $this->createReadyToDispatchOrder('10');
        $deliverySvc = app(OrderDeliveryService::class);

        // Dispatch by Delivery Partner -> deducts 10 once (50 -> 40)
        $dispatched = $deliverySvc->dispatchOrder($this->partnerUser, $order);
        $this->assertSame(OrderStatus::ReadyForDispatch, $dispatched->order_status);
        $this->assertSame(OrderDeliveryStatus::OutForDelivery, $dispatched->delivery_status);
        $this->assertSame(OrderReservationStatus::Consumed, $dispatched->reservation_status);
        $this->assertNotNull($dispatched->inventory_deducted_at);

        $inv = StoreInventory::where('local_store_id', $this->store->id)->where('product_id', $this->product->id)->firstOrFail();
        $this->assertSame('40.000', $inv->quantity_on_hand);
        $this->assertSame('0.000', $inv->reserved_quantity);
        $this->assertSame(1, InventoryMovement::where('reference_type', Order::class)->where('reference_id', $order->id)->where('movement_type', InventoryMovementType::OrderDeduction)->count());

        // Delivery fails -> reattempt -> delivered (all with zero additional stock movements)
        $deliverySvc->markDeliveryFailed($this->partnerUser, $dispatched, DeliveryFailureReason::CustomerUnavailable, 'Door locked');
        $this->assertSame(OrderStatus::ReadyForDispatch, $order->fresh()->order_status);
        $this->assertSame(OrderDeliveryStatus::DeliveryFailed, $order->fresh()->delivery_status);

        $deliverySvc->reattemptDelivery($this->partnerUser, $order->fresh(), 'Second attempt');
        $completed = $deliverySvc->markDelivered($this->partnerUser, $order->fresh(), 'Handed over');

        $this->assertSame(OrderStatus::Completed, $completed->order_status);
        $this->assertSame(OrderDeliveryStatus::Delivered, $completed->delivery_status);
        $this->assertSame('40.000', $inv->fresh()->quantity_on_hand);
        $this->assertSame(1, InventoryMovement::where('reference_type', Order::class)->where('reference_id', $order->id)->count());
    }

    public function test_two_stage_partial_return_receipt_and_inspection_with_restock_and_damaged_isolation(): void
    {
        // Product net subtotal = ₹2,500 (250000 paise), delivery charge = ₹100 (10000 paise), total = ₹2,600
        $order = $this->createReadyToDispatchOrder('10', 10000);
        $deliverySvc = app(OrderDeliveryService::class);
        $returnSvc = app(OrderReturnService::class);

        $deliverySvc->dispatchOrder($this->partnerUser, $order);
        $deliverySvc->markDeliveryFailed($this->partnerUser, $order->fresh(), DeliveryFailureReason::CustomerUnavailable, 'Not reachable');
        $orderReturn = $deliverySvc->initiateReturnToStore($this->partnerUser, $order->fresh(), 'Returning 10 packs');

        $this->assertSame(OrderReturnStatus::PendingReceipt, $orderReturn->status);
        $this->assertSame(OrderStatus::ReturnPending, $order->fresh()->order_status);
        // CustomerUnavailable has 0% delivery charge refund -> refund product net subtotal ONLY (250000 paise)
        $refund = $order->fresh()->refunds()->where('trigger_type', 'delivery_failure')->first();
        $this->assertNotNull($refund);
        $this->assertSame(250000, $refund->amount_paise);

        $orderItem = $order->items->first();

        // Batch 1 receipt: 4 packs physically received
        $opRec1 = $returnSvc->receiveReturn($this->admin, $order->fresh(), [
            ['order_item_id' => $orderItem->id, 'received_quantity' => '4'],
        ], 'rec-batch-1', 'First batch');
        $this->assertSame(OrderReturnStatus::PartiallyReceived, $opRec1->resulting_status);

        // Idempotent replay of Batch 1 receipt returns same operation without changing quantities
        $opRec1Replay = $returnSvc->receiveReturn($this->admin, $order->fresh(), [
            ['order_item_id' => $orderItem->id, 'received_quantity' => '4'],
        ], 'rec-batch-1', 'First batch');
        $this->assertSame($opRec1->id, $opRec1Replay->id);

        // Inspection cannot exceed physically received quantity (received = 4, trying 5)
        try {
            $returnSvc->inspectReturn($this->admin, $order->fresh(), [
                ['order_item_id' => $orderItem->id, 'sellable_quantity' => '5', 'damaged_quantity' => '0'],
            ], 'insp-too-much');
            $this->fail('Expected ValidationException when inspecting more than received.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lines.0.sellable_quantity', $e->errors());
        }

        // Inspect Batch 1: 3 sellable + 1 damaged
        $opInsp1 = $returnSvc->inspectReturn($this->admin, $order->fresh(), [
            ['order_item_id' => $orderItem->id, 'sellable_quantity' => '3', 'damaged_quantity' => '1'],
        ], 'insp-batch-1', 'Batch 1 inspection');
        $this->assertSame(OrderReturnStatus::PartiallyInspected, $opInsp1->resulting_status);

        // Inventory: 40 + 3 = 43 (damaged 1 NOT restored!)
        $inv = StoreInventory::where('local_store_id', $this->store->id)->where('product_id', $this->product->id)->firstOrFail();
        $this->assertSame('43.000', $inv->quantity_on_hand);

        // Batch 2 receipt: remaining 6 packs
        $opRec2 = $returnSvc->receiveReturn($this->admin, $order->fresh(), [
            ['order_item_id' => $orderItem->id, 'received_quantity' => '6'],
        ], 'rec-batch-2', 'Second batch');
        $this->assertSame(OrderReturnStatus::PartiallyInspected, $opRec2->resulting_status);

        // Inspect Batch 2: 5 sellable + 1 damaged -> all 10 accounted!
        $opInsp2 = $returnSvc->inspectReturn($this->admin, $order->fresh(), [
            ['order_item_id' => $orderItem->id, 'sellable_quantity' => '5', 'damaged_quantity' => '1'],
        ], 'insp-batch-2', 'Batch 2 inspection');
        $this->assertSame(OrderReturnStatus::Inspected, $opInsp2->resulting_status);

        // Inventory: 43 + 5 = 48 (8 sellable restocked, 2 damaged never restored)
        $this->assertSame('48.000', $inv->fresh()->quantity_on_hand);
        $this->assertSame(OrderStatus::ReturnedToStore, $order->fresh()->order_status);
        $this->assertSame(OrderDeliveryStatus::ReturnedToStore, $order->fresh()->delivery_status);
        $this->assertSame(2, OrderReturnInspectionLine::where('order_return_id', $orderReturn->id)->count());
        $this->assertSame(2, InventoryMovement::where('reference_type', OrderReturn::class)->where('reference_id', $orderReturn->id)->where('movement_type', InventoryMovementType::OrderRestock)->count());
        // Multiple partial operations must not create duplicate refunds or reduce eligible refund for damaged items
        $this->assertSame(1, $order->fresh()->refunds()->where('trigger_type', 'delivery_failure')->count());
        $this->assertSame(250000, $order->fresh()->refunds()->where('trigger_type', 'delivery_failure')->first()->amount_paise);

        // Verify DB CHECK constraint rejects sellable_quantity > 0 with NULL inventory_movement_id
        $retItem = OrderReturnItem::where('order_return_id', $orderReturn->id)->firstOrFail();
        $this->expectException(QueryException::class);
        DB::table('order_return_inspection_lines')->insert([
            'order_return_operation_id' => $opInsp2->id,
            'order_return_id' => $orderReturn->id,
            'order_id' => $order->id,
            'order_return_item_id' => $retItem->id,
            'order_item_id' => $orderItem->id,
            'operation_type' => 'inspection',
            'sellable_quantity' => '1.000',
            'damaged_quantity' => '0.000',
            'inventory_movement_id' => null,
            'created_at' => now(),
        ]);
    }

    public function test_refundable_delivery_failure_reason_refunds_100_percent_delivery_charge_plus_product_subtotal(): void
    {
        // Product net subtotal = ₹2,500 (250000 paise), delivery charge = ₹100 (10000 paise), total = ₹2,600
        $order = $this->createReadyToDispatchOrder('10', 10000);
        $deliverySvc = app(OrderDeliveryService::class);

        $deliverySvc->dispatchOrder($this->partnerUser, $order);
        $deliverySvc->markDeliveryFailed($this->partnerUser, $order->fresh(), DeliveryFailureReason::StoreDamaged, 'Damaged in store');
        $deliverySvc->initiateReturnToStore($this->partnerUser, $order->fresh(), 'Returning damaged order');

        $refund = $order->fresh()->refunds()->where('trigger_type', 'delivery_failure')->firstOrFail();
        $this->assertSame(260000, $refund->amount_paise);
    }
}
