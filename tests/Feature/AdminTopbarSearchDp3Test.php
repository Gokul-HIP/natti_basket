<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\DeliverySlot;
use App\Enums\OrderDeliveryStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Notifications\Bell;
use App\Livewire\Admin\PartnerWorkspace\DeliveryShow;
use App\Services\OrderDeliveryService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\Support\CreatesSubscriptionFixtures;
use Tests\TestCase;

class AdminTopbarSearchDp3Test extends TestCase
{
    use CreatesSubscriptionFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_search_endpoint_requires_login_and_has_throttle_middleware(): void
    {
        $this->getJson(route('admin.search', ['q' => 'ord']))->assertUnauthorized();

        $route = Route::getRoutes()->getByName('admin.search');
        $this->assertNotNull($route);
        $this->assertContains('throttle:60,1', $route->gatherMiddleware());
    }

    public function test_admin_finds_order_by_fragment_customer_name_and_mobile_formats(): void
    {
        $geo = $this->makeGeoAndStore('DP3A');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876543210', 'Karthik Menon');
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);

        $order = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-00062',
        ]);

        // Order code fragment (case-insensitive)
        $this->actingAs($admin)
            ->getJson(route('admin.search', ['q' => 'ord-00062']))
            ->assertOk()
            ->assertJsonFragment(['title' => $order->order_code]);

        // Customer name
        $this->actingAs($admin)
            ->getJson(route('admin.search', ['q' => 'Karthik']))
            ->assertOk()
            ->assertJsonFragment(['title' => $order->order_code]);

        // Mobile formats
        foreach (['+91 98765 43210', '09876543210', '9876543210'] as $mobileQuery) {
            $this->actingAs($admin)
                ->getJson(route('admin.search', ['q' => $mobileQuery]))
                ->assertOk()
                ->assertJsonFragment(['title' => $order->order_code]);
        }
    }

    public function test_customers_and_products_groups_respect_permissions(): void
    {
        $geo = $this->makeGeoAndStore('DP3B');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876500111', 'Meera Searchable');
        $this->makeSubscriptionProduct(null, 'Searchable Broccoli', UnitOfMeasure::Kilogram);

        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $partner = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'No Catalog Rider');

        $adminRes = $this->actingAs($admin)
            ->getJson(route('admin.search', ['q' => 'Searchable']))
            ->assertOk()
            ->json();
        $keys = array_column($adminRes['groups'], 'key');
        $this->assertContains('customers', $keys);
        $this->assertContains('products', $keys);

        $partnerRes = $this->actingAs($partner->user)
            ->getJson(route('admin.search', ['q' => 'Searchable']))
            ->assertOk()
            ->json();
        $partnerKeys = array_column($partnerRes['groups'], 'key');
        $this->assertNotContains('customers', $partnerKeys);
        $this->assertNotContains('products', $partnerKeys);
    }

    public function test_delivery_partner_search_returns_only_own_assigned_orders(): void
    {
        $geo = $this->makeGeoAndStore('DP3C');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876500222', 'Asha Customer');
        $partnerA = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Rider A');
        $partnerB = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Rider B');

        $orderA = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-DP3-MINE',
            'assigned_delivery_partner_id' => $partnerA->id,
            'delivery_status' => OrderDeliveryStatus::PartnerAssigned,
        ]);
        $orderB = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-DP3-OTHER',
            'assigned_delivery_partner_id' => $partnerB->id,
            'delivery_status' => OrderDeliveryStatus::PartnerAssigned,
        ]);

        $res = $this->actingAs($partnerA->user)
            ->getJson(route('admin.search', ['q' => 'NB-ORD-DP3']))
            ->assertOk();

        $res->assertJsonFragment(['title' => $orderA->order_code]);
        $res->assertJsonMissing(['title' => $orderB->order_code]);
    }

    public function test_short_query_and_like_wildcards_are_handled_safely(): void
    {
        $geo = $this->makeGeoAndStore('DP3D');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876500333', 'Wildcard Test');
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-DP3-WILD',
        ]);

        $this->actingAs($admin)
            ->getJson(route('admin.search', ['q' => 'a']))
            ->assertOk()
            ->assertJson(['ok' => true, 'groups' => []]);

        $this->actingAs($admin)
            ->getJson(route('admin.search', ['q' => '%%%___']))
            ->assertOk()
            ->assertJson(['ok' => true, 'groups' => []]);
    }

    public function test_partner_bell_single_mark_read_and_mark_all_read(): void
    {
        $geo = $this->makeGeoAndStore('DP3E');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876500444');
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $partner = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Bell Partner');

        $order1 = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-BELL-1',
            'delivery_status' => OrderDeliveryStatus::StoreAssigned,
        ]);
        $order2 = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-BELL-2',
            'delivery_status' => OrderDeliveryStatus::StoreAssigned,
        ]);

        $service = app(OrderDeliveryService::class);
        $service->assignPartner($admin, $order1, $partner, 'Assign 1');
        $service->assignPartner($admin, $order2, $partner, 'Assign 2');

        $firstNotif = $partner->user->notifications()->latest()->firstOrFail();

        Livewire::actingAs($partner->user)
            ->test(Bell::class)
            ->call('markAsRead', (string) $firstNotif->id);

        $this->assertSame(1, $partner->user->fresh()->unreadNotifications()->count());

        Livewire::actingAs($partner->user)
            ->test(Bell::class)
            ->call('markAllAsRead');

        $this->assertSame(0, $partner->user->fresh()->unreadNotifications()->count());
    }

    public function test_delivery_detail_renders_tel_maps_and_12h_slot(): void
    {
        $geo = $this->makeGeoAndStore('DP3F');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876500555', 'Neha Customer');
        $partner = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Maps Rider');

        $order = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-MAPS-1',
            'assigned_delivery_partner_id' => $partner->id,
            'delivery_status' => OrderDeliveryStatus::PartnerAssigned,
            'scheduled_delivery_date' => Carbon::now('Asia/Kolkata')->addDay()->toDateString(),
            'delivery_slot' => DeliverySlot::Morning,
        ]);

        Livewire::actingAs($partner->user)
            ->test(DeliveryShow::class, ['delivery' => $order->order_code])
            ->assertSee('tel:+919876500555', false)
            ->assertSee('https://www.google.com/maps/search/?api=1&amp;query=', false)
            ->assertSee('7:00 AM – 10:00 AM');
    }
}
