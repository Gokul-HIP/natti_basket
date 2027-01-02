<?php

namespace Tests\Feature;

use App\Enums\AdminNotificationType;
use App\Enums\AdminRole;
use App\Enums\DeliverySlot;
use App\Enums\SubscriptionDeliveryStatus;
use App\Enums\SubscriptionStatus;
use App\Livewire\Admin\Subscriptions\Settings as SubscriptionSettingsPage;
use App\Livewire\Storefront\Address as StorefrontAddress;
use App\Livewire\Storefront\Subscribe;
use App\Models\Area;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\ServiceArea;
use App\Models\Subscription;
use App\Models\SubscriptionPriceTier;
use App\Models\SubscriptionSlot;
use App\Models\User;
use App\Services\RazorpayPaymentGateway;
use App\Services\RazorpayWebhookService;
use App\Services\SubscriptionLifecycleService;
use App\Services\SubscriptionSettings;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class SubscriptionSubscribeFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function makeAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole(AdminRole::Admin->value);

        return $admin;
    }

    private function configureAvailableSubscription(bool $withDeliveryCharge = false): SubscriptionSlot
    {
        $admin = $this->makeAdmin();
        app(SubscriptionSettings::class)->update($admin, [
            'enabled' => true,
            'plan_days' => 5,
            'delivery_charge_enabled' => $withDeliveryCharge,
            'delivery_charge_amount_paise' => $withDeliveryCharge ? 5000 : 0,
        ]);

        SubscriptionPriceTier::query()->updateOrCreate(['members' => 1], ['price_paise' => 100000, 'is_active' => true]);
        SubscriptionPriceTier::query()->updateOrCreate(['members' => 2], ['price_paise' => 180000, 'is_active' => true]);

        return SubscriptionSlot::query()->create([
            'name' => 'Morning',
            'order_slot' => DeliverySlot::Morning->value,
            'starts_at' => '06:00',
            'ends_at' => '08:00',
            'is_active' => true,
            'capacity' => 2,
            'sort_order' => 1,
        ]);
    }

    private function makeCustomerWithAddress(bool $serviceable = true): array
    {
        $user = User::factory()->create();
        $user->assignRole('Customer');
        $profile = CustomerProfile::query()->create([
            'user_id' => $user->id,
            'customer_code' => 'CUST-'.$user->id,
        ]);

        $city = City::query()->firstOrCreate(['name' => 'Bengaluru'], ['is_active' => true]);
        $area = Area::query()->firstOrCreate(['city_id' => $city->id, 'name' => $serviceable ? 'Indiranagar' : 'Outskirts'], ['is_active' => $serviceable]);
        $sa = ServiceArea::query()->firstOrCreate(
            [
                'area_id' => $area->id,
                'pincode' => $serviceable ? '560038' : '560999',
            ],
            [
                'delivery_charge_paise' => 0,
                'is_active' => $serviceable,
            ],
        );
        $address = CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'service_area_id' => $sa->id,
            'label' => 'Home',
            'recipient_name' => $user->name,
            'recipient_mobile' => '+919876543210',
            'address_line_1' => '12th Main',
            'city' => 'Bengaluru',
            'pincode' => $serviceable ? '560038' : '560999',
            'is_default' => true,
            'is_active' => true,
        ]);

        return [$user, $address];
    }

    public function test_gating_nav_and_home_cta_hidden_when_off_and_shown_when_configured(): void
    {
        // Off by default
        $this->get(route('storefront.home'))
            ->assertOk()
            ->assertDontSee('data-testid="home-subscribe-cta"', false);

        $this->get(route('storefront.subscribe'))
            ->assertOk()
            ->assertSee('Not available right now');

        // Turn on + configure tier + mapped slot
        $this->configureAvailableSubscription();

        // Logged-out visitor redirected to login with return URL
        $this->get(route('storefront.subscribe'))
            ->assertRedirect(route('login', ['redirect' => route('storefront.subscribe')]));

        // Home CTA visible with tier-1 from price
        $this->get(route('storefront.home'))
            ->assertOk()
            ->assertSee('data-testid="home-subscribe-cta"', false)
            ->assertSee('₹1,000');
    }

    public function test_quote_endpoint_returns_tiers_extra_members_charge_and_validates(): void
    {
        $this->configureAvailableSubscription(withDeliveryCharge: true);

        $this->getJson(route('storefront.subscription.quote', ['members' => 1]))
            ->assertOk()
            ->assertJson([
                'members' => 1,
                'price_amount_paise' => 100000,
                'delivery_charge_enabled' => true,
                'delivery_charge_amount_paise' => 5000,
                'total_amount_paise' => 105000,
            ]);

        // 4 members with N=2: price(2) + 2 * price(1) = 180000 + 200000 = 380000
        $this->getJson(route('storefront.subscription.quote', ['members' => 4]))
            ->assertOk()
            ->assertJson([
                'members' => 4,
                'price_amount_paise' => 380000,
                'delivery_charge_amount_paise' => 5000,
                'total_amount_paise' => 385000,
                'extra_members' => 2,
            ]);

        $this->getJson(route('storefront.subscription.quote', ['members' => 0]))
            ->assertStatus(422);

        $this->getJson(route('storefront.subscription.quote', ['members' => 99]))
            ->assertStatus(422);
    }

    public function test_server_recompute_rejects_foreign_address_unserviceable_and_full_slot(): void
    {
        $slot = $this->configureAvailableSubscription();
        [$user, $validAddr] = $this->makeCustomerWithAddress(true);
        [$otherUser, $otherAddr] = $this->makeCustomerWithAddress(true);
        [$unsvcUser, $unsvcAddr] = $this->makeCustomerWithAddress(false);

        $lifecycle = app(SubscriptionLifecycleService::class);
        $now = CarbonImmutable::parse('2026-12-28 10:00:00', 'Asia/Kolkata');

        // Foreign address rejected
        try {
            $lifecycle->createOrReusePending($user, [
                'members' => 1,
                'customer_address_id' => $otherAddr->id,
                'delivery_slot_id' => $slot->id,
                'start_choice' => 'tomorrow',
            ], $now);
            $this->fail('Expected ValidationException for foreign address');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('customer_address_id', $e->errors());
        }

        // Unserviceable address rejected
        try {
            $lifecycle->createOrReusePending($unsvcUser, [
                'members' => 1,
                'customer_address_id' => $unsvcAddr->id,
                'delivery_slot_id' => $slot->id,
                'start_choice' => 'tomorrow',
            ], $now);
            $this->fail('Expected ValidationException for unserviceable address');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('customer_address_id', $e->errors());
        }

        // Fill slot (capacity = 2)
        Subscription::factory()->active()->count(2)->create(['delivery_slot_id' => $slot->id]);

        try {
            $lifecycle->createOrReusePending($user, [
                'members' => 1,
                'customer_address_id' => $validAddr->id,
                'delivery_slot_id' => $slot->id,
                'start_choice' => 'tomorrow',
            ], $now);
            $this->fail('Expected ValidationException for full slot');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('delivery_slot_id', $e->errors());
        }
    }

    public function test_pending_subscription_is_reused_on_retry_and_ignores_tampered_totals(): void
    {
        $slot = $this->configureAvailableSubscription();
        [$user, $address] = $this->makeCustomerWithAddress(true);
        $lifecycle = app(SubscriptionLifecycleService::class);
        $now = CarbonImmutable::parse('2026-12-28 10:00:00', 'Asia/Kolkata');

        $first = $lifecycle->createOrReusePending($user, [
            'members' => 1,
            'customer_address_id' => $address->id,
            'delivery_slot_id' => $slot->id,
            'start_choice' => 'tomorrow',
            'total_amount_paise' => 1, // tampered - ignored
        ], $now);

        $this->assertSame(100000, $first->total_amount_paise);

        // Retry with 2 members reuses same row id
        $second = $lifecycle->createOrReusePending($user, [
            'members' => 2,
            'customer_address_id' => $address->id,
            'delivery_slot_id' => $slot->id,
            'start_choice' => 'next_week',
        ], $now);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(180000, $second->total_amount_paise);
        $this->assertSame(1, Subscription::query()->where('user_id', $user->id)->count());
    }

    public function test_payment_verification_and_webhook_activate_once_and_notify_admin(): void
    {
        Notification::fake();
        $slot = $this->configureAvailableSubscription();
        [$user, $address] = $this->makeCustomerWithAddress(true);
        $lifecycle = app(SubscriptionLifecycleService::class);

        $pending = $lifecycle->createOrReusePending($user, [
            'members' => 1,
            'customer_address_id' => $address->id,
            'delivery_slot_id' => $slot->id,
            'start_choice' => 'tomorrow',
        ]);
        $pending->update([
            'payment_provider' => 'razorpay',
            'payment_reference' => 'order_SUB123',
        ]);

        $mockGateway = Mockery::mock(RazorpayPaymentGateway::class);
        $mockGateway->shouldReceive('verifyPaymentSignature')
            ->with('order_SUB123', 'pay_SUB123', 'sig_ok')
            ->andReturn(true);
        $mockGateway->shouldReceive('verifyWebhookSignature')->andReturn(true);
        $this->app->instance(RazorpayPaymentGateway::class, $mockGateway);

        // First callback activates
        $activated = $lifecycle->verifyAndActivateSignature($user, 'order_SUB123', 'pay_SUB123', 'sig_ok');
        $this->assertSame(SubscriptionStatus::Upcoming, $activated->status);
        $this->assertSame(5, $activated->deliveries()->count());

        // Second callback is idempotent
        $again = $lifecycle->verifyAndActivateSignature($user, 'order_SUB123', 'pay_SUB123', 'sig_ok');
        $this->assertSame(5, $again->deliveries()->count());

        // Webhook with same order id returns duplicate and keeps 5 rows
        $webhookBody = json_encode([
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_SUB123',
                        'order_id' => 'order_SUB123',
                        'amount' => 100000,
                    ],
                ],
            ],
        ]);
        $res = app(RazorpayWebhookService::class)->handle($webhookBody, 'sig', 'evt_sub_1');
        $this->assertSame(200, $res['http_status']);
        $this->assertSame('duplicate', $res['status']);
        $this->assertSame(5, $activated->fresh()->deliveries()->count());
    }

    public function test_failed_webhook_leaves_no_schedule(): void
    {
        $slot = $this->configureAvailableSubscription();
        [$user, $address] = $this->makeCustomerWithAddress(true);
        $lifecycle = app(SubscriptionLifecycleService::class);

        $pending = $lifecycle->createOrReusePending($user, [
            'members' => 1,
            'customer_address_id' => $address->id,
            'delivery_slot_id' => $slot->id,
            'start_choice' => 'tomorrow',
        ]);
        $pending->update(['payment_provider' => 'razorpay', 'payment_reference' => 'order_FAIL']);

        $mockGateway = Mockery::mock(RazorpayPaymentGateway::class);
        $mockGateway->shouldReceive('verifyWebhookSignature')->andReturn(true);
        $this->app->instance(RazorpayPaymentGateway::class, $mockGateway);

        $body = json_encode([
            'event' => 'payment.failed',
            'payload' => ['payment' => ['entity' => ['order_id' => 'order_FAIL', 'amount' => 100000]]],
        ]);
        $res = app(RazorpayWebhookService::class)->handle($body, 'sig', 'evt_fail_1');

        $this->assertSame(200, $res['http_status']);
        $this->assertSame(SubscriptionStatus::PendingPayment, $pending->fresh()->status);
        $this->assertSame('failed', $pending->fresh()->payment_status);
        $this->assertSame(0, $pending->deliveries()->count());
    }

    public function test_expire_pending_command_cancels_stale_rows_and_is_scheduled(): void
    {
        $stale = Subscription::factory()->create([
            'status' => SubscriptionStatus::PendingPayment,
        ]);
        $stale->forceFill(['created_at' => now()->subMinutes(45)])->save();

        $fresh = Subscription::factory()->create([
            'status' => SubscriptionStatus::PendingPayment,
        ]);

        $this->artisan('subscriptions:expire-pending')->assertSuccessful();

        $this->assertSame(SubscriptionStatus::Cancelled, $stale->fresh()->status);
        $this->assertNull($stale->fresh()->live_user_id);
        $this->assertSame('expired', $stale->fresh()->payment_status);

        $this->assertSame(SubscriptionStatus::PendingPayment, $fresh->fresh()->status);
        $this->assertNotNull($fresh->fresh()->live_user_id);

        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event) => str_contains((string) $event->command, 'subscriptions:expire-pending'));
        $this->assertTrue($events->isNotEmpty(), 'subscriptions:expire-pending must be scheduled.');
    }

    public function test_profile_card_and_auto_renew_toggle_ownership(): void
    {
        $slot = $this->configureAvailableSubscription();
        [$user, $address] = $this->makeCustomerWithAddress(true);
        [$otherUser] = $this->makeCustomerWithAddress(true);

        $sub = Subscription::factory()->active()->create([
            'user_id' => $user->id,
            'delivery_slot_id' => $slot->id,
            'customer_address_id' => $address->id,
            'plan_days' => 5,
            'start_date' => CarbonImmutable::now('Asia/Kolkata')->toDateString(),
            'end_date' => CarbonImmutable::now('Asia/Kolkata')->addDays(4)->toDateString(),
            'auto_renew' => false,
        ]);

        $this->actingAs($user)
            ->get(route('storefront.profile'))
            ->assertOk()
            ->assertSee('data-testid="profile-my-subscription"', false)
            ->assertSee('role="progressbar"', false)
            ->assertSee('data-testid="nav-subscription-chip"', false)
            ->assertSee('Active 0/5')
            ->assertSee('0 of 5')
            ->assertSee('deliveries completed');

        // Subscribe page blocks active user with link
        $this->actingAs($user)
            ->get(route('storefront.subscribe'))
            ->assertOk()
            ->assertSee('data-testid="subscribe-already-active"', false);

        // Other user cannot toggle auto-renew
        $this->actingAs($otherUser)
            ->postJson(route('storefront.subscription.auto-renew'), [
                'subscription_id' => $sub->id,
                'auto_renew' => true,
            ])
            ->assertNotFound();

        // Owner can toggle auto-renew
        $this->actingAs($user)
            ->postJson(route('storefront.subscription.auto-renew'), [
                'subscription_id' => $sub->id,
                'auto_renew' => true,
            ])
            ->assertOk()
            ->assertJson(['ok' => true, 'auto_renew' => true]);

        $this->assertTrue($sub->fresh()->auto_renew);
    }

    public function test_admin_settings_validates_unique_order_slot_mapping(): void
    {
        $admin = $this->makeAdmin();
        $admin->givePermissionTo('subscriptions.manage');

        SubscriptionSlot::query()->create([
            'name' => 'Morning',
            'order_slot' => DeliverySlot::Morning->value,
            'starts_at' => '06:00',
            'ends_at' => '08:00',
            'is_active' => true,
        ]);

        Livewire::actingAs($admin)
            ->test(SubscriptionSettingsPage::class)
            ->set('slotName', 'Duplicate Morning')
            ->set('slotOrderSlot', DeliverySlot::Morning->value)
            ->set('slotStartsAt', '07:00')
            ->set('slotEndsAt', '09:00')
            ->call('saveSlot')
            ->assertHasErrors(['slotOrderSlot']);
    }

    public function test_address_return_url_allow_list_rejects_unsafe_values(): void
    {
        $this->assertSame('/subscribe', StorefrontAddress::sanitizeReturnUrl('/subscribe'));
        $this->assertSame('/subscribe', StorefrontAddress::sanitizeReturnUrl('  /subscribe?foo=bar  '));
        $this->assertSame('', StorefrontAddress::sanitizeReturnUrl('https://evil.test/subscribe'));
        $this->assertSame('', StorefrontAddress::sanitizeReturnUrl('//evil.test/subscribe'));
        $this->assertSame('', StorefrontAddress::sanitizeReturnUrl('javascript:alert(1)'));
        $this->assertSame('', StorefrontAddress::sanitizeReturnUrl('/admin/dashboard'));
        $this->assertSame('', StorefrontAddress::sanitizeReturnUrl('/subscribe/../admin'));
        $this->assertSame('', StorefrontAddress::sanitizeReturnUrl(''));
        $this->assertSame('', StorefrontAddress::sanitizeReturnUrl(null));
    }

    public function test_address_save_and_cancel_redirect_back_to_subscribe_and_preselect(): void
    {
        $this->configureAvailableSubscription();
        [$user, $existingAddr] = $this->makeCustomerWithAddress(true);
        $sa = ServiceArea::query()->where('is_active', true)->firstOrFail();
        $area = $sa->area;

        // Save new address with ?return=/subscribe redirects to /subscribe?address_id={id}#step-2
        $component = Livewire::actingAs($user)
            ->withQueryParams(['mode' => 'new', 'return' => '/subscribe'])
            ->test(StorefrontAddress::class)
            ->set('address_type', 'home')
            ->set('recipient_name', 'New Home')
            ->set('recipient_mobile', '9876543210')
            ->set('address_line_1', '42 Fresh Lane')
            ->set('landmark', 'Near Metro pillar 23')
            ->set('city_id', $area->city_id)
            ->set('area_id', $area->id)
            ->set('service_area_id', $sa->id)
            ->call('save')
            ->assertHasNoErrors();

        $newAddress = CustomerAddress::query()
            ->where('customer_profile_id', $user->customerProfile->id)
            ->where('id', '!=', $existingAddr->id)
            ->latest('id')
            ->firstOrFail();

        $component->assertRedirect('/subscribe?address_id='.$newAddress->id.'#step-2');

        // Cancel with ?return=/subscribe also returns to /subscribe#step-2
        Livewire::actingAs($user)
            ->withQueryParams(['mode' => 'new', 'return' => '/subscribe'])
            ->test(StorefrontAddress::class)
            ->call('cancelForm')
            ->assertRedirect('/subscribe#step-2');

        // Subscribe page renders versioned draft storage, expiry, and pre-selects returned owned address
        $this->actingAs($user)
            ->get(route('storefront.subscribe', ['address_id' => $newAddress->id]))
            ->assertOk()
            ->assertSee('naati_subscribe_draft_v1', false)
            ->assertSee('draftVersion: 1', false)
            ->assertSee('draftTtlMs: 7200000', false)
            ->assertSee('returnedAddressId: '.$newAddress->id, false)
            ->assertSee('returnedAddressServiceable: true', false);

        // Foreign address_id is ignored silently
        [$otherUser, $otherAddr] = $this->makeCustomerWithAddress(true);
        $this->actingAs($user)
            ->get(route('storefront.subscribe', ['address_id' => $otherAddr->id]))
            ->assertOk()
            ->assertSee('returnedAddressId: 0', false);
    }

    public function test_subscribe_empty_addresses_shows_primary_add_button(): void
    {
        $this->configureAvailableSubscription();
        $user = User::factory()->create();
        CustomerProfile::query()->create([
            'user_id' => $user->id,
            'customer_code' => 'CUST-EMPTY-'.$user->id,
        ]);

        $this->actingAs($user)
            ->get(route('storefront.subscribe'))
            ->assertOk()
            ->assertSee('data-testid="subscribe-no-addresses"', false)
            ->assertSee('data-testid="subscribe-add-address-primary"', false)
            ->assertSee('return=%2Fsubscribe', false)
            ->assertSee('role="progressbar"', false);
    }

    public function test_subscribe_start_payment_dispatches_razorpay_payload_and_handles_missing_key(): void
    {
        $slot = $this->configureAvailableSubscription();
        [$user, $address] = $this->makeCustomerWithAddress(true);

        $mockOk = Mockery::mock(RazorpayPaymentGateway::class);
        $mockOk->shouldReceive('createRemoteOrderByAmount')->andReturn(['id' => 'order_RZP_OK']);
        $mockOk->shouldReceive('publishableKeyId')->andReturn('rzp_test_123');
        $this->app->instance(RazorpayPaymentGateway::class, $mockOk);

        Livewire::actingAs($user)
            ->test(Subscribe::class)
            ->set('customerName', 'Test Buyer')
            ->set('customerAddressId', $address->id)
            ->set('deliverySlotId', $slot->id)
            ->set('members', 2)
            ->set('startChoice', 'tomorrow')
            ->call('startPayment')
            ->assertHasNoErrors()
            ->assertDispatched('open-subscription-razorpay', function (string $event, array $params): bool {
                $p = $params['payload'] ?? [];

                return ($p['keyId'] ?? '') === 'rzp_test_123'
                    && ($p['orderId'] ?? '') === 'order_RZP_OK'
                    && ($p['amount'] ?? 0) === 180000
                    && ($p['currency'] ?? '') === 'INR';
            });

        // Missing address shows friendly message and dispatches scroll to step 2
        Livewire::actingAs($user)
            ->test(Subscribe::class)
            ->set('customerName', 'Test Buyer')
            ->set('customerAddressId', 0)
            ->set('deliverySlotId', $slot->id)
            ->set('members', 1)
            ->set('startChoice', 'tomorrow')
            ->call('startPayment')
            ->assertSee('Please add or select a delivery address.')
            ->assertDispatched('subscribe-validation-failed', step: 2);

        // Missing delivery slot shows friendly message and dispatches scroll to step 3
        Livewire::actingAs($user)
            ->test(Subscribe::class)
            ->set('customerName', 'Test Buyer')
            ->set('customerAddressId', $address->id)
            ->set('deliverySlotId', 0)
            ->set('members', 1)
            ->set('startChoice', 'tomorrow')
            ->call('startPayment')
            ->assertSee('Please choose a delivery time.')
            ->assertDispatched('subscribe-validation-failed', step: 3);

        // Missing key shows friendly support message and clears awaitingGateway
        $mockBad = Mockery::mock(RazorpayPaymentGateway::class);
        $mockBad->shouldReceive('createRemoteOrderByAmount')->andReturn(['id' => 'order_RZP_NOKEY']);
        $mockBad->shouldReceive('publishableKeyId')->andReturn('');
        $this->app->instance(RazorpayPaymentGateway::class, $mockBad);

        Livewire::actingAs($user)
            ->test(Subscribe::class)
            ->set('customerName', 'Test Buyer')
            ->set('customerAddressId', $address->id)
            ->set('deliverySlotId', $slot->id)
            ->set('members', 1)
            ->set('startChoice', 'tomorrow')
            ->call('startPayment')
            ->assertSet('awaitingGateway', false)
            ->assertSee('Online payment is not available right now. Please contact support.');
    }

    public function test_profile_subscription_card_states_and_notes(): void
    {
        // Unavailable & no subscription -> nothing shown
        $uNone = User::factory()->create();
        $this->actingAs($uNone)
            ->get(route('storefront.profile'))
            ->assertOk()
            ->assertDontSee('data-testid="profile-my-subscription"', false)
            ->assertDontSee('data-testid="profile-subscription-empty"', false);

        // Available & no subscription -> empty pitch card
        $slot = $this->configureAvailableSubscription();
        $this->actingAs($uNone)
            ->get(route('storefront.profile'))
            ->assertOk()
            ->assertSee('data-testid="profile-subscription-empty"', false)
            ->assertSee('Start subscription')
            ->assertSee('From ₹1,000 per month');

        // Pending payment state
        [$uPending] = $this->makeCustomerWithAddress(true);
        Subscription::factory()->create([
            'user_id' => $uPending->id,
            'delivery_slot_id' => $slot->id,
            'status' => SubscriptionStatus::PendingPayment,
        ]);
        $this->actingAs($uPending)
            ->get(route('storefront.profile'))
            ->assertOk()
            ->assertSee('Payment pending')
            ->assertSee('Complete payment');

        // Active with vacation extension + next delivery line
        [$uActive] = $this->makeCustomerWithAddress(true);
        $activeSub = Subscription::factory()->active()->create([
            'user_id' => $uActive->id,
            'delivery_slot_id' => $slot->id,
            'plan_days' => 5,
            'start_date' => '2026-12-29',
            'end_date' => '2027-01-04', // 7-day span for 5-day plan -> +2 days
        ]);
        \App\Models\SubscriptionDelivery::factory()->create([
            'subscription_id' => $activeSub->id,
            'delivery_date' => CarbonImmutable::now('Asia/Kolkata')->addDay()->toDateString(),
            'status' => SubscriptionDeliveryStatus::Scheduled,
            'delivery_slot_id' => $slot->id,
        ]);
        $this->actingAs($uActive)
            ->get(route('storefront.profile'))
            ->assertOk()
            ->assertSee('(+2 days for vacation)')
            ->assertSee('data-testid="subscription-next-delivery"', false);
    }
}
