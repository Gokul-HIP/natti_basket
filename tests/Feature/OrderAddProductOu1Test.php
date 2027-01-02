<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderReservationStatus;
use App\Enums\OrderStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Orders\Show as OrderShow;
use App\Models\StoreInventory;
use App\Models\User;
use App\Services\OrderDeliveryService;
use App\Services\OrderFulfillmentService;
use App\Services\SubscriptionOrderItemService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\CreatesSubscriptionFixtures;
use Tests\TestCase;

class OrderAddProductOu1Test extends TestCase
{
    use CreatesSubscriptionFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_add_update_remove_product_reserves_releases_and_keeps_payable_zero(): void
    {
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $geo = $this->makeGeoAndStore('OU1A');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876555001', 'AddProd Customer');
        $partner = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'AddProd Rider');

        $product = $this->makeSubscriptionProduct(null, 'OU1 Tomato', UnitOfMeasure::Kilogram, 5000);
        $package = $this->makeProductPackageForProduct($product, '1.000', 5000, 6000);
        $this->makeStoreInventoryForProduct($geo['store'], $product, '10.000', '0.000');

        $order = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-SUB-OU1A',
            'order_status' => OrderStatus::Confirmed,
            'delivery_status' => OrderDeliveryStatus::PartnerAssigned,
            'assigned_delivery_partner_id' => $partner->id,
        ]);

        // Empty state shown initially
        Livewire::actingAs($admin)
            ->test(OrderShow::class, ['order' => $order])
            ->assertSee('No products yet. Add products for this delivery.')
            ->assertSee('Add product');

        $service = app(SubscriptionOrderItemService::class);
        $order = $service->addItem($admin, $order, $product->id, $package->id, 2.0);

        $this->assertSame(1, $order->items()->count());
        $this->assertSame(0, (int) $order->payable_amount_paise);
        $this->assertSame(10000, (int) $order->items->sum('line_subtotal_paise'));
        $this->assertSame(OrderReservationStatus::Reserved, $order->reservation_status);

        // Adding the same product + package merges into the existing line and reserves the total
        $order = $service->addItem($admin, $order, $product->id, $package->id, 1.5);
        $this->assertSame(1, $order->items()->count());
        $this->assertEquals(3.5, (float) $order->items()->first()->quantity);

        $inv = StoreInventory::query()
            ->where('local_store_id', $geo['store']->id)
            ->where('product_id', $product->id)
            ->firstOrFail();
        $this->assertEquals(3.5, (float) $inv->reserved_quantity);

        // Adding beyond available stock for the combined total fails cleanly
        try {
            $service->addItem($admin, $order, $product->id, $package->id, 20.0);
            $this->fail('Expected ValidationException for combined-total insufficient stock');
        } catch (ValidationException $e) {
            $msg = implode(' ', collect($e->errors())->flatten()->all());
            $this->assertStringContainsString('Only', $msg);
            $this->assertStringContainsString('left at', $msg);
        }

        // Insufficient stock rejected with friendly message
        try {
            $service->updateItemQuantity($admin, $order, $order->items->first()->id, 15.0);
            $this->fail('Expected ValidationException for insufficient stock');
        } catch (ValidationException $e) {
            $msg = implode(' ', collect($e->errors())->flatten()->all());
            $this->assertStringContainsString('Only', $msg);
            $this->assertStringContainsString('left at', $msg);
        }

        // Update qty re-reserves cleanly
        $order = $service->updateItemQuantity($admin, $order, $order->items->first()->id, 3.0);
        $this->assertEquals(3.0, (float) $inv->fresh()->reserved_quantity);
        $this->assertSame(0, (int) $order->payable_amount_paise);

        // Remove releases reservation and resets totals
        $order = $service->removeItem($admin, $order, $order->items->first()->id);
        $this->assertSame(0, $order->items()->count());
        $this->assertEquals(0.0, (float) $inv->fresh()->reserved_quantity);
        $this->assertSame(0, (int) $order->subtotal_paise);
        $this->assertSame(OrderReservationStatus::Unreserved, $order->reservation_status);

        // Re-add so packing/ready/dispatch succeeds
        $order = $service->addItem($admin, $order, $product->id, $package->id, 1.0);
        $order = app(OrderFulfillmentService::class)->startPacking($admin, $order);
        $order = app(OrderFulfillmentService::class)->markReadyForDispatch($admin, $order);
        $order = app(OrderDeliveryService::class)->dispatchOrder($admin, $order);
        $this->assertSame(OrderDeliveryStatus::OutForDelivery, $order->delivery_status);
    }

    public function test_button_absent_for_non_subscription_and_dispatched_and_permission_enforced(): void
    {
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $geo = $this->makeGeoAndStore('OU1B');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876555002', 'Perm Customer');
        $cust['user']->assignRole(CustomerRole::Customer->value);

        // Non-subscription order: no Add product button
        $regularOrder = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-OU1REG',
            'is_subscription' => false,
            'order_status' => OrderStatus::Confirmed,
        ]);

        Livewire::actingAs($admin)
            ->test(OrderShow::class, ['order' => $regularOrder])
            ->assertDontSee('btn-add-sub-product');

        // Dispatched subscription order: no Add product button
        $dispatchedSub = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-SUB-OU1DISP',
            'order_status' => OrderStatus::ReadyForDispatch,
            'delivery_status' => OrderDeliveryStatus::OutForDelivery,
        ]);
        Livewire::actingAs($admin)
            ->test(OrderShow::class, ['order' => $dispatchedSub])
            ->assertDontSee('btn-add-sub-product');

        // Customer cannot mutate items
        $product = $this->makeSubscriptionProduct(null, 'OU1 Carrot', UnitOfMeasure::Kilogram, 4000);
        $this->makeStoreInventoryForProduct($geo['store'], $product, '5.000', '0.000');
        $editableSub = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-SUB-OU1PERM',
            'order_status' => OrderStatus::Confirmed,
        ]);

        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(SubscriptionOrderItemService::class)->addItem($cust['user'], $editableSub, $product->id, null, 1.0);
    }
}
