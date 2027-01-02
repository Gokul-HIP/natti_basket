<?php

namespace Tests\Feature;

use App\Enums\InventoryReservationStatus;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderReservationStatus;
use App\Enums\OrderStatus;
use App\Enums\SubscriptionDeliveryStatus;
use App\Enums\SubscriptionPackResultStatus;
use App\Enums\SubscriptionPackStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Orders\Index as AdminOrdersIndex;
use App\Models\InventoryReservation;
use App\Models\Order;
use App\Models\SubscriptionPack;
use App\Models\SubscriptionPackItem;
use App\Services\SubscriptionPackOrderService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\CreatesSubscriptionFixtures;
use Tests\TestCase;

class SubscriptionStageS6eTest extends TestCase
{
    use CreatesSubscriptionFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_pack_order_reserves_via_inventory_service_and_has_normal_address_snapshot(): void
    {
        $admin = $this->makeSubAdmin();
        $geo = $this->makeGeoAndStore('S6E1');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876543210', 'Gokul');
        $slot = $this->makeSubscriptionSlot('Morning');
        $product = $this->makeSubscriptionProduct(null, 'Tomato', UnitOfMeasure::Kilogram);
        $inventory = $this->makeStoreInventoryForProduct($geo['store'], $product, '10.000', '0.000');

        $ctx = $this->makeDuePackScenario($admin, $cust['user'], $cust['address'], $geo['store'], $slot, $product, 2, 0.5, 'Morning Pack');
        $service = app(SubscriptionPackOrderService::class);

        $res = $service->generateOrders($ctx['pack'], $admin);
        $this->assertSame(1, $res['created']);

        $order = Order::query()->where('subscription_pack_id', $ctx['pack']->id)->firstOrFail();
        $this->assertSame(OrderReservationStatus::Reserved, $order->reservation_status);

        $reservations = InventoryReservation::query()
            ->where('reference_type', Order::class)
            ->where('reference_id', $order->id)
            ->where('status', InventoryReservationStatus::Active->value)
            ->get();
        $this->assertCount(1, $reservations);
        $this->assertSame(1.0, (float) $reservations->first()->quantity);
        $this->assertSame(1.0, (float) $inventory->fresh()->reserved_quantity);

        $expectedKeys = ['label', 'recipient_name', 'phone', 'address_line_1', 'address_line_2', 'landmark', 'pincode', 'area_name', 'city_name', 'latitude', 'longitude', 'location_source'];
        $this->assertSame($expectedKeys, array_keys($order->delivery_address_snapshot));
        $this->assertSame('+919876543210', $order->delivery_address_snapshot['phone']);
        $this->assertSame('Indiranagar', $order->delivery_address_snapshot['area_name']);
        $this->assertSame('Bengaluru', $order->delivery_address_snapshot['city_name']);
    }

    public function test_pack_cancel_cancels_orders_releases_stock_and_resets_delivery_row(): void
    {
        $admin = $this->makeSubAdmin();
        $geo = $this->makeGeoAndStore('S6E2');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea']);
        $slot = $this->makeSubscriptionSlot('Morning');
        $product = $this->makeSubscriptionProduct(null, 'Tomato', UnitOfMeasure::Kilogram);
        $inventory = $this->makeStoreInventoryForProduct($geo['store'], $product, '10.000', '0.000');

        $ctx = $this->makeDuePackScenario($admin, $cust['user'], $cust['address'], $geo['store'], $slot, $product, 2, 0.5, 'Morning Pack');
        $service = app(SubscriptionPackOrderService::class);

        $service->generateOrders($ctx['pack'], $admin);
        $order = Order::query()->where('subscription_pack_id', $ctx['pack']->id)->firstOrFail();
        $this->assertSame(1.0, (float) $inventory->fresh()->reserved_quantity);

        $cancelRes = $service->cancelPack($ctx['pack'], $admin, 'Weather delay');
        $this->assertSame(1, $cancelRes['cancelled_orders']);

        $order->refresh();
        $this->assertSame(OrderStatus::Cancelled, $order->order_status);
        $this->assertSame(OrderDeliveryStatus::Cancelled, $order->delivery_status);
        $this->assertNull($order->assigned_store_id);
        $this->assertNull($order->assigned_delivery_partner_id);
        $this->assertSame(0.0, (float) $inventory->fresh()->reserved_quantity);

        $delivery = $ctx['delivery']->fresh();
        $this->assertSame(SubscriptionDeliveryStatus::Scheduled, $delivery->status);
        $this->assertNull($delivery->order_id);

        $result = $ctx['pack']->results()->firstOrFail();
        $this->assertSame(SubscriptionPackResultStatus::Cancelled, $result->status);

        // New pack for the same date can create a fresh order.
        $newPack = SubscriptionPack::query()->create([
            'delivery_date' => $ctx['pack']->delivery_date->toDateString(),
            'active_delivery_date' => $ctx['pack']->delivery_date->toDateString(),
            'name' => 'Replacement Pack',
            'status' => SubscriptionPackStatus::Published,
            'created_by' => $admin->id,
        ]);
        SubscriptionPackItem::query()->create([
            'pack_id' => $newPack->id,
            'product_id' => $product->id,
            'name_snapshot' => 'Tomato',
            'unit_snapshot' => 'kg',
            'quantity_per_person' => 0.5,
            'unit_price_paise_snapshot' => 4000,
            'mrp_paise_snapshot' => 5000,
            'sort_order' => 0,
        ]);

        $newRes = $service->generateOrders($newPack, $admin);
        $this->assertSame(1, $newRes['created']);
    }

