<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\SubscriptionDeliveryGenerationStatus;
use App\Enums\SubscriptionDeliveryStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Order;
use App\Models\Subscription;
use App\Models\SubscriptionDelivery;
use App\Models\User;
use App\Services\OrderDeliveryService;
use App\Services\OrderFulfillmentService;
use App\Services\SubscriptionDailyOrderService;
use App\Services\SubscriptionScheduleService;
use App\Support\AdminNavigation;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Validation\ValidationException;
use Tests\Support\CreatesSubscriptionFixtures;
use Tests\TestCase;

class SubscriptionDailyOrdersSo1Test extends TestCase
{
    use CreatesSubscriptionFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_daily_packs_hidden_from_navigation_and_routes_redirect(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(AdminRole::SuperAdmin->value);

        $navLabels = collect(AdminNavigation::groups())
            ->flatMap(fn (array $group): array => array_column($group['items'] ?? [], 'label'))
            ->all();

        $this->assertNotContains('Daily Packs', $navLabels);

        $this->actingAs($admin)
            ->get(route('admin.subscriptions.packs.index'))
            ->assertRedirect(route('admin.subscriptions.index'));

        $this->actingAs($admin)
            ->get('/admin/subscriptions/packs/999')
            ->assertRedirect(route('admin.subscriptions.index'));
    }

    public function test_due_delivery_creates_empty_order_idempotent_catch_up_and_partner_assigned(): void
    {
        $geo = $this->makeGeoAndStore('SO1A');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876566001', 'Daily Customer');
        $partner = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Daily Rider');

        $yesterday = CarbonImmutable::now('Asia/Kolkata')->subDay()->startOfDay();
        $tomorrow = CarbonImmutable::now('Asia/Kolkata')->addDay()->startOfDay();

        $sub = $this->makeSubWithSchedule($cust['user'], $cust['address'], $geo['store'], $yesterday, 5, SubscriptionStatus::Active);

        // Mark day 3 skipped_vacation so no order is created for it
        $skippedRow = $sub->deliveries()->orderBy('delivery_date')->skip(2)->firstOrFail();
        $skippedRow->update(['status' => SubscriptionDeliveryStatus::SkippedVacation, 'seq' => null]);

        $service = app(SubscriptionDailyOrderService::class);
        $first = $service->generateDueOrders($tomorrow);

        // Day 1 (yesterday), Day 2 (today), Day 4 (tomorrow if scheduled) -> catch-up creates all due <= tomorrow, skips vacation row
        $this->assertGreaterThanOrEqual(2, $first['created']);
        $this->assertSame(0, $first['failed']);
        $this->assertNull($skippedRow->fresh()->order_id);

        $createdDelivery = $sub->deliveries()->whereNotNull('order_id')->orderBy('delivery_date')->firstOrFail();
        $order = Order::query()->findOrFail($createdDelivery->order_id);
        $this->assertSame(0, $order->items()->count());
        $this->assertSame(0, (int) $order->payable_amount_paise);
        $this->assertSame(0, (int) $order->delivery_charge_paise);
        $this->assertSame(OrderStatus::Confirmed, $order->order_status);
        $this->assertSame(OrderPaymentStatus::Paid, $order->payment_status);
        $this->assertTrue((bool) $order->is_subscription);
        $this->assertSame($partner->id, $order->assigned_delivery_partner_id);
        $this->assertSame(SubscriptionDeliveryGenerationStatus::Created, $createdDelivery->generation_status);

        // Re-run is strictly idempotent
        $second = $service->generateDueOrders($tomorrow);
        $this->assertSame(0, $second['created']);
        $this->assertGreaterThanOrEqual(2, $second['already_created']);
    }

