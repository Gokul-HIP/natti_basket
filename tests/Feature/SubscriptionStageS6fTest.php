<?php

namespace Tests\Feature;

use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\SubscriptionDeliveryStatus;
use App\Enums\SubscriptionPackStatus;
use App\Enums\UnitOfMeasure;
use App\Models\Order;
use App\Models\SubscriptionPack;
use App\Models\SubscriptionPackItem;
use App\Services\OrderFulfillmentService;
use App\Services\SubscriptionPackOrderService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesSubscriptionFixtures;
use Tests\TestCase;

class SubscriptionStageS6fTest extends TestCase
{
    use CreatesSubscriptionFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_second_pack_on_same_date_uses_distinct_key_and_retry_does_not_duplicate(): void
    {
        $admin = $this->makeSubAdmin();
        $geo = $this->makeGeoAndStore('S6F1');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea']);
        $slot = $this->makeSubscriptionSlot('Morning');
        $product = $this->makeSubscriptionProduct(null, 'Tomato', UnitOfMeasure::Kilogram);
        $this->makeStoreInventoryForProduct($geo['store'], $product, '10.000', '0.000');

        $ctx = $this->makeDuePackScenario($admin, $cust['user'], $cust['address'], $geo['store'], $slot, $product, 2, 0.5, 'Pack One');
        $service = app(SubscriptionPackOrderService::class);

        $first = $service->generateOrders($ctx['pack'], $admin);
        $this->assertSame(1, $first['created']);

        // Retry in same pack is idempotent.
        $retry = $service->generateOrders($ctx['pack'], $admin);
        $this->assertSame(0, $retry['created']);
        $this->assertSame(1, $retry['already_created']);

        $firstOrder = Order::query()->where('subscription_pack_id', $ctx['pack']->id)->firstOrFail();
        $this->assertStringEndsWith('-p'.$ctx['pack']->id, (string) $firstOrder->placement_idempotency_key);

        $service->cancelPack($ctx['pack'], $admin);

        $secondPack = SubscriptionPack::query()->create([
            'delivery_date' => $ctx['pack']->delivery_date->toDateString(),
            'active_delivery_date' => $ctx['pack']->delivery_date->toDateString(),
            'name' => 'Pack Two',
            'status' => SubscriptionPackStatus::Published,
            'created_by' => $admin->id,
        ]);
        SubscriptionPackItem::query()->create([
            'pack_id' => $secondPack->id,
            'product_id' => $product->id,
            'name_snapshot' => 'Tomato',
            'unit_snapshot' => 'kg',
            'quantity_per_person' => 0.5,
            'unit_price_paise_snapshot' => 4000,
            'mrp_paise_snapshot' => 5000,
            'sort_order' => 0,
        ]);

        $second = $service->generateOrders($secondPack, $admin);
        $this->assertSame(1, $second['created']);

        $secondOrder = Order::query()->where('subscription_pack_id', $secondPack->id)->firstOrFail();
        $this->assertStringEndsWith('-p'.$secondPack->id, (string) $secondOrder->placement_idempotency_key);
        $this->assertNotSame($firstOrder->placement_idempotency_key, $secondOrder->placement_idempotency_key);
    }

    public function test_repair_command_renames_legacy_cancelled_order_key(): void
    {
        $admin = $this->makeSubAdmin();
        $geo = $this->makeGeoAndStore('S6F2');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea']);
        $slot = $this->makeSubscriptionSlot('Morning');
        $product = $this->makeSubscriptionProduct(null, 'Tomato', UnitOfMeasure::Kilogram);
        $ctx = $this->makeDuePackScenario($admin, $cust['user'], $cust['address'], $geo['store'], $slot, $product);

        $legacyKey = sprintf('sub-del-%d-%s', $ctx['sub']->id, $ctx['pack']->delivery_date->toDateString());
        $order = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_status' => OrderStatus::Cancelled,
            'delivery_status' => OrderDeliveryStatus::Cancelled,
            'subscription_pack_id' => $ctx['pack']->id,
            'placement_idempotency_key' => $legacyKey,
        ]);

        $this->artisan('subscriptions:repair-reservations')
            ->assertSuccessful()
            ->expectsOutputToContain('WOULD RENAME');

        $this->assertSame($legacyKey, $order->fresh()->placement_idempotency_key);

        $this->artisan('subscriptions:repair-reservations', ['--apply' => true])
            ->assertSuccessful();

        $this->assertSame($legacyKey.'-cancelled-'.$order->id, $order->fresh()->placement_idempotency_key);
    }

    public function test_single_order_cancel_resets_subscription_delivery_row(): void
    {
        $admin = $this->makeSubAdmin();
        $geo = $this->makeGeoAndStore('S6F3');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea']);
        $slot = $this->makeSubscriptionSlot('Morning');
        $product = $this->makeSubscriptionProduct(null, 'Tomato', UnitOfMeasure::Kilogram);
        $this->makeStoreInventoryForProduct($geo['store'], $product, '10.000', '0.000');

        $ctx = $this->makeDuePackScenario($admin, $cust['user'], $cust['address'], $geo['store'], $slot, $product);
        app(SubscriptionPackOrderService::class)->generateOrders($ctx['pack'], $admin);

        $order = Order::query()->where('subscription_pack_id', $ctx['pack']->id)->firstOrFail();
        app(OrderFulfillmentService::class)->cancelOrder($admin, $order, 'Customer requested');

        $delivery = $ctx['delivery']->fresh();
        $this->assertSame(SubscriptionDeliveryStatus::Scheduled, $delivery->status);
        $this->assertNull($delivery->order_id);
    }
}
