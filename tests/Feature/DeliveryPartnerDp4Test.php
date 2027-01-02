<?php

namespace Tests\Feature;

use App\Enums\AdminNotificationType;
use App\Enums\AdminRole;
use App\Enums\DeliverySlot;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderReservationStatus;
use App\Enums\OrderStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Deliveries\Index as DeliveriesIndex;
use App\Livewire\Admin\Notifications\Bell;
use App\Livewire\Admin\PartnerWorkspace\DeliveryShow;
use App\Models\OrderItem;
use App\Services\InventoryService;
use App\Services\OrderDeliveryService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Support\CreatesSubscriptionFixtures;
use Tests\TestCase;

class DeliveryPartnerDp4Test extends TestCase
{
    use CreatesSubscriptionFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_out_for_delivery_notifies_only_assigned_partner_once(): void
    {
        $geo = $this->makeGeoAndStore('DP4A');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876511001', 'Riya');
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $partnerA = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Rider A');
        $partnerB = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Rider B');

        $product = $this->makeSubscriptionProduct(null, 'Tomato', UnitOfMeasure::Kilogram, 4000, 5000);
        $pkg = $this->makeProductPackageForProduct($product, '1.000', 4000, 5000);
        $this->makeStoreInventoryForProduct($geo['store'], $product, '20.000');

        $order = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-DP4-OFD',
            'assigned_delivery_partner_id' => $partnerA->id,
            'order_status' => OrderStatus::ReadyForDispatch,
            'delivery_status' => OrderDeliveryStatus::PartnerAssigned,
            'payment_status' => OrderPaymentStatus::Paid,
            'reservation_status' => OrderReservationStatus::Reserved,
            'delivery_slot' => DeliverySlot::Morning,
            'scheduled_delivery_date' => Carbon::now('Asia/Kolkata')->toDateString(),
        ]);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_package_id' => $pkg->id,
            'product_name_snapshot' => 'Tomato',
            'package_label_snapshot' => '1 kg',
            'unit_quantity_snapshot' => 1,
            'unit_of_measure_snapshot' => 'kg',
            'unit_price_paise' => 4000,
            'quantity' => 1,
            'line_subtotal_paise' => 4000,
        ]);

        app(InventoryService::class)->reserveOrderInventory($admin, $order->fresh(['items']), $geo['store']);

        app(OrderDeliveryService::class)->dispatchOrder($admin, $order->fresh());

        $partnerANotifs = $partnerA->user->fresh()->notifications()->get();
        $ofdNotifs = $partnerANotifs->filter(
            fn ($n): bool => ($n->data['type'] ?? '') === AdminNotificationType::DeliveryOutForDelivery->value
        );

        $this->assertCount(1, $ofdNotifs);
        $this->assertSame('Out for delivery', $ofdNotifs->first()->data['title']);
        $this->assertStringContainsString('NB-ORD-DP4-OFD', $ofdNotifs->first()->data['message']);
        $this->assertStringContainsString('7:00 AM – 10:00 AM', $ofdNotifs->first()->data['message']);
        $this->assertStringContainsString('Please pick it up.', $ofdNotifs->first()->data['message']);
        $this->assertSame(0, $partnerB->user->fresh()->notifications()->count());

        // Opening the delivery detail acknowledges the out-for-delivery notification.
        Livewire::actingAs($partnerA->user)->test(DeliveryShow::class, ['delivery' => $order->order_code]);
        $this->assertSame(0, $partnerA->user->fresh()->unreadNotifications()->count());
    }

    public function test_bell_has_single_mark_all_button_and_stop_propagation_hooks(): void
    {
        $geo = $this->makeGeoAndStore('DP4B');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876511002');
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $partner = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Bell Rider');

        $order = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-DP4-BELL',
            'delivery_status' => OrderDeliveryStatus::StoreAssigned,
        ]);

        app(OrderDeliveryService::class)->assignPartner($admin, $order, $partner, 'Assign');

        $html = Livewire::actingAs($partner->user)->test(Bell::class)->html();

        $this->assertSame(1, substr_count($html, 'data-testid="admin-notifications-mark-all-read"'));
        $this->assertStringContainsString('wire:click.stop="markAsRead(', $html);
        $this->assertStringContainsString('@click.stop', $html);
        $this->assertStringContainsString('composedPath()', $html);
    }

    public function test_partner_deliveries_index_hides_store_and_partner_columns_and_scopes_rows(): void
    {
        $geo = $this->makeGeoAndStore('DP4C');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876511003');
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $partnerA = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Del Rider A');
        $partnerB = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Del Rider B');

        $mine = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-DP4-MINE',
            'assigned_delivery_partner_id' => $partnerA->id,
            'delivery_status' => OrderDeliveryStatus::PartnerAssigned,
            'delivery_slot' => DeliverySlot::Morning,
            'scheduled_delivery_date' => Carbon::now('Asia/Kolkata')->toDateString(),
        ]);

        $other = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-DP4-OTHER',
            'assigned_delivery_partner_id' => $partnerB->id,
            'delivery_status' => OrderDeliveryStatus::PartnerAssigned,
        ]);

        Livewire::actingAs($partnerA->user)
            ->test(DeliveriesIndex::class)
            ->assertSee($mine->order_code)
            ->assertDontSee($other->order_code)
            ->assertSee('Delivery date &amp; slot', false)
            ->assertDontSee('Assigned Store')
            ->assertDontSee('Delivery Partner');

        Livewire::actingAs($admin)
            ->test(DeliveriesIndex::class)
            ->assertSee('Assigned Store')
            ->assertSee('Delivery Partner');
    }

    public function test_delivery_detail_has_sticky_wrapper_inside_stretched_grid_cell(): void
    {
        $geo = $this->makeGeoAndStore('DP4D');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876511004');
        $partner = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Sticky Rider');

        $order = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-DP4-STICKY',
            'assigned_delivery_partner_id' => $partner->id,
            'delivery_status' => OrderDeliveryStatus::PartnerAssigned,
        ]);

        $html = Livewire::actingAs($partner->user)
            ->test(DeliveryShow::class, ['delivery' => $order->order_code])
            ->html();

        $this->assertStringContainsString('lg:sticky lg:top-20', $html);
        $this->assertStringNotContainsString('lg:grid-cols-2 items-start', $html);
    }
}
