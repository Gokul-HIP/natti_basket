<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\DeliverySlot;
use App\Enums\SubscriptionDeliveryStatus;
use App\Enums\SubscriptionPauseStatus;
use App\Enums\SubscriptionStatus;
use App\Livewire\Admin\Subscriptions\Show as SubscriptionsShow;
use App\Models\AdminAuditLog;
use App\Models\Area;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\Order;
use App\Models\ServiceArea;
use App\Models\Subscription;
use App\Models\SubscriptionDelivery;
use App\Models\SubscriptionPause;
use App\Models\SubscriptionPriceTier;
use App\Models\SubscriptionSlot;
use App\Models\User;
use App\Services\SubscriptionScheduleService;
use App\Services\SubscriptionSettings;
use App\Services\SubscriptionStatusService;
use App\Services\WhatsAppLinkToken;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class SubscriptionStageS4Test extends TestCase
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

    private function enableSubscriptions(): SubscriptionSlot
    {
        $admin = $this->makeAdmin();
        app(SubscriptionSettings::class)->update($admin, [
            'enabled' => true,
            'plan_days' => 5,
            'notice_cutoff_time' => '20:00',
        ]);
        SubscriptionPriceTier::query()->updateOrCreate(['members' => 1], ['price_paise' => 100000, 'is_active' => true]);

        return SubscriptionSlot::query()->create([
            'name' => 'Morning',
            'order_slot' => DeliverySlot::Morning->value,
            'starts_at' => '06:00',
            'ends_at' => '08:00',
            'is_active' => true,
        ]);
    }

    public function test_effective_status_for_today_tomorrow_paused_and_completed(): void
    {
        $status = app(SubscriptionStatusService::class);
        $today = CarbonImmutable::parse('2026-12-30 10:00:00', 'Asia/Kolkata');

        $upcoming = Subscription::factory()->upcoming()->create([
            'start_date' => '2026-12-31',
            'end_date' => '2027-01-04',
        ]);
        $this->assertSame(SubscriptionStatus::Upcoming, $status->effectiveStatus($upcoming, $today));

        // Stored as upcoming, but start_date is TODAY -> effective Active
        $startsToday = Subscription::factory()->upcoming()->create([
            'start_date' => '2026-12-30',
            'end_date' => '2027-01-03',
        ]);
        $this->assertSame(SubscriptionStatus::Active, $status->effectiveStatus($startsToday, $today));

        // Inside pause window today -> Paused
        SubscriptionPause::query()->create([
            'subscription_id' => $startsToday->id,
            'from_date' => '2026-12-30',
            'to_date' => '2026-12-31',
            'days' => 2,
            'status' => SubscriptionPauseStatus::Scheduled,
            'requested_by' => 'customer',
        ]);
        $this->assertSame(SubscriptionStatus::Paused, $status->effectiveStatus($startsToday->fresh('pauses'), $today));

        // End date strictly before today -> Completed
        $ended = Subscription::factory()->active()->create([
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-29',
        ]);
        $this->assertSame(SubscriptionStatus::Completed, $status->effectiveStatus($ended, $today));
    }

    public function test_sync_status_command_persists_transitions_and_is_scheduled(): void
    {
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        $sub = Subscription::factory()->upcoming()->create([
            'start_date' => $today->toDateString(),
            'end_date' => $today->addDays(4)->toDateString(),
        ]);

        $this->artisan('subscriptions:sync-status')->assertSuccessful();
        $this->assertSame(SubscriptionStatus::Active, $sub->fresh()->status);

        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($e) => str_contains((string) $e->command, 'subscriptions:sync-status'));
        $this->assertGreaterThanOrEqual(1, $events->count());
    }

    public function test_vacation_validation_overlap_order_block_and_is_delivery_due(): void
    {
        Notification::fake();
        $now = CarbonImmutable::parse('2026-12-29 10:00:00', 'Asia/Kolkata');
        $schedule = app(SubscriptionScheduleService::class);
        $sub = Subscription::factory()->active()->create([
            'plan_days' => 5,
            'start_date' => '2026-12-30',
        ]);
        $schedule->generate($sub);

        $this->assertTrue($schedule->isDeliveryDue($sub, CarbonImmutable::parse('2026-12-30', 'Asia/Kolkata')));

        // Apply valid pause Dec 30 - Dec 31
        $pause = $schedule->applyPause(
            $sub,
            CarbonImmutable::parse('2026-12-30', 'Asia/Kolkata'),
            CarbonImmutable::parse('2026-12-31', 'Asia/Kolkata'),
            requestedBy: 'customer',
            now: $now,
        );
        $this->assertFalse($schedule->isDeliveryDue($sub->fresh('pauses'), CarbonImmutable::parse('2026-12-30', 'Asia/Kolkata')));
        $this->assertSame('2027-01-05', $sub->fresh()->end_date->toDateString());

        // Overlapping pause rejected
        try {
            $schedule->applyPause(
                $sub,
                CarbonImmutable::parse('2026-12-31', 'Asia/Kolkata'),
                CarbonImmutable::parse('2027-01-01', 'Asia/Kolkata'),
                requestedBy: 'customer',
                now: $now,
            );
            $this->fail('Expected ValidationException for overlap');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('from_date', $e->errors());
        }

        // Cancel pause restores rows & shrinks end date
        $schedule->cancelPause($pause, overrideCutoff: false, actorUserId: $sub->user_id, actorType: 'customer', now: $now);
        $this->assertSame('2027-01-03', $sub->fresh()->end_date->toDateString());
        $this->assertTrue($schedule->isDeliveryDue($sub->fresh('pauses'), CarbonImmutable::parse('2026-12-30', 'Asia/Kolkata')));

        // Block pause on a day that already has an order
        $city = City::query()->firstOrCreate(['name' => 'Bengaluru'], ['is_active' => true]);
        $area = Area::query()->firstOrCreate(['city_id' => $city->id, 'name' => 'A1'], ['is_active' => true]);
        $sa = ServiceArea::query()->firstOrCreate(['area_id' => $area->id, 'pincode' => '560001'], ['delivery_charge_paise' => 0, 'is_active' => true]);
        $profile = CustomerProfile::query()->create(['user_id' => $sub->user_id, 'customer_code' => 'C-S4-'.$sub->user_id]);
        $addr = CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'service_area_id' => $sa->id,
            'label' => 'Home',
            'recipient_name' => 'Sub',
            'recipient_mobile' => '+919876543210',
            'address_line_1' => '1st Main',
            'city' => 'Bengaluru',
            'pincode' => '560001',
        ]);
        $order = Order::query()->create([
            'order_code' => 'NB-S4-ORD-1',
            'customer_profile_id' => $profile->id,
            'customer_address_id' => $addr->id,
            'service_area_id' => $sa->id,
            'delivery_address_snapshot' => ['address_line_1' => '1st Main'],
            'order_status' => \App\Enums\OrderStatus::Confirmed,
            'payment_status' => \App\Enums\OrderPaymentStatus::Paid,
            'subtotal_paise' => 10000,
            'payable_amount_paise' => 10000,
            'source_channel' => 'storefront',
            'placed_at' => $now,
        ]);
        SubscriptionDelivery::query()
            ->where('subscription_id', $sub->id)
            ->whereDate('delivery_date', '2027-01-01')
            ->update(['order_id' => $order->id]);

        // Pre-dispatch order on a skipped date -> vacation applies and cancels the order
        $schedule->applyPause(
            $sub,
            CarbonImmutable::parse('2027-01-01', 'Asia/Kolkata'),
            CarbonImmutable::parse('2027-01-01', 'Asia/Kolkata'),
            requestedBy: 'admin',
            overrideCutoff: true,
            now: $now,
        );
        $this->assertSame(\App\Enums\OrderStatus::Cancelled, $order->fresh()->order_status);
        $this->assertSame(\App\Enums\OrderDeliveryStatus::Cancelled, $order->fresh()->delivery_status);

        // Dispatched/delivered order on a skipped date -> MUST be blocked with ValidationException on from_date
        $dispatchedOrder = Order::query()->create([
            'order_code' => 'NB-S4-ORD-2',
            'customer_profile_id' => $profile->id,
            'customer_address_id' => $addr->id,
            'service_area_id' => $sa->id,
            'delivery_address_snapshot' => ['address_line_1' => '1st Main'],
            'order_status' => \App\Enums\OrderStatus::ReadyForDispatch,
            'delivery_status' => \App\Enums\OrderDeliveryStatus::OutForDelivery,
            'payment_status' => \App\Enums\OrderPaymentStatus::Paid,
            'subtotal_paise' => 10000,
            'payable_amount_paise' => 10000,
            'source_channel' => 'storefront',
            'placed_at' => $now,
        ]);
        SubscriptionDelivery::query()
            ->where('subscription_id', $sub->id)
            ->whereDate('delivery_date', '2027-01-02')
            ->update(['order_id' => $dispatchedOrder->id]);

        try {
            $schedule->applyPause(
                $sub,
                CarbonImmutable::parse('2027-01-02', 'Asia/Kolkata'),
                CarbonImmutable::parse('2027-01-02', 'Asia/Kolkata'),
                requestedBy: 'admin',
                overrideCutoff: true,
                now: $now,
            );
            $this->fail('Expected ValidationException when dispatched order exists');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('from_date', $e->errors());
        }
    }

    public function test_admin_add_and_cancel_vacation_with_override_and_audit(): void
    {
        $admin = $this->makeAdmin();
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        $sub = Subscription::factory()->active()->create([
            'plan_days' => 5,
            'start_date' => $today->toDateString(),
        ]);
        app(SubscriptionScheduleService::class)->generate($sub);

        Livewire::actingAs($admin)
            ->test(SubscriptionsShow::class, ['subscription' => $sub])
            ->set('vacFromDate', $today->toDateString())
            ->set('vacToDate', $today->toDateString())
            ->set('vacChannel', 'phone')
            ->set('vacNote', 'Customer called')
            ->set('vacOverrideCutoff', true)
            ->call('addVacation')
            ->assertHasNoErrors();

        $pause = SubscriptionPause::query()->where('subscription_id', $sub->id)->firstOrFail();
        $this->assertSame('phone', $pause->channel);
        $this->assertSame('admin', $pause->requested_by);
        $this->assertTrue(AdminAuditLog::query()->where('action', 'subscription.vacation_added')->exists());

        Livewire::actingAs($admin)
            ->test(SubscriptionsShow::class, ['subscription' => $sub])
            ->call('cancelVacation', $pause->id)
            ->assertHasNoErrors();

        $this->assertSame(SubscriptionPauseStatus::Cancelled, $pause->fresh()->status);
        $this->assertTrue(AdminAuditLog::query()->where('action', 'subscription.vacation_cancelled')->exists());
    }

    public function test_customer_vacation_api_endpoints(): void
    {
        Notification::fake();
        $slot = $this->enableSubscriptions();
        $user = User::factory()->create();
        $sub = Subscription::factory()->active()->create([
            'user_id' => $user->id,
            'delivery_slot_id' => $slot->id,
            'plan_days' => 5,
            'start_date' => CarbonImmutable::now('Asia/Kolkata')->addDay()->toDateString(),
        ]);
        app(SubscriptionScheduleService::class)->generate($sub);
        $from = CarbonImmutable::now('Asia/Kolkata')->addDays(2)->toDateString();

        $res = $this->actingAs($user)
            ->postJson(route('storefront.subscription.vacations.store'), [
                'subscription_id' => $sub->id,
                'from_date' => $from,
                'to_date' => $from,
                'note' => 'Trip',
            ])
            ->assertOk()
            ->assertJson(['ok' => true, 'days' => 1]);

        $pauseId = $res->json('pause_id');
        $this->actingAs($user)
            ->deleteJson(route('storefront.subscription.vacations.destroy', $pauseId))
            ->assertOk()
            ->assertJson(['ok' => true, 'status' => 'cancelled']);
    }

    public function test_m_subscription_page_valid_token_no_cookies_and_tampered_token(): void
    {
        $slot = $this->enableSubscriptions();
        $user = User::factory()->create(['mobile_number' => '+919876543211']);
        CustomerProfile::query()->create(['user_id' => $user->id, 'customer_code' => 'C-M-'.$user->id]);

        $token = app(WhatsAppLinkToken::class)->issue($user->mobile_number);

        // No subscription + available -> pitch card, no Set-Cookie
        $resEmpty = $this->get(route('whatsapp.m.subscription', ['token' => $token]))
            ->assertOk()
            ->assertSee('Fresh vegetables at your door every day');
        $this->assertEmpty($resEmpty->headers->getCookies());

        // With subscription -> membership card
        Subscription::factory()->active()->create([
            'user_id' => $user->id,
            'delivery_slot_id' => $slot->id,
        ]);
        $resCard = $this->get(route('whatsapp.m.subscription', ['token' => $token]))
            ->assertOk()
            ->assertSee('Naati Daily Basket');
        $this->assertEmpty($resCard->headers->getCookies());

        // Tampered token -> 403/404 generic page
        $this->get(route('whatsapp.m.subscription', ['token' => $token.'tampered']))
            ->assertStatus(404);
    }
}
