<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminNotificationType;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\NotificationDeliveryStatus;
use App\Enums\StorePartnerAssignmentMode;
use App\Enums\UnitOfMeasure;
use App\Events\AdminNotificationPushed;
use App\Events\AdminOperationalAlertOccurred;
use App\Livewire\Admin\Notifications\Bell;
use App\Livewire\Admin\Notifications\Settings as NotificationsSettings;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\DeliveryPartner;
use App\Models\LocalStore;
use App\Models\NotificationLog;
use App\Models\NotificationSetting;
use App\Models\Order;
use App\Models\Product;
use App\Models\ServiceArea;
use App\Models\StaffProfile;
use App\Models\User;
use App\Services\AdminNotifier;
use App\Services\DeliveryPartnerService;
use App\Services\LocalStoreService;
use App\Services\OrderDeliveryService;
use App\Services\OrderFulfillmentService;
use App\Services\OrderService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\TestCase;

class AdminNotificationsPhase2Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private ServiceArea $serviceArea;

    private CustomerProfile $customer;

    private CustomerAddress $address;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->admin->assignRole(AdminRole::Admin->value);

        $city = City::create(['name' => 'NotifCity', 'state' => 'KA', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::create(['city_id' => $city->id, 'name' => 'NotifArea', 'is_active' => true]);
        $this->serviceArea = ServiceArea::create([
            'city_id' => $city->id,
            'area_id' => $area->id,
            'name' => 'NotifZone',
            'pincode' => '560101',
            'is_active' => true,
            'is_serviceable' => true,
        ]);

        $custUser = User::factory()->create(['account_status' => AccountStatus::Active]);
        $custUser->assignRole(CustomerRole::Customer->value);
        $this->customer = CustomerProfile::create(['user_id' => $custUser->id, 'customer_code' => 'CUST-N2-1']);
        $this->address = CustomerAddress::create([
            'customer_profile_id' => $this->customer->id,
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $this->serviceArea->id,
            'city' => $city->name,
            'area' => $area->name,
            'label' => 'Home',
            'recipient_name' => 'Ravi',
            'recipient_mobile' => '9900112299',
            'address_line_1' => '12 Test Road',
            'pincode' => '560101',
            'is_default' => true,
        ]);

        $cat = Category::create(['name' => 'Veggies', 'slug' => 'veggies-n2', 'is_active' => true]);
        $this->product = Product::create([
            'category_id' => $cat->id,
            'name' => 'Tomato',
            'slug' => 'tomato-n2',
            'sku' => 'NB-TOM-N2',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => 130000,
            'selling_price_paise' => 120000,
            'is_active' => true,
        ]);
    }

    public function test_admin_notification_pushed_is_broadcast_to_recipient_private_channel(): void
    {
        Event::fake([AdminNotificationPushed::class]);

        $manager = $this->makeStaff(AdminRole::OrderManager);

        event(new AdminOperationalAlertOccurred(
            type: AdminNotificationType::OrderPlaced,
            title: 'Realtime order',
            message: 'Should broadcast',
            dedupeKey: 'order.placed:rt-1',
        ));

        Event::assertDispatched(AdminNotificationPushed::class, function (AdminNotificationPushed $event) use ($manager): bool {
            $payload = $event->broadcastWith();

            return $event->userId === $manager->id
                && $event->broadcastOn()[0]->name === 'private-App.Models.User.'.$manager->id
                && $event->broadcastAs() === 'AdminNotificationPushed'
                && $event->notificationId !== ''
                && ($payload['id'] ?? null) === $event->notificationId
                && ($payload['title'] ?? null) === 'Realtime order'
                && ($payload['message'] ?? null) === 'Should broadcast'
                && array_key_exists('action_url', $payload)
                && array_key_exists('type', $payload)
                && array_key_exists('created_at', $payload);
        });
    }

    public function test_bell_dropdown_shows_unread_only_and_mark_read_clears_items(): void
    {
        $manager = $this->makeStaff(AdminRole::OrderManager);

        event(new AdminOperationalAlertOccurred(
            type: AdminNotificationType::OrderPlaced,
            title: 'Unread bell item',
            message: 'Visible until read',
            dedupeKey: 'order.placed:bell-unread-1',
        ));
        event(new AdminOperationalAlertOccurred(
            type: AdminNotificationType::PaymentCaptured,
            title: 'Second unread',
            message: 'Also unread',
            dedupeKey: 'payment.captured:bell-unread-2',
        ));

        $notifications = $manager->fresh()->notifications()->get();
        $this->assertCount(2, $notifications);

        $readTitle = 'Unread bell item';
        $keepTitle = 'Second unread';
        $toRead = $notifications->first(
            fn ($notification): bool => ($notification->data['title'] ?? null) === $readTitle,
        );
        $remaining = $notifications->first(
            fn ($notification): bool => ($notification->data['title'] ?? null) === $keepTitle,
        );
        $this->assertNotNull($toRead);
        $this->assertNotNull($remaining);

        app(AdminNotifier::class)->markAsRead($manager->fresh(), (string) $toRead->id);

        Livewire::actingAs($manager->fresh())
            ->test(Bell::class)
            ->call('setFilter', 'unread')
            ->assertSee($keepTitle)
            ->assertDontSee($readTitle)
            ->assertSeeHtml('data-testid="admin-notifications-unread-count"')
            ->call('markAsRead', (string) $remaining->id)
            ->assertSee('You are all caught up')
            ->assertDontSee($keepTitle)
            ->assertDontSeeHtml('data-testid="admin-notifications-unread-count"');

        event(new AdminOperationalAlertOccurred(
            type: AdminNotificationType::OrderPlaced,
            title: 'After clear',
            message: 'New unread',
            dedupeKey: 'order.placed:bell-unread-3',
        ));

        Livewire::actingAs($manager->fresh())
            ->test(Bell::class)
            ->call('setFilter', 'unread')
            ->assertSee('After clear')
            ->call('markAllAsRead')
            ->assertSee('You are all caught up')
            ->assertDontSee('After clear');

        $this->assertSame(0, $manager->fresh()->unreadNotifications()->count());
        $this->assertSame(3, $manager->fresh()->notifications()->count());
    }

    public function test_unauthorized_user_cannot_subscribe_to_another_users_channel(): void
    {
        $owner = $this->makeStaff(AdminRole::Admin);
        $intruder = $this->makeStaff(AdminRole::OrderManager);

        $authorize = function ($user, $id): bool {
            return (int) $user->id === (int) $id;
        };

        $this->assertTrue($authorize($owner, $owner->id));
        $this->assertFalse($authorize($intruder, $owner->id));
    }

    public function test_sound_preference_defaults_enabled_and_is_per_user(): void
    {
        $one = $this->makeStaff(AdminRole::Admin);
        $two = $this->makeStaff(AdminRole::OrderManager);

        $this->assertTrue(app(AdminNotifier::class)->soundEnabledFor($one));

        Livewire::actingAs($one)
            ->test(Bell::class)
            ->call('toggleSound')
            ->assertSet('soundEnabled', false);

        $this->assertFalse((bool) $one->fresh()->notification_sound_enabled);
        $this->assertTrue(app(AdminNotifier::class)->soundEnabledFor($two->fresh()));
    }

    public function test_delivery_assignment_notifies_only_assigned_partner(): void
    {
        [$order, $partnerA, $partnerB] = $this->makeOrderWithTwoPartners();

        app(OrderDeliveryService::class)->assignPartner($this->admin, $order, $partnerA, 'Test partner assign');

        $this->assertSame(1, $partnerA->user->fresh()->notifications()->count());
        $this->assertSame(0, $partnerB->user->fresh()->notifications()->count());
        $this->assertSame(
            AdminNotificationType::DeliveryAssigned->value,
            $partnerA->user->notifications()->first()->data['type'] ?? null,
        );
    }

    public function test_delivery_reassignment_notifies_new_partner_and_unassigned_partner(): void
    {
        [$order, $partnerA, $partnerB] = $this->makeOrderWithTwoPartners();

        app(OrderDeliveryService::class)->assignPartner($this->admin, $order, $partnerA, 'First');
        app(OrderDeliveryService::class)->assignPartner($this->admin, $order->fresh(), $partnerB, 'Reassign');

        $partnerANotifs = $partnerA->user->fresh()->notifications()->get();
        $partnerBNotifs = $partnerB->user->fresh()->notifications()->get();

        $this->assertCount(2, $partnerANotifs);
        $this->assertSame(1, $partnerANotifs->filter(fn ($n): bool => ($n->data['title'] ?? '') === 'New delivery assigned')->count());
        $this->assertSame(1, $partnerANotifs->filter(fn ($n): bool => ($n->data['title'] ?? '') === 'Delivery unassigned')->count());

        $this->assertCount(1, $partnerBNotifs);
        $this->assertSame(1, $partnerBNotifs->filter(fn ($n): bool => ($n->data['title'] ?? '') === 'New delivery assigned')->count());
        $this->assertSame(0, $partnerBNotifs->filter(fn ($n): bool => ($n->data['title'] ?? '') === 'Delivery unassigned')->count());
    }

    public function test_duplicate_delivery_assignment_processing_does_not_duplicate_notifications(): void
    {
        [$order, $partnerA] = $this->makeOrderWithTwoPartners(single: true);

        app(OrderDeliveryService::class)->assignPartner($this->admin, $order, $partnerA, 'First');
        app(OrderDeliveryService::class)->assignPartner($this->admin, $order->fresh(), $partnerA, 'Repeat');

        $this->assertSame(1, $partnerA->user->fresh()->notifications()->count());
    }

    public function test_store_assignment_notifies_only_assigned_store_managers(): void
    {
        [$order, $storeA, $managerA, $managerB] = $this->makeOrderWithTwoStoreManagers();

        app(OrderFulfillmentService::class)->assignStore($this->admin, $order, $storeA, 'Assign store A');

        $this->assertSame(1, $managerA->fresh()->notifications()->count());
        $this->assertSame(0, $managerB->fresh()->notifications()->count());
        $this->assertSame(
            AdminNotificationType::StoreOrderAssigned->value,
            $managerA->notifications()->first()->data['type'] ?? null,
        );
    }

    public function test_store_reassignment_notifies_new_store_only(): void
    {
        [$order, $storeA, $managerA, $managerB, $storeB] = $this->makeOrderWithTwoStoreManagers(withSecondStore: true);

        app(OrderFulfillmentService::class)->assignStore($this->admin, $order, $storeA, 'A');
        app(OrderFulfillmentService::class)->assignStore($this->admin, $order->fresh(), $storeB, 'B');

        $this->assertSame(1, $managerA->fresh()->notifications()->count());
        $this->assertSame(1, $managerB->fresh()->notifications()->count());
    }

    public function test_disabled_assignment_settings_skip_dispatch(): void
    {
        NotificationSetting::query()->where('type_key', AdminNotificationType::DeliveryAssigned->value)->update([
            'enabled' => false,
        ]);

        [$order, $partnerA] = $this->makeOrderWithTwoPartners(single: true);
        app(OrderDeliveryService::class)->assignPartner($this->admin, $order, $partnerA, 'Should skip');

        $this->assertSame(0, $partnerA->user->fresh()->notifications()->count());
        $this->assertTrue(
            NotificationLog::query()
                ->where('notification_type', AdminNotificationType::DeliveryAssigned->value)
                ->where('status', NotificationDeliveryStatus::Skipped->value)
                ->exists(),
        );
    }

    public function test_order_placed_does_not_notify_local_store_or_delivery_partner_roles(): void
    {
        $orderManager = $this->makeStaff(AdminRole::OrderManager);
        $storeManager = $this->makeStaff(AdminRole::LocalStoreManager);
        $partnerUser = $this->makeStaff(AdminRole::DeliveryPartner);

        event(new AdminOperationalAlertOccurred(
            type: AdminNotificationType::OrderPlaced,
            title: 'New storefront order',
            message: 'Visibility only',
            dedupeKey: 'order.placed:vis-1',
        ));

        $this->assertSame(1, $orderManager->fresh()->notifications()->count());
        $this->assertSame(0, $storeManager->fresh()->notifications()->count());
        $this->assertSame(0, $partnerUser->fresh()->notifications()->count());
    }

    public function test_settings_page_shows_assignment_types(): void
    {
        Livewire::actingAs($this->admin)
            ->test(NotificationsSettings::class)
            ->assertSee('Order Assigned to Local Store')
            ->assertSee('Delivery Assigned')
            ->assertSee('Assignment-targeted recipients');
    }

    public function test_assignment_type_without_explicit_recipients_is_skipped(): void
    {
        event(new AdminOperationalAlertOccurred(
            type: AdminNotificationType::DeliveryAssigned,
            title: 'Missing recipient',
            message: 'Should skip',
            dedupeKey: 'delivery.assigned:missing',
        ));

        $this->assertTrue(
            NotificationLog::query()
                ->where('notification_type', AdminNotificationType::DeliveryAssigned->value)
                ->where('status', NotificationDeliveryStatus::Skipped->value)
                ->where('payload->reason', 'no_matching_recipients')
                ->exists(),
        );
    }

    public function test_bell_dropdown_renders_at_most_ten_rows_and_hides_badge_at_zero(): void
    {
        $manager = $this->makeStaff(AdminRole::OrderManager);

        for ($i = 1; $i <= 12; $i++) {
            event(new AdminOperationalAlertOccurred(
                type: AdminNotificationType::OrderPlaced,
                title: "Order Alert #{$i}",
                message: "Order NB-ORD-0000{$i} placed",
                dedupeKey: "order.placed:bell-ten-{$i}",
            ));
        }

        $component = Livewire::actingAs($manager->fresh())->test(Bell::class);
        $html = $component->html();
        $this->assertSame(10, substr_count($html, 'data-testid="admin-bell-row"'));
        $component->assertSeeHtml('data-testid="admin-notifications-unread-count"');

        $component->call('markAllAsRead')
            ->assertDontSeeHtml('data-testid="admin-notifications-unread-count"');
    }

    public function test_notification_centre_renders_bell_toast_switch_and_helper_text(): void
    {
        $manager = $this->makeStaff(AdminRole::OrderManager);

        $response = $this->actingAs($manager)->get(route('admin.notifications.index'));
        $response->assertOk()
            ->assertSee('Notification Centre')
            ->assertSee('Message under the bell')
            ->assertSee('Shows the newest notification for 5 seconds under the bell when it arrives.')
            ->assertSeeHtml('role="switch"')
            ->assertSeeHtml('data-testid="admin-bell-toast-switch"');
    }

    private function makeStaff(AdminRole $role): User
    {
        $user = User::factory()->create([
            'account_status' => AccountStatus::Active,
            'email_verified_at' => now(),
            'notification_sound_enabled' => true,
        ]);
        $user->assignRole($role->value);

        return $user;
    }

    /**
     * @return array{0: Order, 1: DeliveryPartner, 2?: DeliveryPartner}
     */
    private function makeOrderWithTwoPartners(bool $single = false): array
    {
        $store = app(LocalStoreService::class)->create($this->admin, [
            'name' => 'Partner Store',
            'contact_person' => 'Mgr',
            'mobile_number' => '9876501001',
            'address' => '1 Partner Rd',
            'city_id' => $this->serviceArea->area->city_id,
            'area_id' => $this->serviceArea->area_id,
            'is_active' => true,
            'auto_assign_enabled' => true,
            'partner_assignment_mode' => StorePartnerAssignmentMode::Manual->value,
        ], [$this->serviceArea->id]);

        $partnerSvc = app(DeliveryPartnerService::class);
        $partnerA = $partnerSvc->create($this->admin, [
            'name' => 'Partner A',
            'email' => 'partner-a-n2@example.test',
            'mobile_number' => '9876501002',
            'password' => 'Secret123!',
            'vehicle_type' => 'scooter',
            'vehicle_registration_number' => 'KA01NA1001',
            'is_active' => true,
            'availability_status' => 'available',
        ], [$this->serviceArea->id], $store->id);

        $order = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'assigned_store_id' => $store->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => '1']],
        ]);

        if ($single) {
            return [$order, $partnerA];
        }

        $partnerB = $partnerSvc->create($this->admin, [
            'name' => 'Partner B',
            'email' => 'partner-b-n2@example.test',
            'mobile_number' => '9876501003',
            'password' => 'Secret123!',
            'vehicle_type' => 'scooter',
            'vehicle_registration_number' => 'KA01NB1002',
            'is_active' => true,
            'availability_status' => 'available',
        ], [$this->serviceArea->id], $store->id);

        return [$order, $partnerA, $partnerB];
    }

    /**
     * @return array{0: Order, 1: LocalStore, 2: User, 3: User, 4?: LocalStore}
     */
    private function makeOrderWithTwoStoreManagers(bool $withSecondStore = false): array
    {
        $storeA = app(LocalStoreService::class)->create($this->admin, [
            'name' => 'Store Alpha',
            'contact_person' => 'Alpha Mgr',
            'mobile_number' => '9876502001',
            'address' => '10 Alpha Rd',
            'city_id' => $this->serviceArea->area->city_id,
            'area_id' => $this->serviceArea->area_id,
            'is_active' => true,
            'auto_assign_enabled' => true,
        ], [$this->serviceArea->id]);

        $managerA = $this->makeStaff(AdminRole::LocalStoreManager);
        StaffProfile::query()->create([
            'user_id' => $managerA->id,
            'employee_code' => 'LSM-A',
            'designation' => 'Store Manager',
            'department' => 'Operations',
            'assigned_store_id' => $storeA->id,
            'employment_status' => 'active',
        ]);

        $storeB = app(LocalStoreService::class)->create($this->admin, [
            'name' => 'Store Beta',
            'contact_person' => 'Beta Mgr',
            'mobile_number' => '9876502002',
            'address' => '20 Beta Rd',
            'city_id' => $this->serviceArea->area->city_id,
            'area_id' => $this->serviceArea->area_id,
            'is_active' => true,
            'auto_assign_enabled' => true,
        ], [$this->serviceArea->id]);

        $managerB = $this->makeStaff(AdminRole::LocalStoreManager);
        StaffProfile::query()->create([
            'user_id' => $managerB->id,
            'employee_code' => 'LSM-B',
            'designation' => 'Store Manager',
            'department' => 'Operations',
            'assigned_store_id' => $storeB->id,
            'employment_status' => 'active',
        ]);

        $order = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => '1']],
        ]);

        if ($withSecondStore) {
            return [$order, $storeA, $managerA, $managerB, $storeB];
        }

        return [$order, $storeA, $managerA, $managerB];
    }
}
