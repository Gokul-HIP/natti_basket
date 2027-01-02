<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderReservationStatus;
use App\Enums\OrderStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Orders\Show as OrderShow;
use App\Livewire\Admin\PartnerWorkspace\DeliveryShow;
use App\Models\OrderStatusNote;
use App\Services\SubscriptionOrderItemService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\CreatesSubscriptionFixtures;
use Tests\TestCase;

class OrderStatusNotesOu1Test extends TestCase
{
    use CreatesSubscriptionFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_checkbox_single_select_stores_note_only_when_entered_and_hidden_from_partner(): void
    {
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $geo = $this->makeGeoAndStore('OU1N');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876555003', 'Notes Customer');
        $partner = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Notes Rider');

        $product = $this->makeSubscriptionProduct(null, 'OU1 Beans', UnitOfMeasure::Kilogram, 6000, 7000);
        $package = $this->makeProductPackageForProduct($product, '1.000', 6000, 7000);
        $this->makeStoreInventoryForProduct($geo['store'], $product, '10.000', '0.000');

        $order = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-SUB-OU1N',
            'order_status' => OrderStatus::Confirmed,
            'delivery_status' => OrderDeliveryStatus::PartnerAssigned,
            'assigned_delivery_partner_id' => $partner->id,
            'reservation_status' => OrderReservationStatus::Unreserved,
        ]);

        // Add product so Confirmed -> Packing is allowed
        $order = app(SubscriptionOrderItemService::class)->addItem($admin, $order, $product->id, $package->id, 1.0);

        // Toggle on/off updates Update status button wire:key & disabled attribute immediately
        $lw = Livewire::actingAs($admin)
            ->test(OrderShow::class, ['order' => $order])
            ->assertSee('btn-update-status-off', false)
            ->call('toggleNextStatus', 'packing')
            ->assertSet('selectedNextStatus', 'packing')
            ->assertSee('btn-update-status-on', false);

        $lw->call('toggleNextStatus', 'packing')
            ->assertSet('selectedNextStatus', '')
            ->assertSee('btn-update-status-off', false);

        // Transition WITHOUT note -> no OrderStatusNote row created
        $lw->call('toggleNextStatus', 'packing')
            ->assertSet('selectedNextStatus', 'packing')
            ->assertSee('btn-update-status-on', false)
            ->set('statusNote', '   ')
            ->call('updateStatusWithNote')
            ->assertHasNoErrors();

        $this->assertSame(OrderStatus::Packing, $order->fresh()->order_status);
        $this->assertSame(0, OrderStatusNote::query()->where('order_id', $order->id)->count());

        // Transition WITH note -> OrderStatusNote row created & shown below panel
        Livewire::actingAs($admin)
            ->test(OrderShow::class, ['order' => $order->fresh()])
            ->call('toggleNextStatus', 'ready_for_dispatch')
            ->set('statusNote', 'Crates double-checked before handover')
            ->call('updateStatusWithNote')
            ->assertHasNoErrors()
            ->assertSee('Crates double-checked before handover')
            ->assertSee('Packing')
            ->assertSee('Ready For Dispatch');

        $this->assertSame(OrderStatus::ReadyForDispatch, $order->fresh()->order_status);
        $this->assertSame(1, OrderStatusNote::query()->where('order_id', $order->id)->count());

        // Partner MUST never see internal status notes
        Livewire::actingAs($partner->user)
            ->test(DeliveryShow::class, ['delivery' => $order->order_code])
            ->assertDontSee('Crates double-checked before handover');
    }

    public function test_empty_subscription_order_blocks_transition_beyond_confirmed(): void
    {
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $geo = $this->makeGeoAndStore('OU1E');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876555004', 'Empty Customer');

        $order = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-SUB-OU1E',
            'order_status' => OrderStatus::Confirmed,
            'delivery_status' => OrderDeliveryStatus::StoreAssigned,
        ]);

        Livewire::actingAs($admin)
            ->test(OrderShow::class, ['order' => $order])
            ->assertSee('Add products first')
            ->call('toggleNextStatus', 'packing')
            ->call('updateStatusWithNote')
            ->assertHasErrors(['status']);

        $this->assertSame(OrderStatus::Confirmed, $order->fresh()->order_status);
    }
}
