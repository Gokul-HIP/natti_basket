<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminNotificationType;
use App\Enums\AdminRole;
use App\Events\AdminNotificationPushed;
use App\Events\AdminOperationalAlertOccurred;
use App\Events\SupportChatSessionChanged;
use App\Events\SupportMessagePosted;
use App\Livewire\Admin\Notifications\Bell;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class AdminNotificationPollingAndQueuedBroadcastsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_realtime_events_are_queued_broadcasts_not_inline(): void
    {
        foreach ([AdminNotificationPushed::class, SupportMessagePosted::class, SupportChatSessionChanged::class] as $class) {
            $interfaces = class_implements($class);

            $this->assertContains(ShouldBroadcast::class, $interfaces, $class);
            $this->assertNotContains(ShouldBroadcastNow::class, $interfaces, $class);
            $this->assertContains(ShouldDispatchAfterCommit::class, $interfaces, $class);
        }

        $event = new AdminNotificationPushed(1, 'n-1', []);
        $this->assertLessThanOrEqual(3, $event->tries);
        $this->assertLessThanOrEqual(15, $event->timeout);
        $this->assertSame([5], $event->backoff());
    }

    public function test_alert_creates_notifications_and_queues_one_broadcast_per_recipient_without_running_them(): void
    {
        Queue::fake();
        $first = $this->makeStaff();
        $second = $this->makeStaff();

        event(new AdminOperationalAlertOccurred(
            type: AdminNotificationType::OrderPlaced,
            title: 'Queued push',
            message: 'Persisted first',
            dedupeKey: 'order.placed:queued-1',
        ));

        $this->assertSame(1, $first->fresh()->notifications()->count());
        $this->assertSame(1, $second->fresh()->notifications()->count());

        $channels = [];
        Queue::assertPushed(BroadcastEvent::class, function (BroadcastEvent $job) use (&$channels): bool {
            if (! $job->event instanceof AdminNotificationPushed) {
                return false;
            }
            $channels[] = $job->event->broadcastOn()[0]->name;

            return true;
        });

        sort($channels);
        $expected = ['private-App.Models.User.'.$first->id, 'private-App.Models.User.'.$second->id];
        sort($expected);
        $this->assertSame($expected, $channels);
        Queue::assertPushed(BroadcastEvent::class, 2);
    }

    public function test_support_events_are_queued_with_the_same_channels_and_payload(): void
    {
        Queue::fake();

        SupportMessagePosted::dispatch(7, 'TCK-7', 3, 11, 'customer', false);
        SupportChatSessionChanged::dispatch(7, 'TCK-7', 3, SupportChatSessionChanged::CHANGE_STARTED, now()->addHour()->toIso8601String());

        Queue::assertPushed(BroadcastEvent::class, function (BroadcastEvent $job): bool {
            if (! $job->event instanceof SupportMessagePosted) {
                return false;
            }
            $names = array_map(fn ($channel): string => $channel->name, $job->event->broadcastOn());

            return $names === [
                'private-support.tickets.7.staff',
                'private-support.staff',
                'private-support.tickets.7.customer',
                'private-support.customers.3',
            ] && $job->event->broadcastWith()['message_id'] === 11;
        });
        Queue::assertPushed(BroadcastEvent::class, fn (BroadcastEvent $job): bool => $job->event instanceof SupportChatSessionChanged);
    }

    public function test_internal_support_notes_stay_off_customer_channels_when_queued(): void
    {
        Queue::fake();

        SupportMessagePosted::dispatch(8, 'TCK-8', 4, 12, 'staff', true);

        Queue::assertPushed(BroadcastEvent::class, function (BroadcastEvent $job): bool {
            $names = array_map(fn ($channel): string => $channel->name, $job->event->broadcastOn());

            return $names === ['private-support.tickets.8.staff', 'private-support.staff'];
        });
    }

    public function test_bell_has_no_five_second_poll_and_exposes_configurable_safety_net_intervals(): void
    {
        $manager = $this->makeStaff();

        Livewire::actingAs($manager)
            ->test(Bell::class)
            ->assertDontSeeHtml('wire:poll')
            ->assertSeeHtml('data-poll-seconds="45"')
            ->assertSeeHtml('data-fallback-poll-seconds="15"');

        config(['naatibasket.admin_notifications.poll_seconds' => 60, 'naatibasket.admin_notifications.fallback_poll_seconds' => 20]);

        Livewire::actingAs($manager)
            ->test(Bell::class)
            ->assertSeeHtml('data-poll-seconds="60"')
            ->assertSeeHtml('data-fallback-poll-seconds="20"');
    }

    public function test_bell_still_picks_up_new_notifications_and_unread_count_when_refreshed(): void
    {
        Queue::fake();
        $manager = $this->makeStaff();

        $component = Livewire::actingAs($manager)->test(Bell::class);

        event(new AdminOperationalAlertOccurred(
            type: AdminNotificationType::OrderPlaced,
            title: 'Fresh after poll',
            message: 'Arrived while mounted',
            dedupeKey: 'order.placed:poll-1',
        ));

        $component
            ->call('refreshBell')
            ->assertSee('Fresh after poll')
            ->assertSeeHtml('data-testid="admin-notifications-unread-count"');
        $this->assertSame(1, $manager->fresh()->unreadNotifications()->count());
    }

    public function test_realtime_script_pauses_when_hidden_refreshes_on_return_and_falls_back_without_echo(): void
    {
        $script = (string) file_get_contents(public_path('admin/js/notifications-realtime.js'));

        $this->assertStringContainsString("document.visibilityState === 'hidden'", $script);
        $this->assertStringContainsString("addEventListener('visibilitychange'", $script);
        $this->assertStringContainsString("document.visibilityState === 'visible'", $script);
        $this->assertStringContainsString("state === 'connected'", $script);
        $this->assertStringContainsString("bind('state_change'", $script);
        $this->assertStringContainsString('fallbackPollSeconds', $script);
        $this->assertStringContainsString('bell.$wire.refreshBell()', $script);
    }

    public function test_reverb_client_options_cap_how_long_a_dead_reverb_can_hold_a_worker(): void
    {
        $options = (array) config('broadcasting.connections.reverb.client_options');

        $this->assertLessThanOrEqual(10, (int) ($options['timeout'] ?? 999));
        $this->assertLessThanOrEqual(5, (int) ($options['connect_timeout'] ?? 999));
    }

    private function makeStaff(): User
    {
        $user = User::factory()->create([
            'account_status' => AccountStatus::Active,
            'email_verified_at' => now(),
            'notification_sound_enabled' => true,
        ]);
        $user->assignRole(AdminRole::OrderManager->value);

        return $user;
    }
}