    public function test_pack_cancel_blocks_when_order_is_out_for_delivery(): void
    {
        $admin = $this->makeSubAdmin();
        $geo = $this->makeGeoAndStore('S6E3');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea']);
        $slot = $this->makeSubscriptionSlot('Morning');
        $product = $this->makeSubscriptionProduct(null, 'Tomato', UnitOfMeasure::Kilogram);
        $this->makeStoreInventoryForProduct($geo['store'], $product, '10.000', '0.000');

        $ctx = $this->makeDuePackScenario($admin, $cust['user'], $cust['address'], $geo['store'], $slot, $product);
        $service = app(SubscriptionPackOrderService::class);

        $service->generateOrders($ctx['pack'], $admin);
        $order = Order::query()->where('subscription_pack_id', $ctx['pack']->id)->firstOrFail();
        $order->update(['delivery_status' => OrderDeliveryStatus::OutForDelivery]);

        $this->expectException(ValidationException::class);
        $service->cancelPack($ctx['pack'], $admin);
    }

    public function test_repair_command_dry_run_and_apply(): void
    {
        $admin = $this->makeSubAdmin();
        $geo = $this->makeGeoAndStore('S6E4');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea']);
        $slot = $this->makeSubscriptionSlot('Morning');
        $product = $this->makeSubscriptionProduct(null, 'Tomato', UnitOfMeasure::Kilogram);
        $inventory = $this->makeStoreInventoryForProduct($geo['store'], $product, '10.000', '1.000');
        $ctx = $this->makeDuePackScenario($admin, $cust['user'], $cust['address'], $geo['store'], $slot, $product);

        $order = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_status' => OrderStatus::Confirmed,
            'delivery_status' => OrderDeliveryStatus::StoreAssigned,
            'reservation_status' => OrderReservationStatus::Unreserved,
            'subscription_pack_id' => $ctx['pack']->id,
        ]);
        $order->items()->create([
            'line_type' => 'legacy_product',
            'product_id' => $product->id,
            'product_name_snapshot' => 'Tomato',
            'unit_quantity_snapshot' => 1,
            'unit_of_measure_snapshot' => 'kg',
            'unit_price_paise' => 0,
            'quantity' => '1.000',
            'line_subtotal_paise' => 0,
        ]);

        $this->artisan('subscriptions:repair-reservations')
            ->assertSuccessful()
            ->expectsOutputToContain('Dry-run only');

        $this->assertSame(OrderReservationStatus::Unreserved, $order->fresh()->reservation_status);

        $this->artisan('subscriptions:repair-reservations', ['--apply' => true])
            ->assertSuccessful();

        $this->assertSame(OrderReservationStatus::Reserved, $order->fresh()->reservation_status);
        $this->assertSame(1.0, (float) $inventory->fresh()->reserved_quantity);
        $this->assertSame(1, InventoryReservation::query()->where('reference_id', $order->id)->where('status', 'active')->count());
    }

    public function test_admin_orders_list_restores_md_grid_cols_4_and_status_header(): void
    {
        $admin = $this->makeSubAdmin();

        Livewire::actingAs($admin)
            ->test(AdminOrdersIndex::class)
            ->assertSeeHtml('md:grid-cols-4')
            ->assertDontSeeHtml('md:grid-cols-5')
            ->assertSee('Order type');
    }
}
