<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\SubscriptionDeliveryGenerationStatus;
use App\Enums\SubscriptionDeliveryStatus;
use App\Enums\SubscriptionStatus;
use App\Livewire\Admin\Subscriptions\Show as SubscriptionShow;
use App\Models\Subscription;
use App\Models\User;
use App\Services\SubscriptionDailyOrderService;
use App\Services\SubscriptionScheduleService;
use App\Services\SubscriptionSettings;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Support\CreatesSubscriptionFixtures;
use Tests\TestCase;

class SubscriptionScheduleTableSo3Test extends TestCase
{
    use CreatesSubscriptionFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_order_link_permissions_creation_times_states_and_highlights(): void
    {
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        app(SubscriptionSettings::class)->update($admin, ['notice_cutoff_time' => '13:00']);

        $geo = $this->makeGeoAndStore('SO3A');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876544001', 'Table Customer');
        $slot = $this->makeSubscriptionSlot('Morning-SO3');

        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        $sub = Subscription::query()->create([
            'user_id' => $cust['user']->id,
            'customer_name' => $cust['user']->name,
            'customer_phone' => '+919876544001',
            'customer_address_id' => $cust['address']->id,
            'address_snapshot' => ['recipient_name' => 'Table Customer', 'address_line_1' => '12 Main'],
            'members' => 2,
            'delivery_slot_id' => $slot->id,
            'plan_days' => 6,
            'price_amount_paise' => 100000,
            'delivery_charge_amount_paise' => 0,
            'total_amount_paise' => 100000,
            'start_date' => $today->toDateString(),
            'status' => SubscriptionStatus::Active,
            'live_user_id' => $cust['user']->id,
            'auto_renew' => false,
            'payment_provider' => 'razorpay',
            'payment_reference' => 'pay_so3_'.uniqid(),
            'payment_status' => 'paid',
            'paid_at' => $today,
            'local_store_id' => $geo['store']->id,
            'assignment_mode' => 'automatic',
        ]);

        app(SubscriptionScheduleService::class)->generate($sub);
        $rows = $sub->deliveries()->orderBy('delivery_date')->get();

        // Row 0 (today): linked order
        $order = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-SUB-SO3001',
            'order_status' => OrderStatus::Confirmed,
            'delivery_status' => OrderDeliveryStatus::StoreAssigned,
        ]);
        $rows[0]->update([
            'order_id' => $order->id,
            'generation_status' => SubscriptionDeliveryGenerationStatus::Created,
        ]);

        // Row 2: skipped_vacation
        $rows[2]->update(['status' => SubscriptionDeliveryStatus::SkippedVacation, 'seq' => null]);

        // Row 3: failed generation
        $rows[3]->update([
            'generation_status' => SubscriptionDeliveryGenerationStatus::Failed,
            'generation_error' => 'No store assigned.',
        ]);

        $expectedFuture = app(SubscriptionDailyOrderService::class)
            ->expectedCreationAt($rows[4])
            ->format('j M Y, g:i A');

        // Viewer WITH orders.view sees link + Created text + Will be created + Skipped + Failed + Today/Tomorrow tints
        Livewire::actingAs($admin)
            ->test(SubscriptionShow::class, ['subscription' => $sub])
            ->assertSee(route('admin.orders.show', $order), false)
            ->assertSee('NB-SUB-SO3001')
            ->assertSee('Created '.$order->created_at->setTimezone('Asia/Kolkata')->format('j M Y, g:i A'))
            ->assertSee('Will be created '.$expectedFuture)
            ->assertSee('Skipped (vacation)')
            ->assertSee('Failed, will retry')
            ->assertSee('No store assigned.')
            ->assertSee('bg-amber-50', false)
            ->assertSee('Today')
            ->assertSee('bg-emerald-50', false)
            ->assertSee('Tomorrow');

        // Changing notice_cutoff_time updates the displayed "Will be created" time automatically
        app(SubscriptionSettings::class)->update($admin, ['notice_cutoff_time' => '16:10']);
        $updatedExpected = app(SubscriptionDailyOrderService::class)
            ->expectedCreationAt($rows[4])
            ->format('j M Y, g:i A');
        $this->assertNotSame($expectedFuture, $updatedExpected);
        $this->assertStringContainsString('5:05 PM', $updatedExpected);

        Livewire::actingAs($admin)
            ->test(SubscriptionShow::class, ['subscription' => $sub])
            ->assertSee('Will be created '.$updatedExpected);

        // Viewer WITH subscriptions.manage but WITHOUT orders.view sees plain text (no link)
        $subOnlyUser = User::factory()->create();
        Permission::findOrCreate('subscriptions.manage', 'web');
        $subOnlyUser->givePermissionTo('subscriptions.manage');

        Livewire::actingAs($subOnlyUser)
            ->test(SubscriptionShow::class, ['subscription' => $sub])
            ->assertSee('NB-SUB-SO3001')
            ->assertDontSee(route('admin.orders.show', $order), false);
    }

    public function test_query_count_is_constant_regardless_of_delivery_row_count(): void
    {
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $geo = $this->makeGeoAndStore('SO3Q');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876544002', 'Query Customer');
        $slot = $this->makeSubscriptionSlot('Morning-SO3Q');
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();

        $makeSub = function (int $days) use ($cust, $slot, $geo, $today): Subscription {
            $sub = Subscription::query()->create([
                'user_id' => $cust['user']->id,
                'customer_name' => $cust['user']->name,
                'customer_phone' => '+919876544002',
                'customer_address_id' => $cust['address']->id,
                'address_snapshot' => ['recipient_name' => 'Query Customer', 'address_line_1' => '12 Main'],
                'members' => 1,
                'delivery_slot_id' => $slot->id,
                'plan_days' => $days,
                'price_amount_paise' => 100000,
                'delivery_charge_amount_paise' => 0,
                'total_amount_paise' => 100000,
                'start_date' => $today->toDateString(),
                'status' => SubscriptionStatus::Active,
                'auto_renew' => false,
                'payment_provider' => 'razorpay',
                'payment_reference' => 'pay_so3q_'.uniqid(),
                'payment_status' => 'paid',
                'paid_at' => $today,
                'local_store_id' => $geo['store']->id,
                'assignment_mode' => 'automatic',
            ]);
            app(SubscriptionScheduleService::class)->generate($sub);

            return $sub;
        };

        $smallSub = $makeSub(2);
        $largeSub = $makeSub(15);

        // Warm caches once before counting
        Livewire::actingAs($admin)->test(SubscriptionShow::class, ['subscription' => $smallSub]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::actingAs($admin)->test(SubscriptionShow::class, ['subscription' => $smallSub]);
        $smallCount = count(DB::getQueryLog());

        DB::flushQueryLog();
        Livewire::actingAs($admin)->test(SubscriptionShow::class, ['subscription' => $largeSub]);
        $largeCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($smallCount, $largeCount);
    }

    public function test_expected_creation_at_advances_past_cutoff_to_next_hourly_run(): void
    {
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        app(SubscriptionSettings::class)->update($admin, ['notice_cutoff_time' => '14:00']);

        $service = app(SubscriptionDailyOrderService::class);
        $tomorrowRow = \App\Models\SubscriptionDelivery::factory()->make([
            'delivery_date' => '2027-01-03',
        ]);
        $futureRow = \App\Models\SubscriptionDelivery::factory()->make([
            'delivery_date' => '2027-01-10',
        ]);

        // (a) Activated at 4:42 PM on 2 Jan after 2:00 PM cutoff -> next :05 run (5:05 PM)
        $afterCutoff = CarbonImmutable::parse('2027-01-02 16:42:00', 'Asia/Kolkata');
        $this->assertSame('2 Jan 2027, 5:05 PM', $service->expectedCreationAt($tomorrowRow, $afterCutoff)->format('j M Y, g:i A'));

        // (b) Before cutoff (10:00 AM on 2 Jan) -> cutoff-based time (2:05 PM)
        $beforeCutoff = CarbonImmutable::parse('2027-01-02 10:00:00', 'Asia/Kolkata');
        $this->assertSame('2 Jan 2027, 2:05 PM', $service->expectedCreationAt($tomorrowRow, $beforeCutoff)->format('j M Y, g:i A'));

        // (c) Exactly at :05 (4:05 PM on 2 Jan) -> next hour's :05 (5:05 PM)
        $exact05 = CarbonImmutable::parse('2027-01-02 16:05:00', 'Asia/Kolkata');
        $this->assertSame('2 Jan 2027, 5:05 PM', $service->expectedCreationAt($tomorrowRow, $exact05)->format('j M Y, g:i A'));

        // (d) Changing notice cutoff still moves future rows
        app(SubscriptionSettings::class)->update($admin, ['notice_cutoff_time' => '18:00']);
        $this->assertSame('9 Jan 2027, 6:05 PM', $service->expectedCreationAt($futureRow, $afterCutoff)->format('j M Y, g:i A'));
    }
}
