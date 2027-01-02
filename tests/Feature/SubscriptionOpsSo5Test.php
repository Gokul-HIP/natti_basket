<?php

namespace Tests\Feature;

use App\Enums\AdminNotificationType;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\SubscriptionDeliveryGenerationStatus;
use App\Enums\SubscriptionDeliveryStatus;
use App\Enums\SubscriptionStatus;
use App\Events\AdminOperationalAlertOccurred;
use App\Livewire\Admin\Dashboard;
use App\Models\AdminAuditLog;
use App\Models\Subscription;
use App\Models\SubscriptionDelivery;
use App\Services\SubscriptionDailyOrderService;
use App\Services\SubscriptionOpsService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\Support\CreatesSubscriptionFixtures;
use Tests\TestCase;

class SubscriptionOpsSo5Test extends TestCase
{
    use CreatesSubscriptionFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_day_stats_counts_mixed_day_and_ignores_skipped_vacation(): void
    {
        $geo = $this->makeGeoAndStore('SO5A');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876522001', 'Ops Customer');
        $slot = $this->makeSubscriptionSlot('Morning');
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();

        $sub = Subscription::query()->create([
            'user_id' => $cust['user']->id,
            'customer_name' => 'Ops Customer',
            'customer_phone' => '+919876522001',
            'customer_address_id' => $cust['address']->id,
            'address_snapshot' => ['recipient_name' => 'Ops Customer', 'address_line_1' => '12 Main'],
            'members' => 2,
            'delivery_slot_id' => $slot->id,
            'plan_days' => 6,
            'price_amount_paise' => 100000,
            'delivery_charge_amount_paise' => 0,
            'total_amount_paise' => 100000,
            'start_date' => $today->toDateString(),
            'status' => SubscriptionStatus::Active,
            'auto_renew' => false,
            'payment_provider' => 'razorpay',
            'payment_reference' => 'pay_so5_'.uniqid(),
            'payment_status' => 'paid',
            'paid_at' => $today,
            'local_store_id' => $geo['store']->id,
            'assignment_mode' => 'automatic',
        ]);

        $mkRow = function (int $dayOffset, array $attrs = []) use ($sub, $today, $slot, $geo): SubscriptionDelivery {
            return SubscriptionDelivery::query()->create(array_merge([
                'subscription_id' => $sub->id,
                'delivery_date' => $today->addDays($dayOffset)->toDateString(),
                'status' => SubscriptionDeliveryStatus::Scheduled,
                'delivery_slot_id' => $slot->id,
                'local_store_id' => $geo['store']->id,
                'generation_status' => SubscriptionDeliveryGenerationStatus::Pending,
            ], $attrs));
        };

        // Use distinct dates on the same sub? Better: one row per date across multiple subs
        $makeOrder = fn (string $code, OrderDeliveryStatus $ds) => $this->makeSubscriptionOrder(
            $cust['profile'],
            $cust['address'],
            $geo['serviceArea'],
            $geo['store'],
            [
                'order_code' => $code,
                'order_status' => $ds === OrderDeliveryStatus::Delivered ? OrderStatus::Completed : OrderStatus::Confirmed,
                'delivery_status' => $ds,
            ],
        );

        $d1 = $makeOrder('NB-SUB-SO5DEL', OrderDeliveryStatus::Delivered);
        $d2 = $makeOrder('NB-SUB-SO5FAIL', OrderDeliveryStatus::DeliveryFailed);
        $d3 = $makeOrder('NB-SUB-SO5PROG', OrderDeliveryStatus::PartnerAssigned);

        // Create 5 separate subs so all rows share $today
        $subs = [];
        for ($i = 0; $i < 6; $i++) {
            $u = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+91987652210'.$i, 'Ops '.$i);
            $subs[] = Subscription::query()->create([
                'user_id' => $u['user']->id,
                'customer_name' => 'Ops '.$i,
                'customer_phone' => '+91987652210'.$i,
                'customer_address_id' => $u['address']->id,
                'address_snapshot' => ['recipient_name' => 'Ops '.$i, 'address_line_1' => '12 Main'],
                'members' => 1,
                'delivery_slot_id' => $slot->id,
                'plan_days' => 5,
                'price_amount_paise' => 100000,
                'delivery_charge_amount_paise' => 0,
                'total_amount_paise' => 100000,
                'start_date' => $today->toDateString(),
                'status' => SubscriptionStatus::Active,
                'auto_renew' => false,
                'payment_provider' => 'razorpay',
                'payment_reference' => 'pay_so5i_'.$i,
                'payment_status' => 'paid',
                'paid_at' => $today,
                'local_store_id' => $geo['store']->id,
                'assignment_mode' => 'automatic',
            ]);
        }

        // 0: delivered, 1: delivery failed, 2: in progress, 3: not created (pending), 4: not created (gen failed), 5: skipped vacation (ignored)
        SubscriptionDelivery::query()->create(['subscription_id' => $subs[0]->id, 'delivery_date' => $today->toDateString(), 'status' => SubscriptionDeliveryStatus::Delivered, 'order_id' => $d1->id, 'generation_status' => SubscriptionDeliveryGenerationStatus::Created]);
        SubscriptionDelivery::query()->create(['subscription_id' => $subs[1]->id, 'delivery_date' => $today->toDateString(), 'status' => SubscriptionDeliveryStatus::Scheduled, 'order_id' => $d2->id, 'generation_status' => SubscriptionDeliveryGenerationStatus::Created]);
        SubscriptionDelivery::query()->create(['subscription_id' => $subs[2]->id, 'delivery_date' => $today->toDateString(), 'status' => SubscriptionDeliveryStatus::Scheduled, 'order_id' => $d3->id, 'generation_status' => SubscriptionDeliveryGenerationStatus::Created]);
        SubscriptionDelivery::query()->create(['subscription_id' => $subs[3]->id, 'delivery_date' => $today->toDateString(), 'status' => SubscriptionDeliveryStatus::Scheduled, 'generation_status' => SubscriptionDeliveryGenerationStatus::Pending]);
        SubscriptionDelivery::query()->create(['subscription_id' => $subs[4]->id, 'delivery_date' => $today->toDateString(), 'status' => SubscriptionDeliveryStatus::Scheduled, 'generation_status' => SubscriptionDeliveryGenerationStatus::Failed, 'generation_error' => '[attempt 5/5] Failed']);
        SubscriptionDelivery::query()->create(['subscription_id' => $subs[5]->id, 'delivery_date' => $today->toDateString(), 'status' => SubscriptionDeliveryStatus::SkippedVacation, 'generation_status' => SubscriptionDeliveryGenerationStatus::Pending]);

        $stats = app(SubscriptionOpsService::class)->dayStats($today);
        $this->assertSame(5, $stats['due']);
        $this->assertSame(3, $stats['created']);
        $this->assertSame(2, $stats['not_created']);
        $this->assertSame(1, $stats['generation_failed']);
        $this->assertSame(1, $stats['delivered']);
        $this->assertSame(1, $stats['delivery_failed']);
        $this->assertSame(1, $stats['in_progress']);

        // Strip component renders problem state when counts > 0, and green when all clear
        $problemHtml = Blade::render('<x-subscription-today-strip :stats="$stats" :date="$date" />', ['stats' => $stats, 'date' => $today]);
        $this->assertStringContainsString('data-state="problem"', $problemHtml);
        $this->assertStringContainsString('bg-amber-50', $problemHtml);

        $okStats = ['due' => 3, 'created' => 3, 'not_created' => 0, 'generation_failed' => 0, 'delivered' => 2, 'delivery_failed' => 0, 'in_progress' => 1];
        $okHtml = Blade::render('<x-subscription-today-strip :stats="$stats" :date="$date" />', ['stats' => $okStats, 'date' => $today]);
        $this->assertStringContainsString('data-state="ok"', $okHtml);
        $this->assertStringContainsString('bg-emerald-50', $okHtml);

        // retryDay creates the 2 missing rows (including exhausted failed), audits, is idempotent
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Ops Rider');

        $res = app(SubscriptionOpsService::class)->retryDay($today, $admin);
        $this->assertSame(2, $res['created']);
        $this->assertSame(0, $res['failed']);
        $this->assertTrue(AdminAuditLog::query()->where('action', 'subscription.ops_retry_day')->exists());

        $res2 = app(SubscriptionOpsService::class)->retryDay($today, $admin);
        $this->assertSame(0, $res2['created']);
        $this->assertSame(4, $res2['already_created']); // 4 Scheduled rows already have orders (subs[0] is Delivered)

        // Permission gate: customer gets 403
        $cust['user']->assignRole(CustomerRole::Customer->value);
        try {
            app(SubscriptionOpsService::class)->retryDay($today, $cust['user']);
            $this->fail('Expected 403 for non-staff user');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_run_summary_notification_only_when_something_created_or_failed(): void
    {
        Event::fake([AdminOperationalAlertOccurred::class]);

        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $geo = $this->makeGeoAndStore('SO5N');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876522201', 'Run Customer');
        $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Run Rider');
        $slot = $this->makeSubscriptionSlot('Morning-SO5N');
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();

        $sub = Subscription::query()->create([
            'user_id' => $cust['user']->id,
            'customer_name' => 'Run Customer',
            'customer_phone' => '+919876522201',
            'customer_address_id' => $cust['address']->id,
            'address_snapshot' => ['recipient_name' => 'Run Customer', 'address_line_1' => '12 Main'],
            'members' => 1,
            'delivery_slot_id' => $slot->id,
            'plan_days' => 2,
            'price_amount_paise' => 100000,
            'delivery_charge_amount_paise' => 0,
            'total_amount_paise' => 100000,
            'start_date' => $today->toDateString(),
            'status' => SubscriptionStatus::Active,
            'auto_renew' => false,
            'payment_provider' => 'razorpay',
            'payment_reference' => 'pay_so5n_'.uniqid(),
            'payment_status' => 'paid',
            'paid_at' => $today,
            'local_store_id' => $geo['store']->id,
            'assignment_mode' => 'automatic',
        ]);
        SubscriptionDelivery::query()->create([
            'subscription_id' => $sub->id,
            'delivery_date' => $today->toDateString(),
            'status' => SubscriptionDeliveryStatus::Scheduled,
            'generation_status' => SubscriptionDeliveryGenerationStatus::Pending,
        ]);

        // Dashboard shows alert before orders are created
        Livewire::actingAs($admin)
            ->test(Dashboard::class)
            ->assertSee('dashboard-sub-orders-missing-alert', false);

        // Run creates 1 order -> dispatches SubscriptionOrdersRunSummary once
        $service = app(SubscriptionDailyOrderService::class);
        $r1 = $service->generateDueOrders(null, $admin, null, $today->setTime(10, 5));
        $this->assertSame(1, $r1['created']);
        Event::assertDispatched(AdminOperationalAlertOccurred::class, fn ($e): bool => $e->type === AdminNotificationType::SubscriptionOrdersRunSummary);

        // Dashboard alert auto-clears now that today has no uncreated rows
        Livewire::actingAs($admin)
            ->test(Dashboard::class)
            ->assertDontSee('dashboard-sub-orders-missing-alert', false);

        // Second run creates 0 / fails 0 -> no summary notification dispatched
        Event::fake([AdminOperationalAlertOccurred::class]);
        $r2 = $service->generateDueOrders(null, $admin, null, $today->setTime(11, 5));
        $this->assertSame(0, $r2['created']);
        Event::assertNotDispatched(AdminOperationalAlertOccurred::class, fn ($e): bool => $e->type === AdminNotificationType::SubscriptionOrdersRunSummary);
    }
}
