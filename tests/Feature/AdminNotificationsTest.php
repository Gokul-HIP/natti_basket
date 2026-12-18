<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminNotificationType;
use App\Enums\AdminRole;
use App\Enums\NotificationDeliveryStatus;
use App\Events\AdminOperationalAlertOccurred;
use App\Livewire\Admin\Notifications\Index as NotificationsIndex;
use App\Livewire\Admin\Notifications\Settings as NotificationsSettings;
use App\Models\NotificationLog;
use App\Models\NotificationSetting;
use App\Models\User;
use App\Notifications\AdminOperationalNotification;
use App\Services\AdminNotifier;
use App\Support\AdminNotificationRegistry;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class AdminNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_order_placed_alert_creates_database_notification_for_order_manager(): void
    {
        $manager = $this->makeStaff(AdminRole::OrderManager);
        $packing = $this->makeStaff(AdminRole::PackingStaff);

        event(new AdminOperationalAlertOccurred(
            type: AdminNotificationType::OrderPlaced,
            title: 'New storefront order',
            message: 'Order NB-TEST-1 was placed and awaits payment.',
            actionUrl: '/admin/orders/1',
            relatedType: 'App\\Models\\Order',
            relatedId: 1,
            meta: ['order_code' => 'NB-TEST-1'],
            dedupeKey: 'order.placed:1',
        ));

        $this->assertSame(1, $manager->fresh()->unreadNotifications()->count());
        $this->assertSame(0, $packing->fresh()->unreadNotifications()->count());

        $payload = $manager->notifications()->first()?->data;
        $this->assertIsArray($payload);
        $this->assertSame(AdminNotificationType::OrderPlaced->value, $payload['type']);
        $this->assertSame('New storefront order', $payload['title']);
        $this->assertSame('/admin/orders/1', $payload['action_url']);

        $this->assertTrue(
            NotificationLog::query()
                ->where('notification_type', AdminNotificationType::OrderPlaced->value)
                ->where('status', NotificationDeliveryStatus::Sent->value)
                ->where('channel', 'database')
                ->where('notifiable_id', $manager->id)
                ->exists(),
        );
    }

    public function test_critical_alert_queues_mail_channel_when_enabled(): void
    {
        Notification::fake();

        $accounts = $this->makeStaff(AdminRole::AccountsStaff);

        event(new AdminOperationalAlertOccurred(
            type: AdminNotificationType::PaymentAmountMismatch,
            title: 'Payment amount mismatch',
            message: 'Captured amount did not match payable.',
            actionUrl: '/admin/orders/9',
            relatedType: 'App\\Models\\Order',
            relatedId: 9,
            dedupeKey: 'payment.amount_mismatch:9:pay_1',
        ));

        Notification::assertSentTo(
            $accounts,
            AdminOperationalNotification::class,
            function (AdminOperationalNotification $notification) use ($accounts): bool {
                return in_array('mail', $notification->via($accounts), true)
                    && in_array('database', $notification->via($accounts), true);
            },
        );
    }

    public function test_disabled_setting_skips_delivery(): void
    {
        $manager = $this->makeStaff(AdminRole::OrderManager);

        NotificationSetting::query()->where('type_key', AdminNotificationType::OrderPlaced->value)->update([
            'enabled' => false,
        ]);

        event(new AdminOperationalAlertOccurred(
            type: AdminNotificationType::OrderPlaced,
            title: 'New storefront order',
            message: 'Should be skipped.',
            dedupeKey: 'order.placed:skip-1',
        ));

        $this->assertSame(0, $manager->fresh()->notifications()->count());
        $this->assertTrue(
            NotificationLog::query()
                ->where('notification_type', AdminNotificationType::OrderPlaced->value)
                ->where('status', NotificationDeliveryStatus::Skipped->value)
                ->exists(),
        );
    }

    public function test_duplicate_dedupe_key_is_suppressed_within_window(): void
    {
        $manager = $this->makeStaff(AdminRole::OrderManager);

        $event = new AdminOperationalAlertOccurred(
            type: AdminNotificationType::OrderPlaced,
            title: 'New storefront order',
            message: 'First delivery.',
            dedupeKey: 'order.placed:dup-1',
        );

        event($event);
        event(new AdminOperationalAlertOccurred(
            type: AdminNotificationType::OrderPlaced,
            title: 'New storefront order',
            message: 'Duplicate delivery.',
            dedupeKey: 'order.placed:dup-1',
        ));

        $this->assertSame(1, $manager->fresh()->notifications()->count());
        $this->assertTrue(
            NotificationLog::query()
                ->where('dedupe_key', 'order.placed:dup-1:user:'.$manager->id)
                ->where('status', NotificationDeliveryStatus::Skipped->value)
                ->where('payload->reason', 'duplicate_suppressed')
                ->exists(),
        );
    }

    public function test_notification_centre_lists_and_marks_read(): void
    {
        $admin = $this->makeStaff(AdminRole::Admin);

        event(new AdminOperationalAlertOccurred(
            type: AdminNotificationType::OrderPlaced,
            title: 'Centre order alert',
            message: 'Visible in centre.',
            dedupeKey: 'order.placed:centre-1',
        ));

        $notificationId = (string) $admin->fresh()->notifications()->firstOrFail()->id;

        Livewire::actingAs($admin)
            ->test(NotificationsIndex::class)
            ->assertSee('Centre order alert')
            ->assertSee('Delivery Log')
            ->call('markAsRead', $notificationId)
            ->assertDispatched('naati-toast');

        $this->assertNotNull($admin->fresh()->notifications()->first()?->read_at);

        Livewire::actingAs($admin)
            ->test(NotificationsIndex::class)
            ->call('markAllAsRead')
            ->assertDispatched('naati-toast');
    }

    public function test_settings_page_updates_recipient_roles(): void
    {
        $admin = $this->makeStaff(AdminRole::Admin);
        $type = AdminNotificationType::DeliveryFailed;

        $rowKey = str_replace('.', '__', $type->value);

        Livewire::actingAs($admin)
            ->test(NotificationsSettings::class)
            ->set('rows.'.$rowKey.'.enabled', true)
            ->set('rows.'.$rowKey.'.email_enabled', false)
            ->set('rows.'.$rowKey.'.channels', ['database'])
            ->set('rows.'.$rowKey.'.recipient_roles', [AdminRole::DeliveryManager->value])
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('naati-toast');

        $setting = AdminNotificationRegistry::settingFor($type);
        $this->assertTrue($setting->enabled);
        $this->assertSame([AdminRole::DeliveryManager->value], $setting->recipient_roles);
        $this->assertFalse($setting->email_enabled);
    }

    public function test_notifications_index_requires_permission(): void
    {
        $packing = $this->makeStaff(AdminRole::PackingStaff);

        Livewire::actingAs($packing)
            ->test(NotificationsIndex::class)
            ->assertForbidden();
    }

    public function test_failed_delivery_log_is_visible_in_centre(): void
    {
        $admin = $this->makeStaff(AdminRole::Admin);

        NotificationLog::query()->create([
            'uuid' => (string) str()->uuid(),
            'notification_type' => AdminNotificationType::PaymentFailed->value,
            'notifiable_type' => User::class,
            'notifiable_id' => $admin->id,
            'channel' => 'mail',
            'status' => NotificationDeliveryStatus::Failed->value,
            'error' => 'SMTP connection refused',
            'payload' => ['title' => 'Payment failed'],
            'related_type' => null,
            'related_id' => null,
            'dedupe_key' => 'payment.failed:log-1',
        ]);

        Livewire::actingAs($admin)
            ->test(NotificationsIndex::class)
            ->set('logStatusFilter', NotificationDeliveryStatus::Failed->value)
            ->assertSee('SMTP connection refused')
            ->assertSee(AdminNotificationType::PaymentFailed->value);
    }

    public function test_mark_all_as_read_via_notifier(): void
    {
        $manager = $this->makeStaff(AdminRole::OrderManager);

        event(new AdminOperationalAlertOccurred(
            type: AdminNotificationType::OrderPlaced,
            title: 'A',
            message: 'One',
            dedupeKey: 'order.placed:a',
        ));
        event(new AdminOperationalAlertOccurred(
            type: AdminNotificationType::PaymentCaptured,
            title: 'B',
            message: 'Two',
            dedupeKey: 'payment.captured:b',
        ));

        $this->assertSame(2, $manager->fresh()->unreadNotifications()->count());

        $count = app(AdminNotifier::class)->markAllAsRead($manager->fresh());

        $this->assertSame(2, $count);
        $this->assertSame(0, $manager->fresh()->unreadNotifications()->count());
    }

    private function makeStaff(AdminRole $role): User
    {
        $user = User::factory()->create([
            'account_status' => AccountStatus::Active,
            'email_verified_at' => now(),
        ]);
        $user->assignRole($role->value);

        return $user;
    }
}
