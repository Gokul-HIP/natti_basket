<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminNotificationType;
use App\Enums\AdminRole;
use App\Enums\AgronomistRole;
use App\Enums\CustomerRole;
use App\Enums\OrderStatus;
use App\Enums\SupportTicketAuthorSide;
use App\Enums\SupportTicketCategory;
use App\Enums\SupportTicketPriority;
use App\Enums\SupportTicketStatus;
use App\Events\AdminOperationalAlertOccurred;
use App\Livewire\Admin\SupportTickets\Index as AdminSupportIndex;
use App\Livewire\Admin\SupportTickets\Show as AdminSupportShow;
use App\Livewire\Storefront\Support\Create as StorefrontSupportCreate;
use App\Livewire\Storefront\Support\Index;
use App\Livewire\Storefront\Support\Show as StorefrontSupportShow;
use App\Models\Area;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\Order;
use App\Models\ServiceArea;
use App\Models\SupportTicket;
use App\Models\SupportTicketAttachment;
use App\Models\SupportTicketMessage;
use App\Models\User;
use App\Notifications\SupportTicketCustomerNotification;
use App\Services\SupportTicketService;
use App\Support\PermissionRegistry;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SupportTicketsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_customer_can_create_and_view_own_ticket(): void
    {
        Event::fake([AdminOperationalAlertOccurred::class]);
        [$customer] = $this->makeCustomer('SUP-A');

        Livewire::actingAs($customer)
            ->test(StorefrontSupportCreate::class)
            ->set('category', SupportTicketCategory::Account->value)
            ->set('subject', 'Cannot update profile')
            ->set('body', 'My mobile number will not save.')
            ->set('priority', SupportTicketPriority::Normal->value)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $ticket = SupportTicket::query()->first();
        $this->assertNotNull($ticket);
        $this->assertSame($customer->customerProfile->id, $ticket->customer_profile_id);
        $this->assertStringStartsWith('NB-TKT-', $ticket->ticket_code);

        Event::assertDispatched(AdminOperationalAlertOccurred::class, function (AdminOperationalAlertOccurred $event): bool {
            return $event->type === AdminNotificationType::TicketCreated;
        });

        $this->actingAs($customer)
            ->get(route('storefront.support.show', $ticket->ticket_code))
            ->assertOk()
            ->assertSee('Cannot update profile');
    }

    public function test_customer_cannot_view_another_customers_ticket(): void
    {
        [$owner] = $this->makeCustomer('SUP-OWN');
        [$other] = $this->makeCustomer('SUP-OTH');
        $ticket = $this->makeTicket($owner, 'Private issue');

        $this->actingAs($other)
            ->get(route('storefront.support.show', $ticket->ticket_code))
            ->assertNotFound();
    }

    public function test_customer_can_only_link_own_order(): void
    {
        [$owner] = $this->makeCustomer('SUP-ORD-A');
        [$other] = $this->makeCustomer('SUP-ORD-B');
        $foreignOrder = $this->makeOrder($other, 'NB-ORD-FOREIGN');

        $this->expectException(ValidationException::class);

        app(SupportTicketService::class)->createForCustomer($owner, [
            'category' => SupportTicketCategory::OrderIssue->value,
            'subject' => 'Wrong order link',
            'body' => 'Trying to attach someone else order.',
            'order_id' => $foreignOrder->id,
        ]);
    }

    public function test_internal_notes_are_hidden_from_customers(): void
    {
        [$customer] = $this->makeCustomer('SUP-INT');
        $staff = $this->makeStaff(AdminRole::SupportStaff);
        $ticket = $this->makeTicket($customer, 'Quality concern');

        SupportTicketMessage::query()->create([
            'support_ticket_id' => $ticket->id,
            'author_user_id' => $staff->id,
            'author_side' => SupportTicketAuthorSide::Staff,
            'body' => 'SECRET_INTERNAL_NOTE',
            'is_internal' => true,
        ]);

        SupportTicketMessage::query()->create([
            'support_ticket_id' => $ticket->id,
            'author_user_id' => $staff->id,
            'author_side' => SupportTicketAuthorSide::Staff,
            'body' => 'Visible staff reply',
            'is_internal' => false,
        ]);

        Livewire::actingAs($customer)
            ->test(StorefrontSupportShow::class, ['ticketCode' => $ticket->ticket_code])
            ->assertSee('Visible staff reply')
            ->assertDontSee('SECRET_INTERNAL_NOTE');
    }

    public function test_support_staff_cannot_assign_but_admin_can(): void
    {
        [$customer] = $this->makeCustomer('SUP-ASN');
        $support = $this->makeStaff(AdminRole::SupportStaff);
        $admin = $this->makeStaff(AdminRole::Admin);
        $assignee = $this->makeStaff(AdminRole::SupportStaff);
        $ticket = $this->makeTicket($customer, 'Needs assignment');

        Livewire::actingAs($support)
            ->test(AdminSupportShow::class, ['ticket' => $ticket])
            ->set('assigneeId', (string) $assignee->id)
            ->call('assign')
            ->assertForbidden();

        Livewire::actingAs($admin)
            ->test(AdminSupportShow::class, ['ticket' => $ticket->fresh()])
            ->set('assigneeId', (string) $assignee->id)
            ->call('assign')
            ->assertHasNoErrors();

        $this->assertSame($assignee->id, $ticket->fresh()?->assigned_to);
        $this->assertSame(SupportTicketStatus::Assigned, $ticket->fresh()?->status);
    }

    public function test_customer_reply_reopens_resolved_ticket(): void
    {
        Event::fake([AdminOperationalAlertOccurred::class]);
        [$customer] = $this->makeCustomer('SUP-REOPEN');
        $ticket = $this->makeTicket($customer, 'Resolved earlier', SupportTicketStatus::Resolved);

        Livewire::actingAs($customer)
            ->test(StorefrontSupportShow::class, ['ticketCode' => $ticket->ticket_code])
            ->set('body', 'Still not fixed, please reopen.')
            ->call('reply')
            ->assertHasNoErrors();

        $fresh = $ticket->fresh();
        $this->assertSame(SupportTicketStatus::Open, $fresh?->status);
        $this->assertNull($fresh?->resolved_at);
    }

    public function test_staff_reply_notifies_customer_and_resolve_notifies_customer(): void
    {
        Notification::fake();
        [$customer] = $this->makeCustomer('SUP-MAIL');
        $staff = $this->makeStaff(AdminRole::SupportStaff);
        $ticket = $this->makeTicket($customer, 'Delivery delay');

        app(SupportTicketService::class)->replyAsStaff(
            $staff,
            $ticket,
            'We are checking with the hub.',
            false,
            [],
            SupportTicketStatus::PendingCustomer,
        );

        Notification::assertSentTo($customer, SupportTicketCustomerNotification::class);

        app(SupportTicketService::class)->updateStatus($staff, $ticket->fresh() ?? $ticket, SupportTicketStatus::Resolved);

        Notification::assertSentTo($customer, SupportTicketCustomerNotification::class, function (SupportTicketCustomerNotification $notification): bool {
            return str_contains($notification->subjectLine, 'resolved');
        });
    }

    public function test_attachment_download_requires_authorization(): void
    {
        Storage::fake('local');
        [$owner] = $this->makeCustomer('SUP-ATT-A');
        [$other] = $this->makeCustomer('SUP-ATT-B');
        $ticket = $this->makeTicket($owner, 'With attachment');
        $message = SupportTicketMessage::query()->create([
            'support_ticket_id' => $ticket->id,
            'author_user_id' => $owner->id,
            'author_side' => SupportTicketAuthorSide::Customer,
            'body' => 'See photo',
            'is_internal' => false,
        ]);

        $path = 'support-tickets/'.$ticket->id.'/sample.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4 fake');

        $attachment = SupportTicketAttachment::query()->create([
            'support_ticket_id' => $ticket->id,
            'support_ticket_message_id' => $message->id,
            'uploaded_by' => $owner->id,
            'disk' => 'local',
            'path' => $path,
            'original_name' => 'sample.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 12,
        ]);

        $this->actingAs($other)
            ->get(route('support.attachments.download', $attachment))
            ->assertForbidden();

        $this->actingAs($other)
            ->get(route('support.attachments.inline', $attachment))
            ->assertForbidden();

        $this->actingAs($owner)
            ->get(route('support.attachments.download', $attachment))
            ->assertOk();
    }

    public function test_invalid_attachment_mime_is_rejected(): void
    {
        Storage::fake('local');
        [$customer] = $this->makeCustomer('SUP-MIME');

        $file = UploadedFile::fake()->create('notes.txt', 10, 'text/plain');

        $this->expectException(ValidationException::class);

        app(SupportTicketService::class)->createForCustomer($customer, [
            'category' => SupportTicketCategory::Other->value,
            'subject' => 'Bad file',
            'body' => 'Should reject text file.',
            'attachments' => [$file],
        ]);
    }

    public function test_staff_without_permission_cannot_access_admin_queue(): void
    {
        $accounts = $this->makeStaff(AdminRole::AccountsStaff);

        $this->actingAs($accounts)
            ->get(route('admin.support-tickets.index'))
            ->assertForbidden();
    }

    public function test_admin_index_lists_tickets(): void
    {
        [$customer] = $this->makeCustomer('SUP-LIST');
        $admin = $this->makeStaff(AdminRole::Admin);
        $this->makeTicket($customer, 'List me please');

        Livewire::actingAs($admin)
            ->test(AdminSupportIndex::class)
            ->assertSee('List me please')
            ->assertSee('NB-TKT-');
    }

    public function test_customer_status_filter_limits_list(): void
    {
        [$customer] = $this->makeCustomer('SUP-FILTER');
        $this->makeTicket($customer, 'Open ticket subject');
        $this->makeTicket($customer, 'Resolved ticket subject', SupportTicketStatus::Resolved);

        Livewire::actingAs($customer)
            ->test(Index::class)
            ->call('setStatusFilter', 'resolved')
            ->assertSee('Resolved ticket subject')
            ->assertDontSee('Open ticket subject');
    }

    public function test_multiple_attachments_are_stored_for_a_ticket_message(): void
    {
        Storage::fake('local');
        Event::fake([AdminOperationalAlertOccurred::class]);
        [$customer] = $this->makeCustomer('SUP-MULTI');

        $files = [
            UploadedFile::fake()->image('one.jpg'),
            UploadedFile::fake()->image('two.png'),
            UploadedFile::fake()->createWithContent('note.pdf', "%PDF-1.4\n%fake"),
        ];

        $ticket = app(SupportTicketService::class)->createForCustomer($customer, [
            'category' => SupportTicketCategory::Other->value,
            'subject' => 'Multi attach',
            'body' => 'Please review these files.',
            'attachments' => $files,
        ]);

        $this->assertSame(3, $ticket->attachments()->count());
        $this->assertSame(3, $ticket->messages()->first()?->attachments()->count());

        $image = $ticket->attachments()->where('mime', 'like', 'image/%')->first();
        $this->assertNotNull($image);

        $this->actingAs($customer)
            ->get(route('support.attachments.inline', $image))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_permission_registry_includes_support_permissions_and_role_count_unchanged(): void
    {
        $names = PermissionRegistry::allNames();
        $this->assertContains('support.view', $names);
        $this->assertContains('support.assign', $names);
        $this->assertContains('support.respond', $names);
        $this->assertContains('support.resolve', $names);

        $expectedRoles = count(AdminRole::cases()) + count(CustomerRole::cases()) + count(AgronomistRole::cases());
        $this->assertSame($expectedRoles, Role::query()->count());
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
        $profile = CustomerProfile::create([
            'user_id' => $user->id,
            'customer_code' => $code,
        ]);

        return [$user->fresh() ?? $user, $profile];
    }

    private function makeStaff(AdminRole $role): User
    {
        $user = User::factory()->create(['account_status' => AccountStatus::Active]);
        $user->assignRole($role->value);

        return $user->fresh() ?? $user;
    }

    private function makeTicket(User $customer, string $subject, SupportTicketStatus $status = SupportTicketStatus::Open): SupportTicket
    {
        $profile = $customer->customerProfile;
        abort_unless($profile !== null, 500);

        return SupportTicket::query()->create([
            'ticket_code' => 'NB-TKT-'.str_pad((string) fake()->unique()->numberBetween(1, 99999), 5, '0', STR_PAD_LEFT),
            'customer_profile_id' => $profile->id,
            'category' => SupportTicketCategory::Other,
            'subject' => $subject,
            'priority' => SupportTicketPriority::Normal,
            'status' => $status,
            'created_by' => $customer->id,
            'last_customer_reply_at' => now(),
            'resolved_at' => $status === SupportTicketStatus::Resolved ? now() : null,
            'closed_at' => $status === SupportTicketStatus::Closed ? now() : null,
        ]);
    }

    private function makeOrder(User $customer, string $orderCode): Order
    {
        $profile = $customer->customerProfile;
        abort_unless($profile !== null, 500);

        $city = City::query()->firstOrCreate(
            ['name' => 'SupportCity'],
            ['state' => 'KA', 'country_code' => 'IN', 'is_active' => true],
        );
        $area = Area::query()->firstOrCreate(
            ['city_id' => $city->id, 'name' => 'SupportArea'],
            ['is_active' => true],
        );
        $serviceArea = ServiceArea::query()->firstOrCreate(
            ['area_id' => $area->id, 'pincode' => '560201'],
            [
                'delivery_charge_paise' => 0,
                'is_active' => true,
            ],
        );
        $address = CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $serviceArea->id,
            'city' => $city->name,
            'area' => $area->name,
            'label' => 'Home',
            'recipient_name' => $customer->name,
            'recipient_mobile' => '9900000001',
            'address_line_1' => '1 Support Road',
            'pincode' => '560201',
            'is_default' => true,
        ]);

        return Order::query()->create([
            'order_code' => $orderCode,
            'customer_profile_id' => $profile->id,
            'customer_address_id' => $address->id,
            'service_area_id' => $serviceArea->id,
            'delivery_address_snapshot' => ['label' => 'home'],
            'order_status' => OrderStatus::Placed,
            'payment_status' => 'paid',
            'reservation_status' => 'unreserved',
            'delivery_status' => 'unassigned',
            'subtotal_paise' => 4000,
            'discount_paise' => 0,
            'delivery_charge_paise' => 0,
            'payable_amount_paise' => 4000,
            'currency' => 'INR',
            'source_channel' => 'storefront',
        ]);
    }
}
