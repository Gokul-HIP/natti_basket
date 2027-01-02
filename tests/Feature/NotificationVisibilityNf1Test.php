<?php

namespace Tests\Feature;

use App\Enums\AdminNotificationType;
use App\Enums\AdminRole;
use App\Enums\NotificationDeliveryStatus;
use App\Enums\SubscriptionStatus;
use App\Events\AdminOperationalAlertOccurred;
use App\Livewire\Admin\Notifications\Bell;
use App\Livewire\Admin\Notifications\Index as NotificationsIndex;
use App\Models\NotificationLog;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AdminNotifier;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Livewire\Livewire;
use Tests\Support\CreatesSubscriptionFixtures;
use Tests\TestCase;

class NotificationVisibilityNf1Test extends TestCase
{
    use CreatesSubscriptionFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_role_matrix_newest_first_and_no_stuck_queued_logs(): void
    {
        $superAdmin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $admin = $this->makeSubAdmin(AdminRole::Admin->value);
        $orderManager = $this->makeSubAdmin(AdminRole::OrderManager->value);
        $supportStaff = $this->makeSubAdmin(AdminRole::SupportStaff->value);

        // Seed an older 31 Dec notification on OrderManager
        DatabaseNotification::query()->create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'type' => \App\Notifications\AdminOperationalNotification::class,
            'notifiable_type' => User::class,
            'notifiable_id' => $orderManager->id,
            'data' => [
                'type' => AdminNotificationType::OrderPlaced->value,
                'title' => 'Old Order 31 Dec',
                'message' => 'Old order from December.',
                'action_url' => '/admin/orders',
            ],
            'created_at' => CarbonImmutable::parse('2026-12-31 12:00:00', 'Asia/Kolkata'),
            'updated_at' => CarbonImmutable::parse('2026-12-31 12:00:00', 'Asia/Kolkata'),
        ]);

        // Dispatch a new OrderPlaced notification today synchronously
        app(AdminNotifier::class)->dispatch(new AdminOperationalAlertOccurred(
            type: AdminNotificationType::OrderPlaced,
            title: 'New Order Today',
            message: 'Order NB-ORD-99999 placed today.',
            actionUrl: '/admin/orders',
            relatedType: 'order',
            relatedId: 99999,
            dedupeKey: 'order-placed-99999',
        ));

        // ZERO orphan Queued rows remain in notification_logs
        $this->assertSame(0, NotificationLog::query()->where('status', NotificationDeliveryStatus::Queued->value)->count());
        $this->assertGreaterThanOrEqual(3, NotificationLog::query()->where('status', NotificationDeliveryStatus::Sent->value)->count());

        // SuperAdmin, Admin, OrderManager see today's notification in Bell & Inbox
        foreach ([$superAdmin, $admin, $orderManager] as $user) {
            Livewire::actingAs($user)
                ->test(Bell::class)
                ->assertSee('New Order Today')
                ->assertSee('admin-notifications-unread-count', false);

            Livewire::actingAs($user)
                ->test(NotificationsIndex::class)
                ->assertSee('New Order Today');
        }

        // OrderManager sees "New Order Today" BEFORE "Old Order 31 Dec"
        $omHtml = Livewire::actingAs($orderManager)->test(Bell::class)->html();
        $this->assertLessThan(
            strpos($omHtml, 'Old Order 31 Dec'),
            strpos($omHtml, 'New Order Today'),
        );

        // SupportStaff is NOT entitled to OrderPlaced
        Livewire::actingAs($supportStaff)
            ->test(Bell::class)
            ->assertDontSee('New Order Today');
    }

    public function test_subscription_activated_notification_persists_with_exact_text_and_link(): void
    {
        $admin = $this->makeSubAdmin(AdminRole::Admin->value);
        $geo = $this->makeGeoAndStore('NF1S');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876533001', 'Asha Rao');
        $slot = $this->makeSubscriptionSlot('Morning');

        $sub = Subscription::query()->create([
            'user_id' => $cust['user']->id,
            'customer_name' => 'Asha Rao',
            'customer_phone' => '+919876533001',
            'customer_address_id' => $cust['address']->id,
            'address_snapshot' => ['recipient_name' => 'Asha Rao', 'address_line_1' => '12 Main'],
            'members' => 4,
            'delivery_slot_id' => $slot->id,
            'plan_days' => 30,
            'price_amount_paise' => 600000,
            'delivery_charge_amount_paise' => 0,
            'total_amount_paise' => 600000,
            'start_date' => '2027-01-03',
            'status' => SubscriptionStatus::Active,
            'live_user_id' => $cust['user']->id,
            'auto_renew' => false,
            'payment_provider' => 'razorpay',
            'payment_reference' => 'pay_nf1_'.uniqid(),
            'payment_status' => 'paid',
            'paid_at' => CarbonImmutable::now('Asia/Kolkata'),
            'local_store_id' => $geo['store']->id,
            'assignment_mode' => 'automatic',
        ]);

        // Call private notifyAdminsActivated via reflection to verify exact payload without Razorpay mock
        $ref = new \ReflectionMethod(\App\Services\SubscriptionLifecycleService::class, 'notifyAdminsActivated');
        $ref->invoke(app(\App\Services\SubscriptionLifecycleService::class), $sub);

        $expectedLink = route('admin.subscriptions.show', $sub->id);
        Livewire::actingAs($admin)
            ->test(Bell::class)
            ->assertSee('New Subscription Activated')
            ->assertSee('Asha Rao subscribed: 4 members')
            ->assertSee('starts 3 Jan 2027')
            ->assertSee('₹6,000');

        $savedNotif = $admin->fresh()->notifications()->latest()->firstOrFail();
        $this->assertSame($expectedLink, $savedNotif->data['action_url'] ?? null);

        // Calling a second time is deduped per subscription id
        $countBefore = $admin->notifications()->count();
        $ref->invoke(app(\App\Services\SubscriptionLifecycleService::class), $sub);
        $this->assertSame($countBefore, $admin->fresh()->notifications()->count());
    }
}
