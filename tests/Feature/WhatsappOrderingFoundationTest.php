<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\CustomerRole;
use App\Enums\RegistrationSource;
use App\Jobs\ProcessWhatsappInboundMessage;
use App\Livewire\Storefront\Login;
use App\Models\Area;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\ServiceArea;
use App\Models\User;
use App\Models\WhatsappInboundMessage;
use App\Models\WhatsappOrderLink;
use App\Services\CustomerPortalService;
use App\Services\WhatsJetClient;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class WhatsappOrderingFoundationTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'hook-secret-123';

    private const PHONE_NUMBER_ID = '1098765432';

    private const SEND_INTERACTIVE_URL = 'https://wa.codebliss.in/api/vendor-uid-1/contact/send-interactive-message';

    private const SEND_TEXT_URL = 'https://wa.codebliss.in/api/vendor-uid-1/contact/send-message';

    private int $messageSequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        config([
            'whatsjet.base_url' => 'https://wa.codebliss.in/api',
            'whatsjet.vendor_uid' => 'vendor-uid-1',
            'whatsjet.token' => 'test-whatsjet-token',
            'whatsjet.webhook_secret' => self::SECRET,
            'whatsjet.phone_number_id' => self::PHONE_NUMBER_ID,
        ]);

        Http::preventStrayRequests();
    }

    public function test_wrong_or_unconfigured_secret_returns_404(): void
    {
        $this->fakeWhatsJet();

        $this->postJson('/webhooks/whatsjet/not-the-secret', $this->payload())->assertNotFound();

        config(['whatsjet.webhook_secret' => '']);
        $this->postJson('/webhooks/whatsjet/anything', $this->payload())->assertNotFound();

        $this->assertDatabaseCount('whatsapp_inbound_messages', 0);
        Http::assertNothingSent();
    }

    public function test_status_empty_body_old_and_foreign_number_payloads_are_ignored(): void
    {
        $this->fakeWhatsJet();

        $ignoredPayloads = [
            $this->payload(message: ['status' => 'delivered']),
            $this->payload(body: '   '),
            $this->payload(message: ['is_new_message' => false]),
            $this->payload(message: ['whatsapp_business_phone_number_id' => '999']),
        ];

        foreach ($ignoredPayloads as $payload) {
            $this->postJson($this->webhookUrl(), $payload)
                ->assertOk()
                ->assertJson(['status' => 'ignored']);
        }

        $this->assertDatabaseCount('whatsapp_inbound_messages', 0);
        $this->assertDatabaseCount('whatsapp_order_links', 0);
        Http::assertNothingSent();
    }

    public function test_webhook_stores_message_and_defers_work_to_a_queued_job(): void
    {
        Queue::fake();

        $this->postJson($this->webhookUrl(), $this->payload())
            ->assertOk()
            ->assertJson(['status' => 'queued']);

        $inbound = WhatsappInboundMessage::sole();
        $this->assertNull($inbound->processed_at);
        Queue::assertPushed(ProcessWhatsappInboundMessage::class, fn ($job) => $job->inboundMessageId === $inbound->id);
        $this->assertDatabaseCount('whatsapp_order_links', 0);
    }

    public function test_duplicate_whatsapp_message_id_is_handled_once(): void
    {
        $this->fakeWhatsJet();
        $payload = $this->payload();

        $this->postJson($this->webhookUrl(), $payload)->assertJson(['status' => 'queued']);
        $this->postJson($this->webhookUrl(), $payload)->assertOk()->assertJson(['status' => 'duplicate']);

        $this->assertDatabaseCount('whatsapp_inbound_messages', 1);
        $this->assertDatabaseCount('whatsapp_order_links', 1);
        Http::assertSentCount(1);
    }

    public function test_greeting_from_new_number_creates_passwordless_whatsapp_customer(): void
    {
        $this->fakeWhatsJet();

        $this->postJson($this->webhookUrl(), $this->payload(phone: '919876543210', body: ' Hello '))->assertOk();

        $user = User::query()->where('mobile_number', '+919876543210')->sole();
        $this->assertSame('Ravi Kumar', $user->name);
        $this->assertNull($user->password);
        $this->assertNull($user->email);
        $this->assertNotNull($user->mobile_verified_at);
        $this->assertTrue($user->hasRole(CustomerRole::Customer->value));
        $this->assertSame(RegistrationSource::Whatsapp, $user->customerProfile->registration_source);
        $this->assertNotNull(WhatsappInboundMessage::sole()->processed_at);
    }

    public function test_ten_digit_and_country_code_numbers_resolve_to_the_same_customer(): void
    {
        $this->fakeWhatsJet();

        $this->postJson($this->webhookUrl(), $this->payload(phone: '9876543210'))->assertOk();
        $this->travel(3)->minutes();
        $this->postJson($this->webhookUrl(), $this->payload(phone: '+91 98765 43210'))->assertOk();
        $this->travel(3)->minutes();
        $this->postJson($this->webhookUrl(), $this->payload(phone: '919876543210'))->assertOk();

        $this->assertSame(1, User::query()->count());
        $this->assertSame(1, CustomerProfile::query()->count());
        $this->assertSame(3, WhatsappOrderLink::query()->where('phone', '919876543210')->count());
    }

    public function test_existing_customer_is_reused_without_changing_name_or_password(): void
    {
        $this->fakeWhatsJet();
        $existing = $this->createCustomer('9876543210', 'Lakshmi Rao');
        $originalPassword = $existing->user->password;

        $this->postJson($this->webhookUrl(), $this->payload(phone: '919876543210'))->assertOk();

        $this->assertSame(1, User::query()->count());
        $user = $existing->user->fresh();
        $this->assertSame('Lakshmi Rao', $user->name);
        $this->assertSame($originalPassword, $user->password);
        $this->assertNotNull($user->mobile_verified_at);
        $this->assertSame($existing->id, WhatsappOrderLink::sole()->customer_profile_id);
    }

    public function test_greeting_creates_hashed_link_and_sends_cta_message(): void
    {
        $this->fakeWhatsJet();

        $this->postJson($this->webhookUrl(), $this->payload(body: 'HI'))->assertOk();

        $token = $this->sentToken();
        $link = WhatsappOrderLink::sole();

        $this->assertSame(hash('sha256', $token), $link->token_hash);
        $this->assertNotSame($token, $link->token_hash);
        $this->assertSame('919876543210', $link->phone);
        $this->assertTrue($link->expires_at->between(now()->addMinutes(119), now()->addMinutes(121)));
        $this->assertDatabaseMissing('whatsapp_order_links', ['token_hash' => $token]);
        $this->assertStringNotContainsString($token, json_encode(WhatsappOrderLink::query()->get()->toArray()));

        Http::assertSent(function (Request $request) use ($token): bool {
            return $request->url() === self::SEND_INTERACTIVE_URL
                && $request->hasHeader('Authorization', 'Bearer test-whatsjet-token')
                && $request['phone_number'] === '919876543210'
                && $request['interactive_type'] === 'cta_url'
                && $request['body_text'] === 'Welcome to Naati Fresh. Tap below to order fresh vegetables'
                && $request['cta_url']['display_text'] === 'Order now'
                && $request['cta_url']['url'] === route('whatsapp.order-link', ['token' => $token]);
        });
    }

    public function test_non_greeting_message_is_recorded_without_reply_or_customer(): void
    {
        $this->fakeWhatsJet();

        $this->postJson($this->webhookUrl(), $this->payload(body: 'what is the price of tomato?'))->assertOk();

        $this->assertNotNull(WhatsappInboundMessage::sole()->processed_at);
        $this->assertSame(0, User::query()->count());
        Http::assertNothingSent();
    }

    public function test_only_one_new_link_per_phone_every_two_minutes(): void
    {
        $this->fakeWhatsJet();

        $this->postJson($this->webhookUrl(), $this->payload())->assertOk();
        $this->travel(90)->seconds();
        $this->postJson($this->webhookUrl(), $this->payload())->assertOk();

        $this->assertDatabaseCount('whatsapp_order_links', 1);
        // One link message plus the single short "already sent" reply for the repeat greeting.
        Http::assertSentCount(2);

        $this->travel(60)->seconds();
        $this->postJson($this->webhookUrl(), $this->payload())->assertOk();

        $this->assertDatabaseCount('whatsapp_order_links', 2);
        Http::assertSentCount(3);
    }

    public function test_a_repeat_greeting_inside_two_minutes_gets_one_short_reply_and_never_a_second_link(): void
    {
        $this->fakeWhatsJet();

        $this->postJson($this->webhookUrl(), $this->payload(body: 'Hi'))->assertOk();
        $this->travel(20)->seconds();
        $this->postJson($this->webhookUrl(), $this->payload(body: 'Hi'))->assertOk();
        $this->travel(20)->seconds();
        $this->postJson($this->webhookUrl(), $this->payload(body: 'hello'))->assertOk();
        $this->travel(20)->seconds();
        $this->postJson($this->webhookUrl(), $this->payload(body: 'Hi'))->assertOk();

        $this->assertDatabaseCount('whatsapp_order_links', 1);

        $textReplies = Http::recorded(fn (Request $request): bool => $request->url() === self::SEND_TEXT_URL);
        $this->assertCount(1, $textReplies, 'The short reply is sent at most once per two-minute window.');
        $this->assertSame('919876543210', $textReplies->first()[0]['phone_number']);
        $this->assertSame('Your order link was just sent. Please check the message above.', $textReplies->first()[0]['message_body']);

        $linkMessages = Http::recorded(fn (Request $request): bool => $request->url() === self::SEND_INTERACTIVE_URL);
        $this->assertCount(1, $linkMessages);
        $this->assertSame(4, WhatsappInboundMessage::query()->whereNotNull('processed_at')->count());
    }

    public function test_the_short_reply_is_available_again_in_the_next_window_and_a_failed_reply_can_be_retried(): void
    {
        $this->fakeWhatsJet();

        $this->postJson($this->webhookUrl(), $this->payload())->assertOk();
        $this->travel(30)->seconds();
        $this->postJson($this->webhookUrl(), $this->payload())->assertOk();
        $this->assertCount(1, Http::recorded(fn (Request $request): bool => $request->url() === self::SEND_TEXT_URL));

        // Two minutes after the first link a new link is issued; a repeat after that gets its own short reply.
        $this->travel(95)->seconds();
        $this->postJson($this->webhookUrl(), $this->payload())->assertOk();
        $this->assertDatabaseCount('whatsapp_order_links', 2);
        $this->travel(30)->seconds();
        $this->postJson($this->webhookUrl(), $this->payload())->assertOk();
        $this->assertCount(2, Http::recorded(fn (Request $request): bool => $request->url() === self::SEND_TEXT_URL));
        $this->assertDatabaseCount('whatsapp_order_links', 2);
    }

    public function test_a_repeat_greeting_from_a_staff_number_gets_no_link_and_no_reply(): void
    {
        $this->fakeWhatsJet();
        User::factory()->create([
            'mobile_number' => '9876543210',
            'account_status' => AccountStatus::Active,
        ]);

        $this->postJson($this->webhookUrl(), $this->payload(body: 'Hi'))->assertOk();
        $this->postJson($this->webhookUrl(), $this->payload(body: 'Hi'))->assertOk();

        $this->assertDatabaseCount('whatsapp_order_links', 0);
        Http::assertNothingSent();
    }

    public function test_failed_cta_delivery_discards_link_so_next_greeting_is_not_rate_limited(): void
    {
        Http::fake([self::SEND_INTERACTIVE_URL => Http::response(['result' => 'failed', 'message' => 'Invalid number'], 200)]);

        $this->postJson($this->webhookUrl(), $this->payload())->assertOk();

        $this->assertDatabaseCount('whatsapp_order_links', 0);
        $this->assertNotNull(WhatsappInboundMessage::sole()->processed_at);
    }

    public function test_link_signs_customer_into_webview_session_only(): void
    {
        $this->fakeWhatsJet();
        $customer = $this->createCustomer('9876543210', 'Lakshmi Rao');
        $this->addAddress($customer);

        $this->postJson($this->webhookUrl(), $this->payload())->assertOk();
        $token = $this->sentToken();

        $this->get('/w/'.$token)->assertRedirect(route('whatsapp.webview.home'));
        $this->assertAuthenticatedAs($customer->user, 'webview');
        $this->assertGuest('web');

        $this->get('/w')
            ->assertOk()
            ->assertSee('Proceed to Checkout')
            ->assertSee('data-testid="bar-total"', false);

        $link = WhatsappOrderLink::sole();
        $this->assertNotNull($link->bound_at);
        $this->assertNotNull($link->bound_session_hash);

        $this->get('/w/'.$token)->assertRedirect(route('whatsapp.webview.home'));
        $this->get(route('storefront.profile'))->assertRedirect(route('login'));
    }

    public function test_opening_the_newest_link_expires_the_customers_older_links_and_nothing_else(): void
    {
        $this->fakeWhatsJet();
        $replacedMessage = 'This link has expired or was replaced by a newer one. Send Hi on WhatsApp to get a fresh link.';

        // Link A is sent and opened in the first browser session.
        $this->postJson($this->webhookUrl(), $this->payload())->assertOk();
        $tokenA = $this->sentToken();
        $this->get('/w/'.$tokenA)->assertRedirect(route('whatsapp.webview.home'));
        $sessionA = session()->all();

        // Another customer has a link that is only sent.
        $this->travel(3)->minutes();
        $this->postJson($this->webhookUrl(), $this->payload(phone: '919800000001'))->assertOk();
        $otherLink = WhatsappOrderLink::query()->where('phone', '919800000001')->sole();
        $otherExpiry = $otherLink->expires_at->copy();

        // Link B is sent: sending alone never expires link A.
        $this->postJson($this->webhookUrl(), $this->payload())->assertOk();
        $tokenB = $this->sentToken();
        $linkA = WhatsappOrderLink::query()->where('token_hash', hash('sha256', $tokenA))->sole();
        $linkB = WhatsappOrderLink::query()->where('token_hash', hash('sha256', $tokenB))->sole();
        $this->assertTrue($linkA->fresh()->expires_at->isFuture(), 'A link that was only sent expires nothing.');

        // Opening B in a new browser session ends A and leaves B and the other customer alone.
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->get('/w/'.$tokenB)->assertRedirect(route('whatsapp.webview.home'));

        $this->assertFalse($linkA->fresh()->expires_at->isFuture());
        $this->assertTrue($linkB->fresh()->expires_at->isFuture());
        $this->assertTrue($linkB->fresh()->expires_at->between(now()->addMinutes(119), now()->addMinutes(121)));
        $this->assertSame($otherExpiry->timestamp, $otherLink->fresh()->expires_at->timestamp);
        $this->get('/w')->assertOk();

        // The old browser session is told, in plain words, to ask for a new link.
        $newSession = session()->all();
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->withSession($sessionA)->get('/w/cart')
            ->assertStatus(410)
            ->assertSee($replacedMessage)
            ->assertSee('This link has expired');
        $this->assertGuest('webview');

        // Opening link A again fails too.
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->get('/w/'.$tokenA)->assertStatus(410)->assertSee($replacedMessage);
        $this->assertGuest('webview');

        // The newest session keeps working.
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->withSession($newSession)->get('/w')->assertOk();
    }

    public function test_forwarded_link_opened_in_another_session_is_rejected(): void
    {
        $this->fakeWhatsJet();

        $this->postJson($this->webhookUrl(), $this->payload())->assertOk();
        $token = $this->sentToken();
        $this->get('/w/'.$token)->assertRedirect(route('whatsapp.webview.home'));

        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->get('/w/'.$token)
            ->assertForbidden()
            ->assertSee('This link is already in use');
        $this->assertGuest('webview');
    }

    public function test_unknown_and_expired_tokens_show_friendly_page(): void
    {
        $this->fakeWhatsJet();

        $this->get('/w/'.str_repeat('x', 64))->assertNotFound()->assertSee('Link not recognised');

        $this->postJson($this->webhookUrl(), $this->payload())->assertOk();
        $token = $this->sentToken();
        $this->travel(121)->minutes();

        $this->get('/w/'.$token)->assertStatus(410)->assertSee('This link has expired');
        $this->assertGuest('webview');
        $this->assertNull(WhatsappOrderLink::sole()->bound_at);

        $this->get('/w')->assertStatus(401)->assertSee('Open your order link');
    }

    public function test_client_treats_anything_but_result_success_as_failure(): void
    {
        Http::fake([
            'wa.codebliss.in/api/vendor-uid-1/contact/send-message' => Http::sequence()
                ->push(['result' => 'failed', 'message' => 'Token mismatch'], 200)
                ->push(['message' => 'ok'], 200)
                ->push(['result' => 'success'], 500)
                ->push(['result' => 'success'], 200),
        ]);
        $client = app(WhatsJetClient::class);

        $this->assertFalse($client->sendText('919876543210', 'Hello'));
        $this->assertFalse($client->sendText('919876543210', 'Hello'));
        $this->assertFalse($client->sendText('919876543210', 'Hello'));
        $this->assertTrue($client->sendText('919876543210', 'Hello'));

        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer test-whatsjet-token')
            && $request['phone_number'] === '919876543210'
            && $request['message_body'] === 'Hello');
    }

    public function test_client_treats_connection_failure_as_failure(): void
    {
        Http::fake([self::SEND_INTERACTIVE_URL => Http::failedConnection()]);

        $this->assertFalse(app(WhatsJetClient::class)->sendCtaUrlMessage('919876543210', 'Body', 'Order now', 'https://example.test/w/abc'));
    }

    public function test_passwordless_customer_cannot_log_in_with_a_password(): void
    {
        $profile = app(CustomerPortalService::class)->registerFromWhatsapp('Ravi Kumar', '+919876543210');

        $this->post(route('login.store'), [
            'email' => '9876543210',
            'password' => 'any-password',
        ])->assertSessionHasErrors(['email' => 'This account was created on WhatsApp and has no password yet. Send "hi" to us on WhatsApp to get your order link.']);
        $this->assertGuest();

        Livewire::test(Login::class)
            ->set('identifier', '+919876543210')
            ->set('password', 'any-password')
            ->call('login')
            ->assertHasErrors('identifier');
        $this->assertGuest();
        $this->assertNull($profile->user->fresh()->password);
    }

    private function fakeWhatsJet(): void
    {
        Http::fake(['wa.codebliss.in/*' => Http::response(['result' => 'success'], 200)]);
    }

    private function webhookUrl(): string
    {
        return '/webhooks/whatsjet/'.self::SECRET;
    }

    /**
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>
     */
    private function payload(string $phone = '919876543210', string $body = 'hi', array $message = []): array
    {
        $this->messageSequence++;

        return [
            'contact' => [
                'phone_number' => $phone,
                'first_name' => 'Ravi',
                'last_name' => 'Kumar',
            ],
            'message' => array_merge([
                'whatsapp_message_id' => 'wamid.TEST'.$this->messageSequence,
                'is_new_message' => true,
                'body' => $body,
                'status' => null,
                'whatsapp_business_phone_number_id' => self::PHONE_NUMBER_ID,
            ], $message),
        ];
    }

    private function sentToken(): string
    {
        $recorded = Http::recorded(fn (Request $request): bool => $request->url() === self::SEND_INTERACTIVE_URL);
        $url = (string) $recorded->last()[0]['cta_url']['url'];

        $this->assertMatchesRegularExpression('#/w/([A-Za-z0-9]{64})$#', $url);

        return substr($url, -64);
    }

    private function createCustomer(string $mobileNumber, string $name): CustomerProfile
    {
        $user = User::factory()->create([
            'name' => $name,
            'mobile_number' => $mobileNumber,
            'mobile_verified_at' => null,
            'account_status' => AccountStatus::Active,
        ]);
        $user->assignRole(CustomerRole::Customer->value);

        return CustomerProfile::create(['user_id' => $user->id, 'customer_code' => 'NB-CUS-WA0001']);
    }

    private function addAddress(CustomerProfile $customer): void
    {
        $city = City::create(['name' => 'Bengaluru', 'state' => 'KA', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::create(['city_id' => $city->id, 'name' => 'Indiranagar', 'is_active' => true]);
        $serviceArea = ServiceArea::create([
            'city_id' => $city->id,
            'area_id' => $area->id,
            'name' => 'Indiranagar Zone',
            'pincode' => '560038',
            'is_active' => true,
            'is_serviceable' => true,
        ]);

        CustomerAddress::create([
            'customer_profile_id' => $customer->id,
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $serviceArea->id,
            'city' => $city->name,
            'area' => $area->name,
            'label' => 'Home',
            'recipient_name' => 'Lakshmi',
            'recipient_mobile' => '9876543210',
            'address_line_1' => '23 Main',
            'pincode' => '560038',
            'is_default' => true,
        ]);
    }
}
