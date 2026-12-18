<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\SupportTicketAuthorSide;
use App\Enums\SupportTicketCategory;
use App\Enums\SupportTicketPriority;
use App\Events\AdminOperationalAlertOccurred;
use App\Events\SupportChatSessionChanged;
use App\Events\SupportMessagePosted;
use App\Livewire\Admin\SupportTickets\Show as AdminSupportShow;
use App\Livewire\Storefront\Support\Show as StorefrontSupportShow;
use App\Models\CustomerProfile;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\SupportChatSessionService;
use App\Services\SupportTicketService;
use Database\Seeders\RoleSeeder;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class SupportChatRealtimeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_customer_reply_is_broadcast_to_staff_and_the_owning_customer_channels(): void
    {
        Event::fake([SupportMessagePosted::class, AdminOperationalAlertOccurred::class]);
        [$customer] = $this->makeCustomer('RT-CUST');
        $ticket = $this->createTicket($customer);

        $message = app(SupportTicketService::class)->replyAsCustomer($customer, $ticket->fresh(), 'Need help with delivery');

        Event::assertDispatched(SupportMessagePosted::class, function (SupportMessagePosted $event) use ($message, $ticket): bool {
            $names = $this->channelNames($event);

            return $event->messageId === $message->id
                && $event->authorSide === 'customer'
                && ! $event->isInternal
                && in_array('private-support.tickets.'.$ticket->id.'.staff', $names, true)
                && in_array('private-support.tickets.'.$ticket->id.'.customer', $names, true)
                && in_array('private-support.staff', $names, true)
                && in_array('private-support.customers.'.$ticket->customer_profile_id, $names, true);
        });
    }

    public function test_staff_reply_reaches_only_the_correct_customer(): void
    {
        Event::fake([SupportMessagePosted::class]);
        [$customerA] = $this->makeCustomer('RT-A');
        [$customerB] = $this->makeCustomer('RT-B');
        $staff = $this->makeStaff(AdminRole::SupportStaff);
        $ticketA = $this->createTicket($customerA);
        $ticketB = $this->createTicket($customerB);

        app(SupportTicketService::class)->replyAsStaff($staff, $ticketA->fresh(), 'Hello customer A');

        Event::assertDispatched(SupportMessagePosted::class, function (SupportMessagePosted $event) use ($ticketA, $ticketB): bool {
            $names = $this->channelNames($event);

            return $event->ticketId === $ticketA->id
                && $event->authorSide === 'staff'
                && in_array('private-support.tickets.'.$ticketA->id.'.customer', $names, true)
                && in_array('private-support.customers.'.$ticketA->customer_profile_id, $names, true)
                && ! in_array('private-support.tickets.'.$ticketB->id.'.customer', $names, true)
                && ! in_array('private-support.customers.'.$ticketB->customer_profile_id, $names, true);
        });
        Event::assertDispatchedTimes(SupportMessagePosted::class, 3);
    }

    public function test_internal_notes_are_never_broadcast_to_customer_channels(): void
    {
        Event::fake([SupportMessagePosted::class]);
        [$customer] = $this->makeCustomer('RT-INT');
        $staff = $this->makeStaff(AdminRole::SupportStaff);
        $ticket = $this->createTicket($customer);

        app(SupportTicketService::class)->replyAsStaff($staff, $ticket->fresh(), 'SECRET staff-only context', internal: true);

        Event::assertDispatched(SupportMessagePosted::class, function (SupportMessagePosted $event) use ($ticket): bool {
            if (! $event->isInternal) {
                return false;
            }
            $names = $this->channelNames($event);

            return in_array('private-support.tickets.'.$ticket->id.'.staff', $names, true)
                && ! in_array('private-support.tickets.'.$ticket->id.'.customer', $names, true)
                && ! in_array('private-support.customers.'.$ticket->customer_profile_id, $names, true);
        });
    }

    public function test_broadcast_payload_contains_pointers_only_never_content_or_file_locations(): void
    {
        Storage::fake('local');
        [$customer] = $this->makeCustomer('RT-PAYLOAD');
        $staff = $this->makeStaff(AdminRole::SupportStaff);
        $ticket = $this->createTicket($customer);

        $message = app(SupportTicketService::class)->replyAsStaff(
            $staff,
            $ticket->fresh(),
            'Body text that must not travel over the socket',
            uploads: [UploadedFile::fake()->image('private-receipt.jpg')],
        );

        $event = new SupportMessagePosted(
            $ticket->id,
            $ticket->ticket_code,
            $ticket->customer_profile_id,
            $message->id,
            SupportTicketAuthorSide::Staff->value,
            false,
        );
        $json = json_encode($event->broadcastWith());

        $this->assertSame(
            ['author_side', 'is_internal', 'message_id', 'sent_at', 'ticket_code', 'ticket_id'],
            collect(array_keys($event->broadcastWith()))->sort()->values()->all()
        );
        $this->assertStringNotContainsString('Body text', $json);
        $this->assertStringNotContainsString('private-receipt', $json);
        $this->assertStringNotContainsString('support-tickets/', $json);
    }

    public function test_session_changes_are_broadcast_to_both_sides_of_the_ticket(): void
    {
        Event::fake([SupportChatSessionChanged::class]);
        [$customer] = $this->makeCustomer('RT-SESSION');
        $staff = $this->makeStaff(AdminRole::SupportStaff);
        $ticket = $this->createTicket($customer);

        app(SupportChatSessionService::class)->extend($staff, $ticket->fresh());

        Event::assertDispatched(SupportChatSessionChanged::class, function (SupportChatSessionChanged $event) use ($ticket): bool {
            $names = collect($event->broadcastOn())->map(fn (Channel $channel): string => $channel->name)->all();
            $payload = $event->broadcastWith();

            return $event->change === 'extended'
                && in_array('private-support.tickets.'.$ticket->id.'.staff', $names, true)
                && in_array('private-support.tickets.'.$ticket->id.'.customer', $names, true)
                && isset($payload['expires_at'])
                && $payload['ticket_id'] === $ticket->id;
        });
    }

    public function test_events_are_dispatched_after_commit_and_not_at_all_for_rejected_replies(): void
    {
        $this->assertContains(ShouldDispatchAfterCommit::class, class_implements(SupportMessagePosted::class));
        $this->assertContains(ShouldDispatchAfterCommit::class, class_implements(SupportChatSessionChanged::class));

        Event::fake([SupportMessagePosted::class]);
        [$customer] = $this->makeCustomer('RT-REJECT');
        $ticket = $this->createTicket($customer);
        Event::assertDispatchedTimes(SupportMessagePosted::class, 1);

        $this->travel(61)->minutes();
        try {
            app(SupportTicketService::class)->replyAsCustomer($customer, $ticket->fresh(), 'Too late');
            $this->fail('Expired session must reject the reply.');
        } catch (ValidationException) {
            // expected
        }

        Event::assertDispatchedTimes(SupportMessagePosted::class, 1);
    }

    public function test_existing_admin_notifications_still_fire_for_customer_replies(): void
    {
        Event::fake([AdminOperationalAlertOccurred::class, SupportMessagePosted::class]);
        [$customer] = $this->makeCustomer('RT-NOTIFY');
        $ticket = $this->createTicket($customer);

        app(SupportTicketService::class)->replyAsCustomer($customer, $ticket->fresh(), 'Ping the team');

        Event::assertDispatched(
            AdminOperationalAlertOccurred::class,
            fn (AdminOperationalAlertOccurred $event): bool => $event->type->value === 'ticket.customer_replied'
        );
    }

    public function test_private_channel_authorisation(): void
    {
        [$owner] = $this->makeCustomer('RT-AUTH-OWN');
        [$stranger] = $this->makeCustomer('RT-AUTH-OTH');
        $support = $this->makeStaff(AdminRole::SupportStaff);
        $accounts = $this->makeStaff(AdminRole::AccountsStaff);
        $ticket = $this->createTicket($owner);
        $this->useReverbBroadcasterForAuthRoute();
        $customerChannel = 'private-support.tickets.'.$ticket->id.'.customer';
        $staffChannel = 'private-support.tickets.'.$ticket->id.'.staff';

        $this->assertSame(200, $this->authorizeChannel($owner, $customerChannel));
        $this->assertSame(403, $this->authorizeChannel($owner, $staffChannel), 'Customers must never join staff channels (internal notes).');
        $this->assertSame(403, $this->authorizeChannel($stranger, $customerChannel));
        $this->assertSame(403, $this->authorizeChannel($stranger, $staffChannel));

        $this->assertSame(200, $this->authorizeChannel($support, $staffChannel));
        $this->assertSame(403, $this->authorizeChannel($support, $customerChannel), 'Staff do not need the customer channel.');
        $this->assertSame(403, $this->authorizeChannel($accounts, $staffChannel));

        $this->assertSame(200, $this->authorizeChannel($support, 'private-support.staff'));
        $this->assertSame(403, $this->authorizeChannel($owner, 'private-support.staff'));
        $this->assertSame(403, $this->authorizeChannel($accounts, 'private-support.staff'));

        $ownListChannel = 'private-support.customers.'.$owner->customerProfile->id;
        $this->assertSame(200, $this->authorizeChannel($owner, $ownListChannel));
        $this->assertSame(403, $this->authorizeChannel($stranger, $ownListChannel));
        $this->assertSame(403, $this->authorizeChannel($support, $ownListChannel));

        $this->assertSame(403, $this->authorizeChannel($owner, 'private-support.tickets.999999.customer'));
    }

    public function test_guests_cannot_authorise_private_channels(): void
    {
        [$owner] = $this->makeCustomer('RT-GUEST');
        $ticket = $this->createTicket($owner);
        $this->useReverbBroadcasterForAuthRoute();

        $this->postJson('/broadcasting/auth', [
            'channel_name' => 'private-support.tickets.'.$ticket->id.'.customer',
            'socket_id' => '1234.5678',
        ])->assertUnauthorized();
    }

    public function test_admin_thread_renders_each_message_exactly_once_after_a_realtime_pointer(): void
    {
        [$customer] = $this->makeCustomer('RT-ONCE');
        $staff = $this->makeStaff(AdminRole::SupportStaff);
        $ticket = $this->createTicket($customer);

        $component = Livewire::actingAs($staff)->test(AdminSupportShow::class, ['ticket' => $ticket]);

        $message = app(SupportTicketService::class)->replyAsCustomer($customer, $ticket->fresh(), 'Arrives via broadcast');
        $component->call('receiveRealtime')->call('receiveRealtime');

        $component->assertSee('Arrives via broadcast');
        $this->assertSame(1, substr_count($component->html(), 'data-message-id="'.$message->id.'"'));
        $this->assertStringContainsString('data-support-realtime-channels="support.tickets.'.$ticket->id.'.staff"', $component->html());
    }

    public function test_customer_thread_never_shows_internal_notes_after_a_realtime_pointer(): void
    {
        [$customer] = $this->makeCustomer('RT-HIDE');
        $staff = $this->makeStaff(AdminRole::SupportStaff);
        $ticket = $this->createTicket($customer);

        $component = Livewire::actingAs($customer)
            ->test(StorefrontSupportShow::class, ['ticketCode' => $ticket->ticket_code]);

        app(SupportTicketService::class)->replyAsStaff($staff, $ticket->fresh(), 'SECRET internal context', internal: true);
        $reply = app(SupportTicketService::class)->replyAsStaff($staff, $ticket->fresh(), 'Public answer for the customer');
        $component->call('receiveRealtime');

        $component->assertSee('Public answer for the customer')->assertDontSee('SECRET internal context');
        $this->assertSame(1, substr_count($component->html(), 'data-message-id="'.$reply->id.'"'));
        $this->assertStringContainsString('data-support-realtime-channels="support.tickets.'.$ticket->id.'.customer"', $component->html());
    }

    public function test_realtime_pointer_is_rejected_for_a_ticket_the_user_does_not_own(): void
    {
        [$owner] = $this->makeCustomer('RT-FOR-OWN');
        [$stranger] = $this->makeCustomer('RT-FOR-OTH');
        $ticket = $this->createTicket($owner);

        Livewire::actingAs($stranger)
            ->test(StorefrontSupportShow::class, ['ticketCode' => $ticket->ticket_code])
            ->assertNotFound();
    }

    private function useReverbBroadcasterForAuthRoute(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);
        Broadcast::purge();
        require base_path('routes/channels.php');
    }

    private function authorizeChannel(User $user, string $channel): int
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user)
            ->postJson('/broadcasting/auth', ['channel_name' => $channel, 'socket_id' => '1234.5678'])
            ->getStatusCode();
    }

    /**
     * @return list<string>
     */
    private function channelNames(SupportMessagePosted $event): array
    {
        return collect($event->broadcastOn())->map(fn (Channel $channel): string => $channel->name)->all();
    }

    /**
     * @return array{0: User, 1: CustomerProfile}
     */
    private function makeCustomer(string $code): array
    {
        $user = User::factory()->create([
            'account_status' => AccountStatus::Active,
            'email' => strtolower($code).'@example.test',
        ]);
        $user->assignRole(CustomerRole::Customer->value);
        $profile = CustomerProfile::create(['user_id' => $user->id, 'customer_code' => $code]);

        return [$user->fresh() ?? $user, $profile];
    }

    private function makeStaff(AdminRole $role): User
    {
        $user = User::factory()->create(['account_status' => AccountStatus::Active]);
        $user->assignRole($role->value);

        return $user->fresh() ?? $user;
    }

    private function createTicket(User $customer): SupportTicket
    {
        return app(SupportTicketService::class)->createForCustomer($customer, [
            'category' => SupportTicketCategory::Other->value,
            'subject' => 'Realtime test ticket',
            'body' => 'Opening message',
            'priority' => SupportTicketPriority::Normal->value,
        ]);
    }
}
