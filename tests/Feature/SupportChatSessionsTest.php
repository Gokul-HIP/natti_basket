<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\SupportTicketAuthorSide;
use App\Enums\SupportTicketCategory;
use App\Enums\SupportTicketEventType;
use App\Enums\SupportTicketPriority;
use App\Enums\SupportTicketStatus;
use App\Events\SupportChatSessionChanged;
use App\Livewire\Admin\SupportTickets\Show as AdminSupportShow;
use App\Livewire\Storefront\Support\Show as StorefrontSupportShow;
use App\Models\CustomerProfile;
use App\Models\SupportChatSession;
use App\Models\SupportTicket;
use App\Models\SupportTicketEvent;
use App\Models\SupportTicketMessage;
use App\Models\User;
use App\Services\SupportChatSessionService;
use App\Services\SupportTicketService;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class SupportChatSessionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        config([
            'naatibasket.support_chat.session_minutes' => 60,
            'naatibasket.support_chat.extension_minutes' => 30,
            'naatibasket.support_chat.expiring_minutes' => 5,
        ]);
    }

    public function test_creating_a_ticket_starts_a_session_with_the_configured_duration(): void
    {
        config(['naatibasket.support_chat.session_minutes' => 45]);
        [$customer] = $this->makeCustomer('CS-NEW');

        $ticket = $this->createTicketViaService($customer);

        $session = SupportChatSession::query()->where('support_ticket_id', $ticket->id)->sole();
        $this->assertTrue($session->isActive());
        $this->assertSame($customer->id, $session->started_by);
        $this->assertEqualsWithDelta(45 * 60, $session->started_at->diffInSeconds($session->expires_at), 1);
        $this->assertSame(0, $session->extension_count);
        $this->assertTrue(
            SupportTicketEvent::query()
                ->where('support_ticket_id', $ticket->id)
                ->where('event_type', SupportTicketEventType::SessionStarted)
                ->exists()
        );
    }

    public function test_customer_cannot_reply_after_expiry_and_history_is_preserved(): void
    {
        [$customer] = $this->makeCustomer('CS-EXP');
        $ticket = $this->createTicketViaService($customer);
        $service = app(SupportTicketService::class);
        $service->replyAsCustomer($customer, $ticket->fresh(), 'Still before expiry');

        $this->travel(61)->minutes();

        try {
            $service->replyAsCustomer($customer, $ticket->fresh(), 'Too late');
            $this->fail('Reply after expiry must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('body', $exception->errors());
        }

        $this->assertSame(2, SupportTicketMessage::query()->where('support_ticket_id', $ticket->id)->count());
        $this->assertFalse(SupportTicketMessage::query()->where('body', 'Too late')->exists());
        $this->assertSame(1, SupportChatSession::query()->where('support_ticket_id', $ticket->id)->count());
        $this->assertDatabaseHas('support_tickets', ['id' => $ticket->id]);
        $this->assertTrue(
            SupportTicketEvent::query()
                ->where('support_ticket_id', $ticket->id)
                ->where('event_type', SupportTicketEventType::SessionExpired)
                ->exists(),
            'A rejected reply must record the expiry exactly where the server first noticed it.'
        );
    }

    public function test_message_is_accepted_right_before_expiry_and_rejected_at_the_boundary(): void
    {
        [$customer] = $this->makeCustomer('CS-EDGE');
        $ticket = $this->createTicketViaService($customer);
        $expiresAt = SupportChatSession::query()->where('support_ticket_id', $ticket->id)->sole()->expires_at;
        $service = app(SupportTicketService::class);

        $this->travelTo($expiresAt->copy()->subSecond());
        $service->replyAsCustomer($customer, $ticket->fresh(), 'Just in time');

        $this->travelTo($expiresAt->copy());
        $this->expectException(ValidationException::class);
        $service->replyAsCustomer($customer, $ticket->fresh(), 'Exactly at expiry');
    }

    public function test_staff_cannot_reply_after_expiry_but_can_still_add_internal_notes(): void
    {
        [$customer] = $this->makeCustomer('CS-STAFF-EXP');
        $staff = $this->makeStaff(AdminRole::SupportStaff);
        $ticket = $this->createTicketViaService($customer);
        $service = app(SupportTicketService::class);

        $this->travel(61)->minutes();

        try {
            $service->replyAsStaff($staff, $ticket->fresh(), 'Public reply after expiry');
            $this->fail('Staff reply after expiry must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('body', $exception->errors());
        }

        $note = $service->replyAsStaff($staff, $ticket->fresh(), 'Internal context note', internal: true);
        $this->assertTrue($note->is_internal);
        $this->assertFalse(SupportTicketMessage::query()->where('body', 'Public reply after expiry')->exists());
    }

    public function test_support_staff_can_extend_an_expired_session_and_both_sides_can_reply_again(): void
    {
        Event::fake([SupportChatSessionChanged::class]);
        [$customer] = $this->makeCustomer('CS-EXT');
        $staff = $this->makeStaff(AdminRole::SupportStaff);
        $ticket = $this->createTicketViaService($customer);
        $service = app(SupportTicketService::class);
        $service->replyAsCustomer($customer, $ticket->fresh(), 'Before expiry');

        $this->travel(90)->minutes();

        Livewire::actingAs($staff)
            ->test(AdminSupportShow::class, ['ticket' => $ticket])
            ->call('extendSession')
            ->assertHasNoErrors();

        $session = SupportChatSession::query()->where('support_ticket_id', $ticket->id)->open()->sole();
        $this->assertTrue($session->isActive());
        $this->assertSame(1, $session->extension_count);
        $this->assertSame($staff->id, $session->last_extended_by);
        $this->assertNotNull($session->last_extended_at);
        $this->assertEqualsWithDelta(30 * 60, now()->diffInSeconds($session->expires_at), 2);

        $reopenEvent = SupportTicketEvent::query()
            ->where('support_ticket_id', $ticket->id)
            ->where('event_type', SupportTicketEventType::SessionReopened)
            ->sole();
        $this->assertSame($staff->id, $reopenEvent->actor_user_id);
        Event::assertDispatched(SupportChatSessionChanged::class, fn (SupportChatSessionChanged $event): bool => $event->change === 'reopened');

        $service->replyAsCustomer($customer, $ticket->fresh(), 'Back again');
        $service->replyAsStaff($staff, $ticket->fresh(), 'Welcome back');

        $this->assertSame(4, SupportTicketMessage::query()->where('support_ticket_id', $ticket->id)->count());
    }

    public function test_extending_an_active_session_adds_time_and_records_who_and_when(): void
    {
        Event::fake([SupportChatSessionChanged::class]);
        [$customer] = $this->makeCustomer('CS-ACT');
        $staff = $this->makeStaff(AdminRole::Admin);
        $ticket = $this->createTicketViaService($customer);
        $before = SupportChatSession::query()->where('support_ticket_id', $ticket->id)->sole()->expires_at;

        $result = app(SupportChatSessionService::class)->extend($staff, $ticket->fresh());

        $this->assertSame('extended', $result['outcome']);
        $this->assertEqualsWithDelta(30 * 60, $before->diffInSeconds($result['session']->expires_at), 1);
        $this->assertSame($staff->id, $result['session']->last_extended_by);
        Event::assertDispatched(SupportChatSessionChanged::class, fn (SupportChatSessionChanged $event): bool => $event->change === 'extended');
        $this->assertTrue(
            SupportTicketEvent::query()
                ->where('support_ticket_id', $ticket->id)
                ->where('event_type', SupportTicketEventType::SessionExtended)
                ->where('actor_user_id', $staff->id)
                ->exists()
        );
    }

    public function test_staff_without_respond_permission_cannot_extend(): void
    {
        [$customer] = $this->makeCustomer('CS-NOAUTH');
        $viewOnly = User::factory()->create(['account_status' => AccountStatus::Active]);
        $viewOnly->givePermissionTo('support.view');
        $accounts = $this->makeStaff(AdminRole::AccountsStaff);
        $ticket = $this->createTicketViaService($customer);
        $before = SupportChatSession::query()->where('support_ticket_id', $ticket->id)->sole()->expires_at;

        Livewire::actingAs($viewOnly->fresh())
            ->test(AdminSupportShow::class, ['ticket' => $ticket])
            ->assertDontSee('data-testid="support-session-extend"', false)
            ->call('extendSession')
            ->assertForbidden();

        Livewire::actingAs($accounts)
            ->test(AdminSupportShow::class, ['ticket' => $ticket])
            ->assertForbidden();

        $session = SupportChatSession::query()->where('support_ticket_id', $ticket->id)->sole();
        $this->assertTrue($before->equalTo($session->expires_at));
        $this->assertSame(0, $session->extension_count);
    }

    public function test_customer_cannot_extend_their_own_session(): void
    {
        [$customer] = $this->makeCustomer('CS-SELF');
        $ticket = $this->createTicketViaService($customer);
        $before = SupportChatSession::query()->where('support_ticket_id', $ticket->id)->sole()->expires_at;

        try {
            app(SupportChatSessionService::class)->extend($customer, $ticket->fresh());
            $this->fail('A customer must not be able to extend a session.');
        } catch (AuthorizationException) {
            $this->assertTrue($before->equalTo(SupportChatSession::query()->where('support_ticket_id', $ticket->id)->sole()->expires_at));
        }

        Livewire::actingAs($customer)
            ->test(StorefrontSupportShow::class, ['ticketCode' => $ticket->ticket_code])
            ->assertDontSee('support-session-extend')
            ->assertSee('Chat session active');
    }

    public function test_duplicate_extension_requests_are_safe_and_never_create_a_second_open_session(): void
    {
        [$customer] = $this->makeCustomer('CS-DUP');
        $staff = $this->makeStaff(AdminRole::SupportStaff);
        $ticket = $this->createTicketViaService($customer);
        $sessions = app(SupportChatSessionService::class);

        $first = $sessions->extend($staff, $ticket->fresh());
        $second = $sessions->extend($staff, $ticket->fresh());

        $this->assertSame('extended', $first['outcome']);
        $this->assertSame('duplicate', $second['outcome']);
        $this->assertTrue($first['session']->expires_at->equalTo($second['session']->fresh()->expires_at));
        $this->assertSame(1, SupportChatSession::query()->where('support_ticket_id', $ticket->id)->open()->count());
        $this->assertSame(1, $second['session']->fresh()->extension_count);
    }

    public function test_database_rejects_a_second_open_session_for_the_same_ticket(): void
    {
        [$customer] = $this->makeCustomer('CS-UNIQ');
        $ticket = $this->createTicketViaService($customer);

        $this->expectException(QueryException::class);
        SupportChatSession::factory()->create(['support_ticket_id' => $ticket->id]);
    }

    public function test_sweep_records_expiry_once_and_is_idempotent(): void
    {
        Event::fake([SupportChatSessionChanged::class]);
        [$customer] = $this->makeCustomer('CS-SWEEP');
        $ticket = $this->createTicketViaService($customer);
        $sessions = app(SupportChatSessionService::class);

        $this->assertSame(0, $sessions->sweepExpired());

        $this->travel(61)->minutes();
        $this->artisan('support:expire-chat-sessions')->assertSuccessful();
        $this->assertSame(0, $sessions->sweepExpired());

        $this->assertSame(
            1,
            SupportTicketEvent::query()
                ->where('support_ticket_id', $ticket->id)
                ->where('event_type', SupportTicketEventType::SessionExpired)
                ->count()
        );
        Event::assertDispatched(SupportChatSessionChanged::class, fn (SupportChatSessionChanged $event): bool => $event->change === 'expired');
        $this->assertSame('expired', $sessions->describe($ticket->fresh())['state']);
    }

    public function test_legacy_ticket_without_a_session_starts_one_on_the_first_reply(): void
    {
        [$customer] = $this->makeCustomer('CS-LEGACY');
        $ticket = $this->makeLegacyTicket($customer);
        $this->assertSame('none', app(SupportChatSessionService::class)->describe($ticket)['state']);

        app(SupportTicketService::class)->replyAsCustomer($customer, $ticket, 'Hello again');

        $session = SupportChatSession::query()->where('support_ticket_id', $ticket->id)->sole();
        $this->assertTrue($session->isActive());
    }

    public function test_closing_a_ticket_ends_the_session_and_blocks_extension(): void
    {
        [$customer] = $this->makeCustomer('CS-CLOSE');
        $admin = $this->makeStaff(AdminRole::Admin);
        $ticket = $this->createTicketViaService($customer);

        app(SupportTicketService::class)->updateStatus($admin, $ticket->fresh(), SupportTicketStatus::Closed);

        $session = SupportChatSession::query()->where('support_ticket_id', $ticket->id)->sole();
        $this->assertNotNull($session->ended_at);
        $this->assertSame('closed', $session->ended_reason);

        $this->expectException(ValidationException::class);
        app(SupportChatSessionService::class)->extend($admin, $ticket->fresh());
    }

    public function test_customer_reply_on_a_resolved_ticket_with_an_expired_session_reopens_with_a_new_session(): void
    {
        [$customer] = $this->makeCustomer('CS-RESOLVED');
        $staff = $this->makeStaff(AdminRole::SupportStaff);
        $ticket = $this->createTicketViaService($customer);
        $service = app(SupportTicketService::class);
        $service->updateStatus($staff, $ticket->fresh(), SupportTicketStatus::Resolved);

        $this->travel(120)->minutes();
        $service->replyAsCustomer($customer, $ticket->fresh(), 'Actually it still happens');

        $this->assertSame(SupportTicketStatus::Open, $ticket->fresh()->status);
        $this->assertSame(2, SupportChatSession::query()->where('support_ticket_id', $ticket->id)->count());
        $this->assertSame(1, SupportChatSession::query()->where('support_ticket_id', $ticket->id)->open()->count());
        $this->assertTrue(SupportChatSession::query()->where('support_ticket_id', $ticket->id)->open()->sole()->isActive());
        $this->assertSame(2, SupportTicketMessage::query()->where('support_ticket_id', $ticket->id)->count());
    }

    public function test_customer_ui_shows_the_session_state_and_hides_the_composer_when_expired(): void
    {
        [$customer] = $this->makeCustomer('CS-UI');
        $ticket = $this->createTicketViaService($customer);

        Livewire::actingAs($customer)
            ->test(StorefrontSupportShow::class, ['ticketCode' => $ticket->ticket_code])
            ->assertSee('Chat session active')
            ->assertSee('data-testid="support-reply-form"', false);

        $this->travel(61)->minutes();

        Livewire::actingAs($customer)
            ->test(StorefrontSupportShow::class, ['ticketCode' => $ticket->ticket_code])
            ->assertSee('Session expired')
            ->assertSee('support-session-expired-note')
            ->assertDontSee('data-testid="support-reply-form"', false);
    }

    public function test_admin_ui_shows_extend_for_authorised_staff_and_pauses_replies_when_expired(): void
    {
        [$customer] = $this->makeCustomer('CS-ADMUI');
        $staff = $this->makeStaff(AdminRole::SupportStaff);
        $ticket = $this->createTicketViaService($customer);

        $this->travel(61)->minutes();

        Livewire::actingAs($staff)
            ->test(AdminSupportShow::class, ['ticket' => $ticket])
            ->assertSee('support-session-extend')
            ->assertSee('admin-session-paused-note')
            ->set('body', 'Trying to reply')
            ->call('reply')
            ->assertHasErrors(['body']);

        $this->assertFalse(SupportTicketMessage::query()->where('body', 'Trying to reply')->exists());
    }

    public function test_refresh_session_records_expiry_only_when_the_server_clock_agrees(): void
    {
        [$customer] = $this->makeCustomer('CS-REFRESH');
        $ticket = $this->createTicketViaService($customer);

        Livewire::actingAs($customer)
            ->test(StorefrontSupportShow::class, ['ticketCode' => $ticket->ticket_code])
            ->call('refreshSession');
        $this->assertFalse(SupportTicketEvent::query()->where('event_type', SupportTicketEventType::SessionExpired)->exists());

        $this->travel(61)->minutes();
        Livewire::actingAs($customer)
            ->test(StorefrontSupportShow::class, ['ticketCode' => $ticket->ticket_code])
            ->call('refreshSession');
        $this->assertTrue(SupportTicketEvent::query()->where('event_type', SupportTicketEventType::SessionExpired)->exists());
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

    private function createTicketViaService(User $customer): SupportTicket
    {
        return app(SupportTicketService::class)->createForCustomer($customer, [
            'category' => SupportTicketCategory::Other->value,
            'subject' => 'Session test ticket',
            'body' => 'Opening message',
        ]);
    }

    private function makeLegacyTicket(User $customer): SupportTicket
    {
        $ticket = SupportTicket::query()->create([
            'ticket_code' => 'NB-TKT-'.str_pad((string) fake()->unique()->numberBetween(1, 99999), 5, '0', STR_PAD_LEFT),
            'customer_profile_id' => $customer->customerProfile->id,
            'category' => SupportTicketCategory::Other,
            'subject' => 'Legacy ticket',
            'priority' => SupportTicketPriority::Normal,
            'status' => SupportTicketStatus::Open,
            'created_by' => $customer->id,
            'last_customer_reply_at' => now(),
        ]);
        SupportTicketMessage::query()->create([
            'support_ticket_id' => $ticket->id,
            'author_user_id' => $customer->id,
            'author_side' => SupportTicketAuthorSide::Customer,
            'body' => 'Old message',
            'is_internal' => false,
        ]);

        return $ticket;
    }
}