    public function test_dispatch_and_packing_blocked_when_order_has_zero_items(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(AdminRole::SuperAdmin->value);

        $geo = $this->makeGeoAndStore('SO1G');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876566002', 'Guard Customer');
        $partner = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Guard Rider');

        $order = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-SUB-EMPTY1',
            'order_status' => OrderStatus::ReadyForDispatch,
            'delivery_status' => OrderDeliveryStatus::PartnerAssigned,
            'assigned_delivery_partner_id' => $partner->id,
        ]);

        try {
            app(OrderDeliveryService::class)->dispatchOrder($admin, $order);
            $this->fail('Expected ValidationException for empty order dispatch');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Add products before dispatch', implode(' ', collect($e->errors())->flatten()->all()));
        }

        $confirmedOrder = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-SUB-EMPTY2',
            'order_status' => OrderStatus::Confirmed,
            'delivery_status' => OrderDeliveryStatus::StoreAssigned,
        ]);

        try {
            app(OrderFulfillmentService::class)->startPacking($admin, $confirmedOrder);
            $this->fail('Expected ValidationException for empty order packing');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Add products before dispatch', implode(' ', collect($e->errors())->flatten()->all()));
        }
    }

    public function test_vacation_sets_updated_date_cancels_existing_order_and_cancel_clears_pairs(): void
    {
        $geo = $this->makeGeoAndStore('SO1V');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876566003', 'Vac Customer');
        $start = CarbonImmutable::parse('2027-01-10', 'Asia/Kolkata');

        $sub = $this->makeSubWithSchedule($cust['user'], $cust['address'], $geo['store'], $start, 5, SubscriptionStatus::Upcoming);

        $rows = $sub->deliveries()->orderBy('delivery_date')->get();
        $this->assertCount(5, $rows);

        // Attach an order to day 2 to verify vacation cancels it cleanly
        $existingOrder = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-SUB-VAC1',
            'order_status' => OrderStatus::Confirmed,
            'delivery_status' => OrderDeliveryStatus::StoreAssigned,
        ]);
        $rows[1]->update(['order_id' => $existingOrder->id, 'generation_status' => SubscriptionDeliveryGenerationStatus::Created]);

        $schedule = app(SubscriptionScheduleService::class);
        $pause = $schedule->applyPause(
            subscription: $sub,
            fromDate: $rows[1]->delivery_date,
            toDate: $rows[2]->delivery_date,
            requestedBy: 'admin',
            overrideCutoff: true,
        );

        // Existing order on skipped date was cancelled and unlinked
        $this->assertSame(OrderStatus::Cancelled, $existingOrder->fresh()->order_status);
        $this->assertSame(OrderDeliveryStatus::Cancelled, $existingOrder->fresh()->delivery_status);

        $skipped1 = $rows[1]->fresh();
        $skipped2 = $rows[2]->fresh();
        $this->assertSame(SubscriptionDeliveryStatus::SkippedVacation, $skipped1->status);
        $this->assertNull($skipped1->order_id);
        $this->assertNotNull($skipped1->updated_date);
        $this->assertNotNull($skipped2->updated_date);

        $comp1 = SubscriptionDelivery::query()->where('extension_for_delivery_id', $skipped1->id)->firstOrFail();
        $comp2 = SubscriptionDelivery::query()->where('extension_for_delivery_id', $skipped2->id)->firstOrFail();
        $this->assertSame($skipped1->updated_date->toDateString(), $comp1->delivery_date->toDateString());
        $this->assertSame($skipped2->updated_date->toDateString(), $comp2->delivery_date->toDateString());

        // Cancel vacation -> clears updated_date and removes compensating rows
        $schedule->cancelPause($pause, overrideCutoff: true, actorType: 'admin');

        $this->assertSame(SubscriptionDeliveryStatus::Scheduled, $rows[1]->fresh()->status);
        $this->assertNull($rows[1]->fresh()->updated_date);
        $this->assertNull($rows[2]->fresh()->updated_date);
        $this->assertDatabaseMissing('subscription_deliveries', ['id' => $comp1->id]);
        $this->assertDatabaseMissing('subscription_deliveries', ['id' => $comp2->id]);
    }

    public function test_membership_card_shows_being_prepared_when_order_is_empty(): void
    {
        $geo = $this->makeGeoAndStore('SO1C');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876566004', 'Card Customer');
        $tomorrow = CarbonImmutable::now('Asia/Kolkata')->addDay()->startOfDay();

        $sub = $this->makeSubWithSchedule($cust['user'], $cust['address'], $geo['store'], $tomorrow, 5, SubscriptionStatus::Upcoming);
        $sub->load(['slot', 'deliveries.slot', 'deliveries.order.items', 'pauses']);
        $nextDelivery = $sub->deliveries->sortBy('delivery_date')->first();

        $html = Blade::render(
            '<x-subscription-membership-card :subscription="$sub" :next-scheduled-delivery="$next" :effective-status="$status" :auto-renew-url="url(\'/test\')" :vacation-add-url="url(\'/test\')" :vacation-cancel-base-url="url(\'/test\')" :slot-change-url="url(\'/test\')" />',
            ['sub' => $sub, 'next' => $nextDelivery, 'status' => SubscriptionStatus::Upcoming],
        );

        $this->assertStringContainsString('Your basket is being prepared by our team.', $html);
    }

    public function test_vacation_cancel_cutoff_full_refusal_partial_cancel_and_admin_override(): void
    {
        $geo = $this->makeGeoAndStore('SO1CUT');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876566005', 'Cutoff Customer');
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);

        // Configure cutoff to 13:00 (1:00 PM)
        app(\App\Services\SubscriptionSettings::class)->update($admin, ['notice_cutoff_time' => '13:00']);

        $start = CarbonImmutable::parse('2027-01-10', 'Asia/Kolkata');
        $sub = $this->makeSubWithSchedule($cust['user'], $cust['address'], $geo['store'], $start, 6, SubscriptionStatus::Active);
        $rows = $sub->deliveries()->orderBy('delivery_date')->get();

        $schedule = app(SubscriptionScheduleService::class);
        $pause = $schedule->applyPause(
            subscription: $sub,
            fromDate: $rows[1]->delivery_date, // 11 Jan
            toDate: $rows[3]->delivery_date,   // 13 Jan
            requestedBy: 'admin',
            overrideCutoff: true,
        );

        // 1) After cutoff for ALL days (13 Jan 2:00 PM -> earliest is 15 Jan) -> refused
        $afterAll = CarbonImmutable::parse('2027-01-13 14:00:00', 'Asia/Kolkata');
        try {
            $schedule->cancelPause($pause, overrideCutoff: false, actorUserId: $cust['user']->id, actorType: 'customer', now: $afterAll);
            $this->fail('Expected ValidationException when all vacation days are past cutoff');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertStringContainsString(
                'These days can no longer be changed. Please contact support.',
                implode(' ', collect($e->errors())->flatten()->all()),
            );
        }

        // 2) Partial multi-day cancel (10 Jan 14:00 -> earliest is 12 Jan):
        //    11 Jan stays skipped, 12 Jan & 13 Jan revert to Scheduled and clear updated_date.
        $partialNow = CarbonImmutable::parse('2027-01-10 14:00:00', 'Asia/Kolkata');
        $partial = $schedule->cancelPause($pause, overrideCutoff: false, actorUserId: $cust['user']->id, actorType: 'customer', now: $partialNow);

        $this->assertSame(SubscriptionDeliveryStatus::SkippedVacation, $rows[1]->fresh()->status);
        $this->assertNotNull($rows[1]->fresh()->updated_date);
        $this->assertSame(SubscriptionDeliveryStatus::Scheduled, $rows[2]->fresh()->status);
        $this->assertNull($rows[2]->fresh()->updated_date);
        $this->assertSame(SubscriptionDeliveryStatus::Scheduled, $rows[3]->fresh()->status);
        $this->assertNull($rows[3]->fresh()->updated_date);
        $this->assertSame('2027-01-11', $partial->to_date->toDateString());
        $this->assertSame(1, (int) $partial->days);

        // 3) Admin override cancels remaining past-cutoff day and reverts it
        $schedule->cancelPause($partial, overrideCutoff: true, actorUserId: $admin->id, actorType: 'admin', now: $afterAll);
        $this->assertSame(SubscriptionDeliveryStatus::Scheduled, $rows[1]->fresh()->status);
        $this->assertNull($rows[1]->fresh()->updated_date);
    }

    public function test_hourly_daily_orders_gated_by_notice_cutoff_and_idempotent(): void
    {
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $geo = $this->makeGeoAndStore('SO2G');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876566006', 'Gate Customer');
        $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Gate Rider');

        app(\App\Services\SubscriptionSettings::class)->update($admin, ['notice_cutoff_time' => '13:00']);

        $today = CarbonImmutable::parse('2027-01-10', 'Asia/Kolkata');
        $tomorrow = $today->addDay();
        $dayAfter = $today->addDays(2);

        $sub = $this->makeSubWithSchedule($cust['user'], $cust['address'], $geo['store'], $today, 4, SubscriptionStatus::Active);
        $rows = $sub->deliveries()->orderBy('delivery_date')->get();

        $service = app(SubscriptionDailyOrderService::class);
        $schedule = app(SubscriptionScheduleService::class);

        // 1) Before cutoff (10:30 AM): today IS created, tomorrow is NOT, dayAfter is NOT.
        $beforeNow = CarbonImmutable::parse('2027-01-10 10:30:00', 'Asia/Kolkata');
        $r1 = $service->generateDueOrders(null, $admin, null, $beforeNow);
        $this->assertTrue($r1['gated']);
        $this->assertSame('1:00 PM', $r1['cutoff_label']);
        $this->assertSame(1, $r1['created']);
        $this->assertNotNull($rows[0]->fresh()->order_id);
        $this->assertNull($rows[1]->fresh()->order_id);
        $this->assertNull($rows[2]->fresh()->order_id);

        // Vacation booked before cutoff for day 2 (tomorrow) -> skipped_vacation, never gets an order.
        $schedule->applyPause($sub, $tomorrow, $tomorrow, requestedBy: 'customer', now: $beforeNow);
        $this->assertSame(SubscriptionDeliveryStatus::SkippedVacation, $rows[1]->fresh()->status);

        // 2) At/after cutoff (1:05 PM): tomorrow skipped row gets NO order; activate another sub for tomorrow.
        $afterNow = CarbonImmutable::parse('2027-01-10 13:05:00', 'Asia/Kolkata');
        $cust2 = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876566007', 'Late Sub Customer');
        $sub2 = $this->makeSubWithSchedule($cust2['user'], $cust2['address'], $geo['store'], $tomorrow, 3, SubscriptionStatus::Active);
        $sub2Rows = $sub2->deliveries()->orderBy('delivery_date')->get();

        $r2 = $service->generateDueOrders(null, $admin, null, $afterNow);
        $this->assertFalse($r2['gated']);
        $this->assertSame(1, $r2['created']);
        $this->assertNull($rows[1]->fresh()->order_id);
        $this->assertNotNull($sub2Rows[0]->fresh()->order_id);
        $this->assertNull($sub2Rows[1]->fresh()->order_id); // never beyond tomorrow

        // 3) Repeated runs (3x total) create zero duplicates.
        $r3 = $service->generateDueOrders(null, $admin, null, $afterNow);
        $r4 = $service->generateDueOrders(null, $admin, null, $afterNow);
        $this->assertSame(0, $r3['created']);
        $this->assertSame(0, $r4['created']);

        // 4) Explicit-date run ignores the time gate.
        $rExplicit = $service->generateDueOrders($dayAfter, $admin, null, $beforeNow);
        $this->assertFalse($rExplicit['gated']);
        $this->assertNotNull($sub2Rows[1]->fresh()->order_id);

        // 5) Schedule line registered hourly at minute 5 in Asia/Kolkata.
        $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->filter(fn ($e) => str_contains((string) $e->command, 'subscriptions:create-daily-orders'));
        $this->assertCount(1, $events);
        $this->assertSame('5 * * * *', $events->first()->expression);
    }

    public function test_safety_net_retry_cap_past_row_alert_log_and_manual_create_order_now(): void
    {
        \Illuminate\Support\Facades\Event::fake([\App\Events\AdminOperationalAlertOccurred::class]);
        \Illuminate\Support\Facades\Log::spy();

        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $geo = $this->makeGeoAndStore('SO3SN');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876566008', 'Safety Customer');
        $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Safety Rider');

        $yesterday = CarbonImmutable::now('Asia/Kolkata')->subDay()->startOfDay();
        $today = $yesterday->addDay();

        $sub = $this->makeSubWithSchedule($cust['user'], $cust['address'], $geo['store'], $yesterday, 3, SubscriptionStatus::Active);
        $rows = $sub->deliveries()->orderBy('delivery_date')->get();

        // Mark today's row as already exhausted at 5/5 failures -> must NOT be retried
        $rows[1]->update([
            'generation_status' => SubscriptionDeliveryGenerationStatus::Failed,
            'generation_error' => SubscriptionDailyOrderService::formatAttemptError(5, 'Store missing'),
        ]);

        $service = app(SubscriptionDailyOrderService::class);
        $res = $service->generateDueOrders(null, $admin, null, $today->setTime(10, 5));

        // Past row (yesterday) NOT auto-created; exhausted failed row (today) NOT retried.
        $this->assertSame(0, $res['created']);
        $this->assertSame(1, $res['missed_past']);
        $this->assertNull($rows[0]->fresh()->order_id);
        $this->assertNull($rows[1]->fresh()->order_id);
        $this->assertSame(5, SubscriptionDailyOrderService::parseAttempts($rows[1]->fresh()->generation_error));

        // Alert dispatched with dedupeKey per date and summary log written
        \Illuminate\Support\Facades\Event::assertDispatched(
            \App\Events\AdminOperationalAlertOccurred::class,
            fn ($event): bool => $event->type === \App\Enums\AdminNotificationType::SubscriptionOrdersMissing
                && $event->dedupeKey === 'subscription-orders-missing-'.$today->toDateString(),
        );
        \Illuminate\Support\Facades\Log::shouldHaveReceived('info')->withArgs(
            fn ($msg): bool => str_contains((string) $msg, 'Daily subscription order run summary'),
        );

        // Manual "Create order now" creates exactly one order, is idempotent, and audited
        \Livewire\Livewire::actingAs($admin)
            ->test(\App\Livewire\Admin\Subscriptions\Show::class, ['subscription' => $sub])
            ->assertSee('Create order now')
            ->call('createOrderNow', $rows[0]->id);

        $orderId = $rows[0]->fresh()->order_id;
        $this->assertNotNull($orderId);

        // Re-running createOrderNow is idempotent (same order)
        \Livewire\Livewire::actingAs($admin)
            ->test(\App\Livewire\Admin\Subscriptions\Show::class, ['subscription' => $sub])
            ->call('createOrderNow', $rows[0]->id);
        $this->assertSame($orderId, $rows[0]->fresh()->order_id);

        // Permission gate: customer cannot call createOrderNow
        \Livewire\Livewire::actingAs($cust['user'])
            ->test(\App\Livewire\Admin\Subscriptions\Show::class, ['subscription' => $sub])
            ->assertForbidden();
    }

    private function makeSubWithSchedule(
        User $user,
        \App\Models\CustomerAddress $address,
        \App\Models\LocalStore $store,
        CarbonImmutable $startDate,
        int $planDays,
        SubscriptionStatus $status,
    ): Subscription {
        $slot = \App\Models\SubscriptionSlot::query()->first() ?? $this->makeSubscriptionSlot('Morning-'.$planDays.'-'.uniqid());
        $sub = Subscription::query()->create([
            'user_id' => $user->id,
            'customer_name' => $user->name,
            'customer_phone' => $user->mobile_number ?? '+919876500000',
            'customer_address_id' => $address->id,
            'address_snapshot' => [
                'recipient_name' => $address->recipient_name,
                'address_line_1' => $address->address_line_1,
            ],
            'members' => 2,
            'delivery_slot_id' => $slot->id,
            'plan_days' => $planDays,
            'price_amount_paise' => 100000,
            'delivery_charge_amount_paise' => 0,
            'total_amount_paise' => 100000,
            'start_date' => $startDate->toDateString(),
            'status' => $status,
            'live_user_id' => $user->id,
            'auto_renew' => false,
            'payment_provider' => 'razorpay',
            'payment_reference' => 'pay_test_'.uniqid(),
            'payment_status' => 'paid',
            'paid_at' => CarbonImmutable::now('Asia/Kolkata'),
            'local_store_id' => $store->id,
            'assignment_mode' => 'automatic',
        ]);

        app(SubscriptionScheduleService::class)->generate($sub);

        return $sub->fresh();
    }
}
