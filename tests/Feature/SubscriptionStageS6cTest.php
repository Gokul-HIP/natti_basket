<?php

namespace Tests\Feature;

use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderItemLineType;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\SubscriptionPackResultStatus;
use App\Enums\SubscriptionPackStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Subscriptions\PacksIndex;
use App\Livewire\Admin\Subscriptions\PacksShow;
use App\Models\Order;
use App\Models\SubscriptionPack;
use App\Models\SubscriptionPackItem;
use App\Services\SubscriptionPackOrderService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\CreatesSubscriptionFixtures;
use Tests\TestCase;

class SubscriptionStageS6cTest extends TestCase
{
    use CreatesSubscriptionFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_pack_order_creation_populates_all_required_order_and_item_columns(): void
    {
        $admin = $this->makeSubAdmin();
        $geo = $this->makeGeoAndStore('S6C1');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea']);
        $slot = $this->makeSubscriptionSlot('Morning');
        $product = $this->makeSubscriptionProduct(null, 'Tomato', UnitOfMeasure::Kilogram);
        $this->makeStoreInventoryForProduct($geo['store'], $product, '10.000', '0.000');

        $ctx = $this->makeDuePackScenario($admin, $cust['user'], $cust['address'], $geo['store'], $slot, $product, 2, 0.5, 'Test Pack');

        $res = app(SubscriptionPackOrderService::class)->generateOrders($ctx['pack'], $admin);
        $this->assertSame(1, $res['created']);
        $this->assertSame(0, $res['needs_attention']);

        $order = Order::query()->with('items')->where('subscription_pack_id', $ctx['pack']->id)->firstOrFail();
        $this->assertTrue($order->is_subscription);
        $this->assertSame($geo['store']->id, $order->assigned_store_id);
        $this->assertSame($geo['serviceArea']->id, $order->service_area_id);
        $this->assertSame(OrderStatus::Confirmed, $order->order_status);
        $this->assertSame(OrderPaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderDeliveryStatus::StoreAssigned, $order->delivery_status);
        $this->assertSame(0, $order->payable_amount_paise);
        $this->assertSame('subscription', $order->source_channel);
        $this->assertNotEmpty($order->order_code);
        $this->assertNotNull($order->scheduled_delivery_date);

        $item = $order->items->firstOrFail();
        $this->assertSame(OrderItemLineType::LegacyProduct, $item->line_type);
        $this->assertSame(1, $item->unit_quantity_snapshot);
        $this->assertSame('kg', $item->unit_of_measure_snapshot);
        $this->assertSame(1.0, (float) $item->quantity);

        $result = $ctx['pack']->results()->where('subscription_id', $ctx['sub']->id)->firstOrFail();
        $this->assertSame(SubscriptionPackResultStatus::Created, $result->status);
    }

    public function test_piece_units_require_whole_numbers_on_pack_create_and_order_generation(): void
    {
        $this->assertTrue(SubscriptionPackOrderService::isPieceUnit('piece'));
        $this->assertTrue(SubscriptionPackOrderService::isPieceUnit('bunch'));
        $this->assertFalse(SubscriptionPackOrderService::isPieceUnit('kg'));
        $this->assertFalse(SubscriptionPackOrderService::isPieceUnit('g'));

        $admin = $this->makeSubAdmin();
        $product = $this->makeSubscriptionProduct(null, 'Coconut', UnitOfMeasure::Piece, 3000, 3500);

        Livewire::actingAs($admin)
            ->test(PacksIndex::class)
            ->call('addProduct', $product->id)
            ->assertSet('packItems.0.quantity_per_person', '1')
            ->set('packItems.0.quantity_per_person', '1.5')
            ->call('publishPack')
            ->assertHasErrors(['packItems']);

        $tomorrow = CarbonImmutable::now('Asia/Kolkata')->startOfDay()->addDay();
        $pack = SubscriptionPack::query()->create([
            'delivery_date' => $tomorrow->toDateString(),
            'active_delivery_date' => $tomorrow->toDateString(),
            'name' => 'Fractional Piece Pack',
            'status' => SubscriptionPackStatus::Published,
            'created_by' => $admin->id,
        ]);

        SubscriptionPackItem::query()->create([
            'pack_id' => $pack->id,
            'product_id' => $product->id,
            'name_snapshot' => 'Coconut',
            'unit_snapshot' => 'piece',
            'quantity_per_person' => 0.5,
            'unit_price_paise_snapshot' => 3000,
            'mrp_paise_snapshot' => 3500,
            'sort_order' => 0,
        ]);

        $this->assertTrue(SubscriptionPackOrderService::hasFractionalPieceItem($pack));

        Livewire::actingAs($admin)
            ->test(PacksShow::class, ['pack' => $pack])
            ->assertSee('Piece items need whole numbers');

        $this->expectException(ValidationException::class);
        app(SubscriptionPackOrderService::class)->generateOrders($pack, $admin);
    }
}
