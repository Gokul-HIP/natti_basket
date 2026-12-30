<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\DeliverySlot;
use App\Enums\SubscriptionDeliveryStatus;
use App\Enums\SubscriptionStatus;
use App\Livewire\Admin\Subscriptions\Index as SubscriptionsIndex;
use App\Livewire\Admin\Subscriptions\Settings as SubscriptionSettingsPage;
use App\Livewire\Admin\Subscriptions\Show as SubscriptionsShow;
use App\Models\AdminAuditLog;
use App\Models\Area;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\LocalStore;
use App\Models\ServiceArea;
use App\Models\Subscription;
use App\Models\SubscriptionDelivery;
use App\Models\SubscriptionPriceTier;
use App\Models\SubscriptionSlot;
use App\Models\User;
use App\Services\SubscriptionSettings;
use App\Services\SubscriptionStoreAssignmentService;
use App\Support\Time12h;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class SubscriptionAdminS3Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function makeAdmin(string $role = AdminRole::Admin->value): User
    {
        $admin = User::factory()->create();
        $admin->assignRole($role);

        return $admin;
    }

    private function makeStoreAndArea(string $code, string $name, string $pincode): array
    {
        $city = City::query()->firstOrCreate(['name' => 'Bengaluru'], ['is_active' => true]);
        $area = Area::query()->firstOrCreate(['city_id' => $city->id, 'name' => 'Area-'.$pincode], ['is_active' => true]);
        $sa = ServiceArea::query()->firstOrCreate(['area_id' => $area->id, 'pincode' => $pincode], ['delivery_charge_paise' => 0, 'is_active' => true]);
        $store = LocalStore::query()->create([
            'store_code' => $code,
            'name' => $name,
            'contact_person' => 'Lead',
            'mobile_number' => '9876500'.substr(str_pad($code, 3, '0', STR_PAD_LEFT), -3),
            'email' => strtolower($code).'@naati.test',
            'address' => 'Test St',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'is_active' => true,
        ]);
        $store->serviceAreas()->attach($sa->id);

        return [$store, $sa];
    }

    private function makeAddressFor(ServiceArea $sa): CustomerAddress
    {
        $user = User::factory()->create();
        $profile = CustomerProfile::query()->create([
            'user_id' => $user->id,
            'customer_code' => 'CUST-S3-'.$user->id,
        ]);

        return CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'service_area_id' => $sa->id,
            'label' => 'Home',
            'recipient_name' => $user->name,
            'recipient_mobile' => '+919876543210',
            'address_line_1' => '1st Main',
            'city' => 'Bengaluru',
            'pincode' => $sa->pincode,
            'is_default' => true,
            'is_active' => true,
        ]);
    }

    public function test_time_12h_round_trip_and_edge_cases(): void
    {
        $this->assertSame('1:05 PM', Time12h::format('13:05'));
        $this->assertSame('12:00 AM', Time12h::format('00:00'));
        $this->assertSame('12:00 PM', Time12h::format('12:00'));
        $this->assertSame('7:00 AM', Time12h::format('07:00'));
        $this->assertSame('', Time12h::format(''));
        $this->assertSame('', Time12h::format(null));

        $this->assertSame('13:05', Time12h::fromParts(1, '05', 'PM'));
        $this->assertSame('00:00', Time12h::fromParts(12, '00', 'AM'));
        $this->assertSame('12:00', Time12h::fromParts(12, '00', 'PM'));
        $this->assertSame('', Time12h::fromParts('', '', 'AM'));
    }

    public function test_availability_checklist_reports_each_reason(): void
    {
        // All 3 issues when empty & disabled
        $codes = collect(SubscriptionSettings::availabilityIssues())->pluck('code')->all();
        $this->assertContains('feature_disabled', $codes);
        $this->assertContains('missing_tier_1', $codes);
        $this->assertContains('no_slot_mapped', $codes);

        $admin = $this->makeAdmin();
        app(SubscriptionSettings::class)->update($admin, ['enabled' => true]);
        SubscriptionPriceTier::query()->create(['members' => 1, 'price_paise' => 100000, 'is_active' => true]);
        SubscriptionSlot::query()->create([
            'name' => 'Morning',
            'order_slot' => DeliverySlot::Morning->value,
            'starts_at' => '06:00',
            'ends_at' => '08:00',
            'is_active' => false,
        ]);

        $codes2 = collect(SubscriptionSettings::availabilityIssues())->pluck('code')->all();
        $this->assertSame(['no_active_mapped_slot'], $codes2);

        SubscriptionSlot::query()->first()->update(['is_active' => true]);
        $this->assertSame([], SubscriptionSettings::availabilityIssues());
        $this->assertTrue(SubscriptionSettings::isAvailableForCustomers());
    }

    public function test_slot_validation_rejects_end_before_start_and_active_unmapped(): void
    {
        $admin = $this->makeAdmin();

        Livewire::actingAs($admin)
            ->test(SubscriptionSettingsPage::class)
            ->set('slotName', 'Broken Window')
            ->set('slotOrderSlot', DeliverySlot::Morning->value)
            ->set('slotStartsAt', '13:00')
            ->set('slotEndsAt', '09:00')
            ->set('slotIsActive', true)
            ->call('saveSlot')
            ->assertHasErrors(['slotEndsAt']);

        Livewire::actingAs($admin)
            ->test(SubscriptionSettingsPage::class)
            ->set('slotName', 'Unmapped Active')
            ->set('slotOrderSlot', '')
            ->set('slotStartsAt', '07:00')
            ->set('slotEndsAt', '09:00')
            ->set('slotIsActive', true)
            ->call('saveSlot')
            ->assertHasErrors(['slotOrderSlot']);
    }

    public function test_auto_assign_picks_covering_store_tiebreaks_and_handles_none(): void
    {
        Notification::fake();
        [$storeA, $sa] = $this->makeStoreAndArea('ST01', 'Store A', '560038');
        $storeB = LocalStore::query()->create([
            'store_code' => 'ST02',
            'name' => 'Store B',
            'contact_person' => 'Lead B',
            'mobile_number' => '9876500002',
            'email' => 'st02@naati.test',
            'address' => 'Test St B',
            'city_id' => $storeA->city_id,
            'area_id' => $storeA->area_id,
            'is_active' => true,
        ]);
        $storeB->serviceAreas()->attach($sa->id);

        // Give Store A one active subscription so Store B wins tie-break (lowest active count)
        Subscription::factory()->active()->create(['local_store_id' => $storeA->id]);

        $addrCovered = $this->makeAddressFor($sa);
        $sub1 = Subscription::factory()->active()->create(['customer_address_id' => $addrCovered->id, 'local_store_id' => null]);
        SubscriptionDelivery::factory()->create(['subscription_id' => $sub1->id, 'delivery_date' => '2027-01-01']);

        $assigner = app(SubscriptionStoreAssignmentService::class);
        $picked = $assigner->autoAssign($sub1);

        $this->assertSame($storeB->id, $picked->id);
        $this->assertSame($storeB->id, $sub1->fresh()->local_store_id);
        $this->assertSame('auto', $sub1->fresh()->assignment_mode);
        $this->assertSame($storeB->id, $sub1->deliveries()->first()->local_store_id);

        // Uncovered area stays unassigned
        $city = City::query()->first();
        $area2 = Area::query()->create(['city_id' => $city->id, 'name' => 'Far Area', 'is_active' => true]);
        $saUncovered = ServiceArea::query()->create(['area_id' => $area2->id, 'pincode' => '560888', 'delivery_charge_paise' => 0, 'is_active' => true]);
        $addrUncovered = $this->makeAddressFor($saUncovered);
        $sub2 = Subscription::factory()->active()->create(['customer_address_id' => $addrUncovered->id, 'local_store_id' => null]);

        $none = $assigner->autoAssign($sub2);
        $this->assertNull($none);
        $this->assertNull($sub2->fresh()->local_store_id);
    }

    public function test_manual_reassign_updates_only_future_scheduled_rows_and_audits(): void
    {
        $admin = $this->makeAdmin();
        [$storeA, $sa] = $this->makeStoreAndArea('ST10', 'Store 10', '560010');
        [$storeB] = $this->makeStoreAndArea('ST20', 'Store 20', '560020');
        $storeB->serviceAreas()->attach($sa->id);

        $addr = $this->makeAddressFor($sa);
        $sub = Subscription::factory()->active()->create([
            'customer_address_id' => $addr->id,
            'local_store_id' => $storeA->id,
            'assignment_mode' => 'auto',
        ]);

        $delivered = SubscriptionDelivery::factory()->delivered()->create([
            'subscription_id' => $sub->id,
            'delivery_date' => '2027-01-01',
            'local_store_id' => $storeA->id,
        ]);
        $scheduled = SubscriptionDelivery::factory()->create([
            'subscription_id' => $sub->id,
            'delivery_date' => '2027-01-02',
            'status' => SubscriptionDeliveryStatus::Scheduled,
            'local_store_id' => $storeA->id,
        ]);

        Livewire::actingAs($admin)
            ->test(SubscriptionsShow::class, ['subscription' => $sub])
            ->set('selectedStoreId', (string) $storeB->id)
            ->call('reassignStore')
            ->assertHasNoErrors();

        $this->assertSame($storeB->id, $sub->fresh()->local_store_id);
        $this->assertSame('manual', $sub->fresh()->assignment_mode);
        $this->assertSame($storeA->id, $delivered->fresh()->local_store_id);
        $this->assertSame($storeB->id, $scheduled->fresh()->local_store_id);
        $this->assertTrue(AdminAuditLog::query()->where('action', 'subscription.store_reassigned')->where('target_label', "subscription:{$sub->id}")->exists());
    }

    public function test_index_permissions_redirect_filters_detail_csv_and_query_count(): void
    {
        $unauthorized = $this->makeAdmin(AdminRole::PackingStaff->value);
        $this->actingAs($unauthorized)->get(route('admin.subscriptions.index'))->assertForbidden();

        $admin = $this->makeAdmin();
        $this->actingAs($admin)
            ->get(route('admin.subscriptions.settings'))
            ->assertRedirect(route('admin.subscriptions.index', ['settings' => 1]));

        $slot = SubscriptionSlot::query()->create([
            'name' => 'Morning',
            'order_slot' => DeliverySlot::Morning->value,
            'starts_at' => '06:00',
            'ends_at' => '08:00',
            'is_active' => true,
        ]);
        [$store, $sa] = $this->makeStoreAndArea('ST30', 'Store 30', '560030');
        $addr = $this->makeAddressFor($sa);

        $sub1 = Subscription::factory()->active()->create([
            'customer_name' => 'Kavya Rao',
            'customer_phone' => '+919900001111',
            'delivery_slot_id' => $slot->id,
            'local_store_id' => $store->id,
            'customer_address_id' => $addr->id,
        ]);

        // Warm up once so request-level permission/settings caches are populated
        Livewire::actingAs($admin)->test(SubscriptionsIndex::class)->assertOk();

        // Measure query count with 1 row
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::actingAs($admin)->test(SubscriptionsIndex::class)->assertOk();
        $count1 = count(DB::getQueryLog());
        DB::disableQueryLog();

        // Add 24 more subscriptions (total 25)
        Subscription::factory()->active()->count(24)->create([
            'delivery_slot_id' => $slot->id,
            'local_store_id' => $store->id,
            'customer_address_id' => $addr->id,
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::actingAs($admin)->test(SubscriptionsIndex::class)->assertOk();
        $count25 = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($count1, $count25, 'Index page query count must stay constant (no N+1).');

        // Search filter
        Livewire::actingAs($admin)
            ->test(SubscriptionsIndex::class)
            ->set('search', 'Kavya')
            ->assertSee('Kavya Rao');

        // CSV export
        $response = Livewire::actingAs($admin)
            ->test(SubscriptionsIndex::class)
            ->set('search', 'Kavya')
            ->call('exportCsv');
        $response->assertFileDownloaded();

        // Detail page
        $this->actingAs($admin)
            ->get(route('admin.subscriptions.show', $sub1->id))
            ->assertOk()
            ->assertSee('Kavya Rao')
            ->assertSee('Delivery Schedule');

        // Drawer markup & time-12h single row wrapper
        $this->actingAs($admin)
            ->get(route('admin.subscriptions.index', ['settings' => 1]))
            ->assertOk()
            ->assertSee('data-testid="subscription-settings-drawer"', false)
            ->assertSee('data-testid="subscription-settings-backdrop"', false)
            ->assertSee('data-testid="subscription-settings-close"', false)
            ->assertSee('class="time-12h-row"', false);
    }
}
