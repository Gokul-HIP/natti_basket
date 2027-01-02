<?php

namespace Tests\Feature;

use App\Enums\AdminNotificationType;
use App\Enums\AdminRole;
use App\Enums\DeliverySlot;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderItemLineType;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\Notifications\Bell;
use App\Livewire\Admin\PartnerWorkspace\DeliveryShow;
use App\Models\OrderItem;
use App\Models\ProductImage;
use App\Services\AdminDashboardMetricsService;
use App\Services\OrderDeliveryService;
use App\Services\SubscriptionPackOrderService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Support\CreatesSubscriptionFixtures;
use Tests\TestCase;

class DeliveryPartnerDashboardDp1Test extends TestCase
{
    use CreatesSubscriptionFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_partner_dashboard_shows_only_own_orders_and_hides_company_widgets(): void
    {
        $geo = $this->makeGeoAndStore('DP1A');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876540001');
        $partnerA = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Partner A');
        $partnerB = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Partner B');

        $orderA = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-DP1-AAA',
            'assigned_delivery_partner_id' => $partnerA->id,
            'delivery_status' => OrderDeliveryStatus::PartnerAssigned,
            'scheduled_delivery_date' => Carbon::now('Asia/Kolkata')->toDateString(),
            'delivery_slot' => DeliverySlot::Morning,
        ]);

        $orderB = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-DP1-BBB',
            'assigned_delivery_partner_id' => $partnerB->id,
            'delivery_status' => OrderDeliveryStatus::PartnerAssigned,
            'scheduled_delivery_date' => Carbon::now('Asia/Kolkata')->toDateString(),
            'delivery_slot' => DeliverySlot::Evening,
        ]);

        Livewire::actingAs($partnerA->user)
            ->test(Dashboard::class)
            ->assertSee($orderA->order_code)
            ->assertDontSee($orderB->order_code)
            ->assertSee('Assigned to me')
            ->assertSee('Not enough data yet')
            ->assertSee('7:00 AM – 10:00 AM')
            ->assertDontSee('Total Customers')
            ->assertDontSee('Low Stock Products')
            ->assertDontSee('Active Riders')
            ->assertDontSee('Top-Selling Farm Fresh Produce')
            ->assertDontSee('Active Delivery Partners');
    }

    public function test_admin_dashboard_keeps_company_widgets(): void
    {
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);

        Livewire::actingAs($admin)
            ->test(Dashboard::class)
            ->assertSee('Total Customers')
            ->assertSee('Low Stock Products')
            ->assertSee('Top-Selling Farm Fresh Produce')
            ->assertSee('Revenue & Order Overview');
    }

    public function test_manual_assignment_reassignment_and_unassign_notifications_are_idempotent(): void
    {
        $geo = $this->makeGeoAndStore('DP1B');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876540002');
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $partnerA = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Rider One');
        $partnerB = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Rider Two');

        $order = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-DP1-NOTIF',
            'order_status' => OrderStatus::ReadyForDispatch,
            'delivery_status' => OrderDeliveryStatus::StoreAssigned,
            'payment_status' => OrderPaymentStatus::Paid,
            'delivery_slot' => DeliverySlot::Morning,
        ]);

        $deliveryService = app(OrderDeliveryService::class);
        $deliveryService->assignPartner($admin, $order, $partnerA, 'Manual assign');
        // Retry with same partner must NOT duplicate notification
        $deliveryService->assignPartner($admin, $order->fresh(), $partnerA, 'Retry assign');

        $partnerANotifs = $partnerA->user->notifications()->get();
        $this->assertCount(1, $partnerANotifs);
        $this->assertSame('New delivery assigned', $partnerANotifs->first()->data['title']);
        $this->assertStringContainsString('NB-ORD-DP1-NOTIF', $partnerANotifs->first()->data['message']);
        $this->assertStringContainsString('7:00 AM – 10:00 AM', $partnerANotifs->first()->data['message']);

        // Reassign to Partner B -> Partner A gets unassigned notification, Partner B gets assigned notification
        $deliveryService->assignPartner($admin, $order->fresh(), $partnerB, 'Reassign');

        $this->assertCount(2, $partnerA->user->notifications()->get());
        $this->assertTrue(
            $partnerA->user->notifications()->get()->contains(
                fn ($n): bool => ($n->data['title'] ?? '') === 'Delivery unassigned'
            )
        );
        $this->assertCount(1, $partnerB->user->notifications()->get());
        $this->assertSame('New delivery assigned', $partnerB->user->notifications()->first()->data['title']);
    }

    public function test_subscription_auto_assign_sends_notification_once(): void
    {
        $geo = $this->makeGeoAndStore('DP1C');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876540003');
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $partner = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Auto Rider');

        $order = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-SUB-DP1-AUTO',
            'order_status' => OrderStatus::ReadyForDispatch,
            'delivery_status' => OrderDeliveryStatus::StoreAssigned,
            'payment_status' => OrderPaymentStatus::Paid,
            'delivery_slot' => DeliverySlot::Morning,
        ]);

        $packService = app(SubscriptionPackOrderService::class);
        $packService->autoAssignPartner($order, $geo['store'], $geo['serviceArea'], $admin);
        // Retry should return null and not duplicate
        $packService->autoAssignPartner($order->fresh(), $geo['store'], $geo['serviceArea'], $admin);

        $notifs = $partner->user->notifications()->get();
        $this->assertCount(1, $notifs);
        $this->assertSame('New delivery assigned', $notifs->first()->data['title']);
        $this->assertStringContainsString('NB-SUB-DP1-AUTO', $notifs->first()->data['message']);
    }

    public function test_bell_shows_only_own_notifications_and_mark_all_read_works(): void
    {
        $geo = $this->makeGeoAndStore('DP1D');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876540004');
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $partnerA = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Bell A');
        $partnerB = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Bell B');

        $orderA = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-BELL-A',
            'delivery_status' => OrderDeliveryStatus::StoreAssigned,
        ]);
        $orderB = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-BELL-B',
            'delivery_status' => OrderDeliveryStatus::StoreAssigned,
        ]);

        $service = app(OrderDeliveryService::class);
        $service->assignPartner($admin, $orderA, $partnerA, 'Assign A');
        $service->assignPartner($admin, $orderB, $partnerB, 'Assign B');

        Livewire::actingAs($partnerA->user)
            ->test(Bell::class)
            ->assertSee('NB-ORD-BELL-A')
            ->assertDontSee('NB-ORD-BELL-B')
            ->call('markAllAsRead');

        $this->assertSame(0, $partnerA->user->unreadNotifications()->count());
        $this->assertSame(1, $partnerB->user->unreadNotifications()->count());
    }

    public function test_create_order_button_hidden_for_partner_and_shown_for_admin(): void
    {
        $geo = $this->makeGeoAndStore('DP1E');
        $partner = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Header Rider');
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);

        $partnerPage = $this->actingAs($partner->user)->get(route('admin.dashboard'));
        $partnerPage->assertOk();
        $partnerPage->assertDontSee('Create Order');

        $adminPage = $this->actingAs($admin)->get(route('admin.dashboard'));
        $adminPage->assertOk();
        $adminPage->assertSee('Create Order');
    }

    public function test_delivery_detail_renders_thumbnails_and_clean_quantities(): void
    {
        $geo = $this->makeGeoAndStore('DP1F');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876540005');
        $partner = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Detail Rider');
        $product = $this->makeSubscriptionProduct(null, 'Sambar Onion', UnitOfMeasure::Kilogram, 4000, 5000);
        ProductImage::query()->create([
            'product_id' => $product->id,
            'path' => 'catalogue/products/sambar-onion.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 1024,
            'is_primary' => true,
            'display_order' => 0,
        ]);

        $order = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-DETAIL-1',
            'assigned_delivery_partner_id' => $partner->id,
            'delivery_status' => OrderDeliveryStatus::PartnerAssigned,
        ]);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'line_type' => OrderItemLineType::LegacyProduct,
            'product_id' => $product->id,
            'product_name_snapshot' => 'Sambar Onion (Shallots)',
            'package_label_snapshot' => '0.25 kg',
            'unit_quantity_snapshot' => 0,
            'unit_of_measure_snapshot' => 'kg',
            'unit_price_paise' => 4000,
            'quantity' => 11,
            'line_subtotal_paise' => 44000,
        ]);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'line_type' => OrderItemLineType::WeeklyBasket,
            'product_name_snapshot' => 'Family Week Routine',
            'unit_price_paise' => 50000,
            'quantity' => 1,
            'line_subtotal_paise' => 50000,
        ]);

        Livewire::actingAs($partner->user)
            ->test(DeliveryShow::class, ['delivery' => $order->order_code])
            ->assertSee('catalogue/products/sambar-onion.jpg')
            ->assertSee('0.25 kg')
            ->assertSee('× 11')
            ->assertDontSee('x 11.000')
            ->assertSee('Basket')
            ->assertSee('× 1')
            ->assertDontSee('( )');
    }
}
