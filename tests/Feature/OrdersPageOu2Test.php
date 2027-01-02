<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\SubscriptionDeliveryGenerationStatus;
use App\Enums\SubscriptionDeliveryStatus;
use App\Enums\SubscriptionStatus;
use App\Livewire\Admin\Orders\Index as OrdersIndex;
use App\Models\Subscription;
use App\Models\SubscriptionDelivery;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Support\CreatesSubscriptionFixtures;
use Tests\TestCase;

class OrdersPageOu2Test extends TestCase
{
    use CreatesSubscriptionFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_date_filters_presets_status_cards_and_clear_filters(): void
    {
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $geo = $this->makeGeoAndStore('OU2A');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876511001', 'Filter Customer');

        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        $tomorrow = $today->addDay();

        $ordToday = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-OU2-TODAY',
            'is_subscription' => false,
            'order_status' => OrderStatus::Confirmed,
            'scheduled_delivery_date' => $tomorrow->toDateString(),
            'created_at' => $today->setTime(10, 0),
        ]);
        $ordOld = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-OU2-OLD',
            'is_subscription' => false,
            'order_status' => OrderStatus::Completed,
            'scheduled_delivery_date' => $today->subDays(5)->toDateString(),
            'created_at' => $today->subDays(5)->setTime(10, 0),
        ]);
        // Force created_at on ordOld because Eloquent timestamps may overwrite on create
        $ordOld->forceFill(['created_at' => $today->subDays(5)->setTime(10, 0)])->saveQuietly();
        $ordToday->forceFill(['created_at' => $today->setTime(10, 0)])->saveQuietly();

        // Preset Today with date_by=order shows only NB-OU2-TODAY and total count = 1
        Livewire::actingAs($admin)
            ->test(OrdersIndex::class)
            ->call('setDatePreset', 'today')
            ->assertSet('dateFrom', $today->toDateString())
            ->assertSet('dateTo', $today->toDateString())
            ->assertSee('NB-OU2-TODAY')
            ->assertDontSee('NB-OU2-OLD')
            ->assertViewHas('totalOrders', 1);

        // Date by delivery + Tomorrow shows NB-OU2-TODAY
        Livewire::actingAs($admin)
            ->test(OrdersIndex::class)
            ->set('dateBy', 'delivery')
            ->call('setDatePreset', 'tomorrow')
            ->assertSee('NB-OU2-TODAY')
            ->assertDontSee('NB-OU2-OLD')
            ->assertViewHas('totalOrders', 1);

        // Clicking Completed status card filters to completed orders
        Livewire::actingAs($admin)
            ->test(OrdersIndex::class)
            ->call('filterByOrderStatus', OrderStatus::Completed->value)
            ->assertSee('NB-OU2-OLD')
            ->assertDontSee('NB-OU2-TODAY')
            ->call('clearFilters')
            ->assertSet('orderStatus', '')
            ->assertSet('dateFrom', '')
            ->assertSet('dateTo', '')
            ->assertSee('NB-OU2-TODAY')
            ->assertSee('NB-OU2-OLD');
    }

    public function test_subscription_strip_retry_button_visibility_and_permission_gate(): void
    {
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $geo = $this->makeGeoAndStore('OU2R');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876511002', 'Retry Customer');
        $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Retry Rider');
        $slot = $this->makeSubscriptionSlot('Morning-OU2R');
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();

        $sub = Subscription::query()->create([
            'user_id' => $cust['user']->id,
            'customer_name' => 'Retry Customer',
            'customer_phone' => '+919876511002',
            'customer_address_id' => $cust['address']->id,
            'address_snapshot' => ['recipient_name' => 'Retry Customer', 'address_line_1' => '12 Main'],
            'members' => 1,
            'delivery_slot_id' => $slot->id,
            'plan_days' => 2,
            'price_amount_paise' => 100000,
            'delivery_charge_amount_paise' => 0,
            'total_amount_paise' => 100000,
            'start_date' => $today->toDateString(),
            'status' => SubscriptionStatus::Active,
            'auto_renew' => false,
            'payment_provider' => 'razorpay',
            'payment_reference' => 'pay_ou2r_'.uniqid(),
            'payment_status' => 'paid',
            'paid_at' => $today,
            'local_store_id' => $geo['store']->id,
            'assignment_mode' => 'automatic',
        ]);
        SubscriptionDelivery::query()->create([
            'subscription_id' => $sub->id,
            'delivery_date' => $today->toDateString(),
            'status' => SubscriptionDeliveryStatus::Scheduled,
            'generation_status' => SubscriptionDeliveryGenerationStatus::Pending,
        ]);

        // Admin with subscriptions.manage sees problem strip + "Retry creating orders (1)"
        Livewire::actingAs($admin)
            ->test(OrdersIndex::class)
            ->assertSee('data-state="problem"', false)
            ->assertSee('Retry creating orders (1)')
            ->call('retrySubscriptionOrders')
            ->assertDispatched('naati-toast')
            ->assertSee('data-state="ok"', false)
            ->assertDontSee('orders-retry-subscriptions-btn', false);

        // Viewer with orders.view ONLY (no subscriptions.manage) never sees the strip or retry button
        $ordersOnly = User::factory()->create();
        Permission::findOrCreate('orders.view', 'web');
        $ordersOnly->givePermissionTo('orders.view');
        Livewire::actingAs($ordersOnly)
            ->test(OrdersIndex::class)
            ->assertDontSee('subscription-today-strip', false)
            ->assertDontSee('orders-retry-subscriptions-btn', false);
    }

    public function test_quick_views_filter_bar_order_and_bell_tab_switch(): void
    {
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $geo = $this->makeGeoAndStore('OU3Q');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876511003', 'Quick Customer');
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        $tomorrow = $today->addDay();

        // Normal order today
        $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-OU3-TODAY',
            'is_subscription' => false,
            'order_status' => OrderStatus::Confirmed,
            'scheduled_delivery_date' => $today->toDateString(),
        ]);
        // Subscription order tomorrow
        $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-OU3-TOM-SUB',
            'is_subscription' => true,
            'order_status' => OrderStatus::Confirmed,
            'scheduled_delivery_date' => $tomorrow->toDateString(),
        ]);
        // Cancelled order today -> excluded from count
        $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-OU3-CANCEL',
            'is_subscription' => false,
            'order_status' => OrderStatus::Cancelled,
            'scheduled_delivery_date' => $today->toDateString(),
        ]);

        Livewire::actingAs($admin)
            ->test(OrdersIndex::class)
            ->assertSee('Deliveries today (1)')
            ->assertSee('Deliveries tomorrow (1)')
            ->assertDontSee('All Order Statuses')
            ->call('setQuickView', 'tomorrow')
            ->assertSet('dateBy', 'delivery')
            ->assertSet('dateFrom', $tomorrow->toDateString())
            ->assertSet('dateTo', $tomorrow->toDateString())
            ->assertSee('NB-OU3-TOM-SUB')
            ->assertDontSee('NB-OU3-TODAY')
            ->call('setQuickView', 'all')
            ->assertSet('dateFrom', '')
            ->assertSet('dateTo', '');

        // Bell tab switch preserves notifications & updates filter without resetting initialized state
        $admin->notifications()->create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'type' => \App\Notifications\AdminOperationalNotification::class,
            'data' => ['title' => 'Unread Alert', 'message' => 'Test msg', 'type' => 'order.placed'],
        ]);
        Livewire::actingAs($admin)
            ->test(\App\Livewire\Admin\Notifications\Bell::class)
            ->assertSee('bell-tab-all', false)
            ->assertSee('bell-tab-unread', false)
            ->call('setFilter', 'unread')
            ->assertSet('filter', 'unread')
            ->assertSet('initialized', true)
            ->assertSee('Unread Alert')
            ->call('setFilter', 'all')
            ->assertSet('filter', 'all')
            ->assertSee('Unread Alert');
    }
}
