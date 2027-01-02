<?php

namespace Tests\Feature;

use App\Enums\AdminNotificationType;
use App\Enums\AdminRole;
use App\Enums\DeliveryFailureReason;
use App\Enums\DeliverySlot;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderReservationStatus;
use App\Enums\OrderStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\PartnerWorkspace\DeliveryShow;
use App\Models\OrderItem;
use App\Services\InventoryService;
use App\Services\OrderDeliveryService;
use App\Support\MapsLink;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Support\CreatesSubscriptionFixtures;
use Tests\TestCase;

class DeliveryPartnerDp6Test extends TestCase
{
    use CreatesSubscriptionFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function makeFailedOrderWithPartner(string $tag, bool $withPartner = true): array
    {
        $geo = $this->makeGeoAndStore($tag);
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+9198765'.rand(10000, 99999), 'Asha Rao');
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $partnerA = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Raju Rider');
        $partnerB = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Other Rider');

        $product = $this->makeSubscriptionProduct(null, 'Tomato', UnitOfMeasure::Kilogram, 4000, 5000);
        $pkg = $this->makeProductPackageForProduct($product, '1.000', 4000, 5000);
        $this->makeStoreInventoryForProduct($geo['store'], $product, '20.000');

        $order = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-'.$tag,
            'assigned_delivery_partner_id' => $withPartner ? $partnerA->id : null,
            'order_status' => OrderStatus::ReadyForDispatch,
            'delivery_status' => $withPartner ? OrderDeliveryStatus::PartnerAssigned : OrderDeliveryStatus::StoreAssigned,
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

        if ($withPartner) {
            app(InventoryService::class)->reserveOrderInventory($admin, $order->fresh(['items']), $geo['store']);
            app(OrderDeliveryService::class)->dispatchOrder($admin, $order->fresh());
            app(OrderDeliveryService::class)->markDeliveryFailed($admin, $order->fresh(), DeliveryFailureReason::CustomerUnavailable, 'No answer');
        } else {
            $order->update(['delivery_status' => OrderDeliveryStatus::DeliveryFailed]);
        }

        return compact('geo', 'cust', 'admin', 'partnerA', 'partnerB', 'order');
    }

    public function test_reattempt_notifies_assigned_partner_once_per_attempt_and_clears_on_open(): void
    {
        $fx = $this->makeFailedOrderWithPartner('DP6A');
        $service = app(OrderDeliveryService::class);

        $service->reattemptDelivery($fx['admin'], $fx['order']->fresh(), 'Try 2');

        $reattemptNotifs = $fx['partnerA']->user->fresh()->notifications()->get()->filter(
            fn ($n): bool => ($n->data['type'] ?? '') === AdminNotificationType::DeliveryReattempt->value
        );
        $this->assertCount(1, $reattemptNotifs);
        $this->assertSame('Delivery reattempt', $reattemptNotifs->first()->data['title']);
        $this->assertStringContainsString('7:00 AM – 10:00 AM', $reattemptNotifs->first()->data['message']);
        $this->assertSame(0, $fx['partnerB']->user->fresh()->notifications()->count());

        // Alert appears on partner dashboard
        Livewire::actingAs($fx['partnerA']->user)
            ->test(Dashboard::class)
            ->assertSee('Reattempt · deliver again');

        // Opening delivery acknowledges it
        Livewire::actingAs($fx['partnerA']->user)
            ->test(DeliveryShow::class, ['delivery' => $fx['order']->order_code]);
        $this->assertSame(0, $fx['partnerA']->user->fresh()->unreadNotifications()->count());

        // Second distinct failure + reattempt notifies a second time
        $service->markDeliveryFailed($fx['admin'], $fx['order']->fresh(), DeliveryFailureReason::CustomerUnavailable, 'Still out');
        $service->reattemptDelivery($fx['admin'], $fx['order']->fresh(), 'Try 3');

        $reattemptNotifs2 = $fx['partnerA']->user->fresh()->notifications()->get()->filter(
            fn ($n): bool => ($n->data['type'] ?? '') === AdminNotificationType::DeliveryReattempt->value
        );
        $this->assertCount(2, $reattemptNotifs2);
    }

    public function test_return_to_store_notifies_assigned_partner_with_store_name(): void
    {
        $fx = $this->makeFailedOrderWithPartner('DP6B');
        $service = app(OrderDeliveryService::class);

        $service->initiateReturnToStore($fx['admin'], $fx['order']->fresh(), 'Return');
        // Retry must not duplicate or create a second return notification
        try {
            $service->initiateReturnToStore($fx['admin'], $fx['order']->fresh(), 'Retry');
        } catch (\Illuminate\Validation\ValidationException) {
            // Expected once status transitions from delivery_failed to return_to_store.
        }

        $returnNotifs = $fx['partnerA']->user->fresh()->notifications()->get()->filter(
            fn ($n): bool => ($n->data['type'] ?? '') === AdminNotificationType::DeliveryReturnToStore->value
        );
        $this->assertCount(1, $returnNotifs);
        $this->assertSame('Return to store', $returnNotifs->first()->data['title']);
        $this->assertStringContainsString($fx['geo']['store']->name, $returnNotifs->first()->data['message']);
        $this->assertSame(0, $fx['partnerB']->user->fresh()->notifications()->count());

        Livewire::actingAs($fx['partnerA']->user)
            ->test(Dashboard::class)
            ->assertSee('Return to store');
    }

    public function test_reattempt_and_return_without_partner_send_no_notification_and_do_not_throw(): void
    {
        $fx = $this->makeFailedOrderWithPartner('DP6C', withPartner: false);
        $service = app(OrderDeliveryService::class);

        $service->reattemptDelivery($fx['admin'], $fx['order']->fresh(), 'No partner');
        $this->assertSame(0, $fx['partnerA']->user->fresh()->notifications()->count());

        $fx['order']->fresh()->update(['delivery_status' => OrderDeliveryStatus::DeliveryFailed]);
        $service->initiateReturnToStore($fx['admin'], $fx['order']->fresh(), 'No partner return');
        $this->assertSame(0, $fx['partnerA']->user->fresh()->notifications()->count());
    }

    public function test_partner_delivery_page_has_no_whatsapp_location_link(): void
    {
        $geo = $this->makeGeoAndStore('DP6D');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876588001', 'Asha Rao');
        $partner = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Raju Rider');

        // Even with a thin/approximate address, partner must have no direct WhatsApp link.
        $thinOrder = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-DP6-THIN',
            'assigned_delivery_partner_id' => $partner->id,
            'delivery_status' => OrderDeliveryStatus::PartnerAssigned,
            'delivery_address_snapshot' => [
                'recipient_name' => 'Asha Rao',
                'phone' => '+91 98765 88001',
                'address_line_1' => '23',
                'area_name' => 'Indiranagar',
                'city_name' => 'Bengaluru',
                'pincode' => '560038',
            ],
        ]);
        Livewire::actingAs($partner->user)
            ->test(DeliveryShow::class, ['delivery' => $thinOrder->order_code])
            ->assertDontSee('Ask for location on WhatsApp')
            ->assertDontSee('wa.me', false);
    }
}
