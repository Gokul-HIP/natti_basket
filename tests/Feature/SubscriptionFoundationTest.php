<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\SubscriptionDeliveryGenerationStatus;
use App\Enums\SubscriptionDeliveryStatus;
use App\Enums\SubscriptionPauseStatus;
use App\Enums\SubscriptionStatus;
use App\Livewire\Admin\Subscriptions\Settings as SubscriptionSettingsPage;
use App\Models\AdminAuditLog;
use App\Models\Area;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\ServiceArea;
use App\Models\Subscription;
use App\Models\SubscriptionDelivery;
use App\Models\SubscriptionHoliday;
use App\Models\SubscriptionPriceTier;
use App\Models\SubscriptionSlot;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\SubscriptionLifecycleService;
use App\Services\SubscriptionPriceCalculator;
use App\Services\SubscriptionScheduleService;
use App\Services\SubscriptionSettings;
use App\Services\SubscriptionStartDateResolver;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class SubscriptionFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function makeAdmin(string $role = AdminRole::SuperAdmin->value): User
    {
        $admin = User::factory()->create();
        $admin->assignRole($role);

        return $admin;
    }

    private function seedDefaultTiers(): void
    {
        SubscriptionPriceTier::query()->create(['members' => 1, 'price_paise' => 100000, 'is_active' => true]);
        SubscriptionPriceTier::query()->create(['members' => 2, 'price_paise' => 180000, 'is_active' => true]);
        SubscriptionPriceTier::query()->create(['members' => 3, 'price_paise' => 250000, 'is_active' => true]);
    }

    public function test_price_calculator_handles_exact_tiers_overflow_and_delivery_charge(): void
    {
        $this->seedDefaultTiers();
        $calculator = app(SubscriptionPriceCalculator::class);

        $one = $calculator->quote(1);
        $this->assertSame(100000, $one['price_amount_paise']);
        $this->assertSame(0, $one['delivery_charge_amount_paise']);
        $this->assertSame(100000, $one['total_amount_paise']);

        $three = $calculator->quote(3);
        $this->assertSame(250000, $three['price_amount_paise']);
        $this->assertSame(0, $three['extra_members']);

        // For 5 members with N=3: price(3) + (5 - 3) * price(1) = 250000 + 200000
        $five = $calculator->quote(5);
        $this->assertSame(450000, $five['price_amount_paise']);
        $this->assertSame(3, $five['tier_members_used']);
        $this->assertSame(2, $five['extra_members']);

        // Turn on optional one-time delivery charge
        $admin = $this->makeAdmin();
        app(SubscriptionSettings::class)->update($admin, [
            'delivery_charge_enabled' => true,
            'delivery_charge_amount_paise' => 9900,
        ]);

        $withCharge = $calculator->quote(2);
        $this->assertSame(180000, $withCharge['price_amount_paise']);
        $this->assertSame(9900, $withCharge['delivery_charge_amount_paise']);
        $this->assertSame(189900, $withCharge['total_amount_paise']);
    }

    public function test_price_calculator_rejects_invalid_members_or_missing_tier_one(): void
    {
        $calculator = app(SubscriptionPriceCalculator::class);

        try {
            $calculator->quote(0);
            $this->fail('Expected ValidationException for members = 0');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('members', $e->errors());
        }

        SubscriptionPriceTier::query()->create(['members' => 2, 'price_paise' => 180000, 'is_active' => true]);

        try {
            $calculator->quote(4);
            $this->fail('Expected ValidationException when tier 1 is missing');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('members', $e->errors());
        }
    }

    public function test_start_date_resolver_handles_tomorrow_cutoff_and_next_week(): void
    {
        $resolver = app(SubscriptionStartDateResolver::class);
        $mondayMorning = CarbonImmutable::parse('2026-12-28 09:00:00', 'Asia/Kolkata');

        $this->assertSame('2026-12-29', $resolver->resolve('tomorrow', $mondayMorning)->toDateString());
        // Today is Monday, week_start_day default is Monday -> strictly after today = next Monday
        $this->assertSame('2027-01-04', $resolver->resolve('next_week', $mondayMorning)->toDateString());

        $admin = $this->makeAdmin();
        app(SubscriptionSettings::class)->update($admin, [
            'same_day_cutoff_time' => '18:00',
            'week_start_day' => 3, // Wednesday
        ]);

        // Wednesday next occurrence strictly after Monday 2026-12-28 is 2026-12-30
        $this->assertSame('2026-12-30', $resolver->resolve('next_week', $mondayMorning)->toDateString());

        $mondayEvening = CarbonImmutable::parse('2026-12-28 18:30:00', 'Asia/Kolkata');
        $this->assertFalse($resolver->canStartTomorrow($mondayEvening));

        try {
            $resolver->resolve('tomorrow', $mondayEvening);
            $this->fail('Expected ValidationException after same-day cutoff');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('start_date', $e->errors());
        }
    }

    public function test_schedule_generation_is_idempotent_and_skips_holidays(): void
    {
        SubscriptionHoliday::query()->create(['date' => '2026-12-30', 'reason' => 'Holiday']);

        $subscription = Subscription::factory()->active()->create([
            'plan_days' => 5,
            'start_date' => '2026-12-29',
        ]);

        $schedule = app(SubscriptionScheduleService::class);
        $rows = $schedule->generate($subscription);

        // 5 scheduled + 1 skipped_holiday = 6 rows total
        $this->assertCount(6, $rows);
        $this->assertSame(5, $rows->where('status', SubscriptionDeliveryStatus::Scheduled)->count());
        $this->assertSame(1, $rows->where('status', SubscriptionDeliveryStatus::SkippedHoliday)->count());

        $subscription->refresh();
        $this->assertSame('2027-01-03', $subscription->end_date->toDateString());

        // Calling generate again must not duplicate rows
        $rowsAgain = $schedule->generate($subscription);
        $this->assertCount(6, $rowsAgain);
    }

    public function test_pause_extends_end_date_respects_notice_and_early_resume_shrinks(): void
    {
        $nowBeforeCutoff = CarbonImmutable::parse('2026-12-28 19:00:00', 'Asia/Kolkata');
        $nowAfterCutoff = CarbonImmutable::parse('2026-12-28 21:00:00', 'Asia/Kolkata');

        $subscription = Subscription::factory()->active()->create([
            'plan_days' => 5,
            'start_date' => '2026-12-29',
        ]);

        $schedule = app(SubscriptionScheduleService::class);
        $schedule->generate($subscription);
        $this->assertSame('2027-01-02', $subscription->fresh()->end_date->toDateString());

        // After 20:00 cutoff, pausing tomorrow (2026-12-29) must fail
        try {
            $schedule->applyPause(
                $subscription,
                CarbonImmutable::parse('2026-12-29', 'Asia/Kolkata'),
                CarbonImmutable::parse('2026-12-30', 'Asia/Kolkata'),
                now: $nowAfterCutoff,
            );
            $this->fail('Expected ValidationException after notice cutoff');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('from_date', $e->errors());
        }

        // Before 20:00 cutoff, pausing 2026-12-29..2026-12-30 (2 days) extends end_date by 2 days
        $pause = $schedule->applyPause(
            $subscription,
            CarbonImmutable::parse('2026-12-29', 'Asia/Kolkata'),
            CarbonImmutable::parse('2026-12-30', 'Asia/Kolkata'),
            now: $nowBeforeCutoff,
        );

        $this->assertSame(2, $pause->days);
        $this->assertSame(SubscriptionPauseStatus::Scheduled, $pause->status);
        $this->assertSame('2027-01-04', $subscription->fresh()->end_date->toDateString());

        $counts = $schedule->counts($subscription);
        $this->assertSame(5, $counts['scheduled']);
        $this->assertSame(2, $counts['skipped_vacation']);

        // End pause early to resume on 2026-12-30 (frees 1 day)
        $schedule->endPauseEarly(
            $pause,
            CarbonImmutable::parse('2026-12-30', 'Asia/Kolkata'),
            now: $nowBeforeCutoff,
        );

        $this->assertSame('2027-01-03', $subscription->fresh()->end_date->toDateString());
        $countsAfter = $schedule->counts($subscription);
        $this->assertSame(5, $countsAfter['scheduled']);
        $this->assertSame(1, $countsAfter['skipped_vacation']);
    }

    public function test_pause_respects_max_pause_days_and_never_touches_delivered_rows(): void
    {
        $admin = $this->makeAdmin();
        app(SubscriptionSettings::class)->update($admin, ['max_pause_days' => 2]);

        $now = CarbonImmutable::parse('2026-12-28 10:00:00', 'Asia/Kolkata');
        $subscription = Subscription::factory()->active()->create([
            'plan_days' => 4,
            'start_date' => '2026-12-29',
        ]);

        $schedule = app(SubscriptionScheduleService::class);
        $schedule->generate($subscription);

        // Mark first delivery as delivered
        $first = $subscription->deliveries()->orderBy('delivery_date')->first();
        $first->update([
            'status' => SubscriptionDeliveryStatus::Delivered,
            'delivered_at' => $now,
        ]);

        try {
            $schedule->applyPause(
                $subscription,
                CarbonImmutable::parse('2026-12-29', 'Asia/Kolkata'),
                CarbonImmutable::parse('2026-12-31', 'Asia/Kolkata'),
                now: $now,
            );
            $this->fail('Expected ValidationException when exceeding max_pause_days');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('to_date', $e->errors());
        }

        // Pause 2 days covering delivered row + next day: delivered row must remain delivered
        $schedule->applyPause(
            $subscription,
            CarbonImmutable::parse('2026-12-29', 'Asia/Kolkata'),
            CarbonImmutable::parse('2026-12-30', 'Asia/Kolkata'),
            now: $now,
        );

        $this->assertSame(SubscriptionDeliveryStatus::Delivered, $first->fresh()->status);
        $this->assertSame(1, $schedule->counts($subscription)['skipped_vacation']);
    }

    public function test_apply_holiday_shifts_live_subscription(): void
    {
        $subscription = Subscription::factory()->active()->create([
            'plan_days' => 3,
            'start_date' => '2026-12-29',
        ]);

        $schedule = app(SubscriptionScheduleService::class);
        $schedule->generate($subscription);
        $this->assertSame('2026-12-31', $subscription->fresh()->end_date->toDateString());

        $affected = $schedule->applyHoliday(CarbonImmutable::parse('2026-12-30', 'Asia/Kolkata'), 'Bandh');
        $this->assertSame(1, $affected);
        $this->assertSame('2027-01-01', $subscription->fresh()->end_date->toDateString());
        $this->assertSame(1, $schedule->counts($subscription)['skipped_holiday']);
    }

    public function test_cancellation_rules_for_customer_and_admin(): void
    {
        $schedule = app(SubscriptionScheduleService::class);

        // Customer cancels before any delivery -> refund_required = true, live_user_id = null
        $sub1 = Subscription::factory()->upcoming()->create(['plan_days' => 3, 'start_date' => '2026-12-29']);
        $schedule->generate($sub1);
        $cancelled1 = $schedule->cancel($sub1, 'customer', 'Changed mind');

        $this->assertSame(SubscriptionStatus::Cancelled, $cancelled1->status);
        $this->assertNull($cancelled1->live_user_id);
        $this->assertTrue($cancelled1->refund_required);
        $this->assertSame(3, $schedule->counts($cancelled1)['cancelled']);

        // Customer cannot cancel after first delivery
        $sub2 = Subscription::factory()->active()->create(['plan_days' => 3, 'start_date' => '2026-12-29']);
        $schedule->generate($sub2);
        $sub2->deliveries()->orderBy('delivery_date')->first()->update([
            'status' => SubscriptionDeliveryStatus::Delivered,
            'delivered_at' => now('Asia/Kolkata'),
        ]);

        try {
            $schedule->cancel($sub2, 'customer', 'Want refund');
            $this->fail('Expected ValidationException when customer cancels after delivery');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('subscription', $e->errors());
        }

        // Admin can cancel after first delivery with refund_required = false
        $cancelled2 = $schedule->cancel($sub2, 'admin', 'Ops cancel');
        $this->assertSame(SubscriptionStatus::Cancelled, $cancelled2->status);
        $this->assertNull($cancelled2->live_user_id);
        $this->assertFalse($cancelled2->refund_required);
    }

    public function test_only_one_live_subscription_per_customer_enforced_by_service_and_db(): void
    {
        $this->seedDefaultTiers();
        $user = User::factory()->create();
        $lifecycle = app(SubscriptionLifecycleService::class);
        $now = CarbonImmutable::parse('2026-12-28 10:00:00', 'Asia/Kolkata');

        $first = $lifecycle->createPending($user, ['members' => 2, 'start_choice' => 'tomorrow'], $now);
        $this->assertSame($user->id, $first->live_user_id);

        // Service rejects second live subscription
        try {
            $lifecycle->createPending($user, ['members' => 1, 'start_choice' => 'tomorrow'], $now);
            $this->fail('Expected ValidationException for second live subscription');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('subscription', $e->errors());
        }

        // Database unique index rejects duplicate live_user_id directly
        $this->expectException(QueryException::class);
        Subscription::factory()->create([
            'user_id' => $user->id,
            'live_user_id' => $user->id,
            'status' => SubscriptionStatus::Active,
        ]);
    }

    public function test_lifecycle_activate_after_payment_is_idempotent(): void
    {
        $this->seedDefaultTiers();
        $user = User::factory()->create();
        $lifecycle = app(SubscriptionLifecycleService::class);
        $now = CarbonImmutable::parse('2026-12-28 10:00:00', 'Asia/Kolkata');

        $pending = $lifecycle->createPending($user, ['members' => 1, 'start_choice' => 'tomorrow'], $now);
        $activated = $lifecycle->activateAfterPayment($pending, 'razorpay', 'pay_123', $now);

        $this->assertSame(SubscriptionStatus::Upcoming, $activated->status);
        $this->assertSame('paid', $activated->payment_status);
        $this->assertSame(30, $activated->deliveries()->count());

        // Calling again does not duplicate rows
        $again = $lifecycle->activateAfterPayment($activated, 'razorpay', 'pay_123', $now);
        $this->assertSame(30, $again->deliveries()->count());
    }

    public function test_due_on_and_due_counts_for_addendum(): void
    {
        $date = CarbonImmutable::parse('2026-12-30', 'Asia/Kolkata');
        $slotA = SubscriptionSlot::query()->create(['name' => 'Morning', 'starts_at' => '06:00', 'ends_at' => '08:00', 'is_active' => true]);
        $slotB = SubscriptionSlot::query()->create(['name' => 'Mid-Morning', 'starts_at' => '08:00', 'ends_at' => '10:00', 'is_active' => true]);
        $city = City::query()->create(['name' => 'Bengaluru', 'is_active' => true]);
        $area = Area::query()->create(['city_id' => $city->id, 'name' => 'Indiranagar', 'is_active' => true]);
        $store = LocalStore::query()->create([
            'store_code' => 'SUB01',
            'name' => 'Subscription Hub',
            'contact_person' => 'Lead',
            'mobile_number' => '9876500199',
            'email' => 'sub@naati.test',
            'address' => 'Test St',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'is_active' => true,
        ]);
        $serviceArea = ServiceArea::query()->create([
            'area_id' => $area->id,
            'pincode' => '560038',
            'delivery_charge_paise' => 0,
            'is_active' => true,
        ]);
        $custUser = User::factory()->create();
        $profile = CustomerProfile::query()->create([
            'user_id' => $custUser->id,
            'customer_code' => 'CUST-SUB-01',
        ]);
        $addr = CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'service_area_id' => $serviceArea->id,
            'label' => 'Home',
            'recipient_name' => $custUser->name,
            'recipient_mobile' => '+919876543210',
            'address_line_1' => 'Test St',
            'city' => 'Bengaluru',
            'state' => 'Karnataka',
            'pincode' => '560038',
        ]);
        $order = Order::query()->create([
            'order_code' => 'NB-SUB-TEST-001',
            'customer_profile_id' => $profile->id,
            'customer_address_id' => $addr->id,
            'service_area_id' => $serviceArea->id,
            'delivery_address_snapshot' => ['recipient_name' => $custUser->name, 'address_line_1' => 'Test St', 'city' => 'Bengaluru', 'pincode' => '560038'],
            'order_status' => OrderStatus::Confirmed,
            'payment_status' => OrderPaymentStatus::Paid,
            'subtotal_paise' => 10000,
            'payable_amount_paise' => 10000,
            'source_channel' => 'storefront',
            'placed_at' => $date,
        ]);

        $liveSub1 = Subscription::factory()->active()->create();
        $liveSub2 = Subscription::factory()->upcoming()->create();
        $cancelledSub = Subscription::factory()->cancelled()->create();

        SubscriptionDelivery::factory()->create([
            'subscription_id' => $liveSub1->id,
            'delivery_date' => $date->toDateString(),
            'status' => SubscriptionDeliveryStatus::Scheduled,
            'delivery_slot_id' => $slotA->id,
            'local_store_id' => $store->id,
            'order_id' => $order->id,
            'generation_status' => SubscriptionDeliveryGenerationStatus::Created,
        ]);

        SubscriptionDelivery::factory()->create([
            'subscription_id' => $liveSub2->id,
            'delivery_date' => $date->toDateString(),
            'status' => SubscriptionDeliveryStatus::Scheduled,
            'delivery_slot_id' => $slotB->id,
            'local_store_id' => null,
            'order_id' => null,
            'generation_status' => SubscriptionDeliveryGenerationStatus::Failed,
            'generation_error' => 'Out of stock',
        ]);

        // Skipped delivery on same date
        $liveSub3 = Subscription::factory()->active()->create();
        SubscriptionDelivery::factory()->skippedVacation()->create([
            'subscription_id' => $liveSub3->id,
            'delivery_date' => $date->toDateString(),
        ]);

        // Cancelled subscription delivery should not count as due
        SubscriptionDelivery::factory()->create([
            'subscription_id' => $cancelledSub->id,
            'delivery_date' => $date->toDateString(),
            'status' => SubscriptionDeliveryStatus::Scheduled,
        ]);

        $schedule = app(SubscriptionScheduleService::class);
        $due = $schedule->dueOn($date);

        $this->assertCount(2, $due['deliveries']);
        $this->assertSame(1, $due['by_slot'][(string) $slotA->id]);
        $this->assertSame(1, $due['by_slot'][(string) $slotB->id]);
        $this->assertSame(1, $due['by_store'][(string) $store->id]);
        $this->assertSame(1, $due['by_store']['unassigned']);

        $counts = $schedule->dueCountsFor($date);
        $this->assertSame([
            'due' => 2,
            'with_order' => 1,
            'without_order' => 1,
            'failed' => 1,
            'skipped' => 1,
        ], $counts);
    }

    public function test_admin_settings_page_requires_permission_and_saves_with_audit_log(): void
    {
        $unauthorized = User::factory()->create();
        $unauthorized->assignRole(AdminRole::PackingStaff->value);

        $this->actingAs($unauthorized)
            ->get(route('admin.subscriptions.settings'))
            ->assertForbidden();

        $admin = $this->makeAdmin(AdminRole::Admin->value);
        $this->actingAs($admin)
            ->get(route('admin.subscriptions.settings'))
            ->assertRedirect(route('admin.subscriptions.index', ['settings' => 1]));

        $this->actingAs($admin)
            ->get(route('admin.subscriptions.index', ['settings' => 1]))
            ->assertOk()
            ->assertSee('Subscription Settings');

        Livewire::actingAs($admin)
            ->test(SubscriptionSettingsPage::class)
            ->set('enabled', true)
            ->set('planDays', '28')
            ->set('deliveryChargeEnabled', true)
            ->set('deliveryChargeRupees', '50')
            ->set('weekStartDay', '2')
            ->set('sameDayCutoffTime', '19:30')
            ->set('noticeCutoffTime', '21:00')
            ->set('maxPauseDays', '10')
            ->call('saveSettings')
            ->assertHasNoErrors()
            ->set('tierMembers', '1')
            ->set('tierPriceRupees', '1200')
            ->call('saveTier')
            ->assertHasNoErrors()
            ->set('slotName', 'Morning')
            ->set('slotOrderSlot', 'morning')
            ->set('slotStartsAt', '06:30')
            ->set('slotEndsAt', '08:30')
            ->call('saveSlot')
            ->assertHasNoErrors()
            ->set('holidayDate', '2027-01-26')
            ->set('holidayReason', 'Republic Day')
            ->call('addHoliday')
            ->assertHasNoErrors();

        $this->assertSame('1', SystemSetting::query()->where('key', SubscriptionSettings::KEY_ENABLED)->value('value'));
        $this->assertSame('28', SystemSetting::query()->where('key', SubscriptionSettings::KEY_PLAN_DAYS)->value('value'));
        $this->assertSame('5000', SystemSetting::query()->where('key', SubscriptionSettings::KEY_DELIVERY_CHARGE_AMOUNT_PAISE)->value('value'));
        $this->assertTrue(SubscriptionPriceTier::query()->where('members', 1)->where('price_paise', 120000)->exists());
        $this->assertTrue(SubscriptionSlot::query()->where('name', 'Morning')->exists());
        $this->assertTrue(SubscriptionHoliday::query()->whereDate('date', '2027-01-26')->exists());
        $this->assertTrue(AdminAuditLog::query()->where('action', 'settings.subscription_updated')->exists());
    }
}
