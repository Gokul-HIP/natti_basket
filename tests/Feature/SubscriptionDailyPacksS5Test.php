<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\DeliverySlot;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\SubscriptionDeliveryStatus;
use App\Enums\SubscriptionPackResultStatus;
use App\Enums\SubscriptionPackStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Subscriptions\PacksIndex;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\Product;
use App\Models\ServiceArea;
use App\Models\Subscription;
use App\Models\SubscriptionPack;
use App\Models\SubscriptionPackItem;
use App\Models\SubscriptionPause;
use App\Models\SubscriptionSlot;
use App\Models\User;
use App\Services\CustomerPortalService;
use App\Services\SubscriptionPackOrderService;
use App\Services\SubscriptionScheduleService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class SubscriptionDailyPacksS5Test extends TestCase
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

    private function makeFixture(): array
    {
        $city = City::query()->firstOrCreate(['name' => 'Bengaluru'], ['is_active' => true]);
        $area = Area::query()->firstOrCreate(['city_id' => $city->id, 'name' => 'Indiranagar'], ['is_active' => true]);
        $sa = ServiceArea::query()->firstOrCreate(['area_id' => $area->id, 'pincode' => '560038'], ['delivery_charge_paise' => 0, 'is_active' => true]);
        $store = LocalStore::query()->create([
            'store_code' => 'PK01',
            'name' => 'Pack Hub',
            'contact_person' => 'Lead',
            'mobile_number' => '9876500111',
            'email' => 'pk01@naati.test',
            'address' => 'Hub Rd',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'is_active' => true,
        ]);
        $store->serviceAreas()->attach($sa->id);

        $slot = SubscriptionSlot::query()->create([
            'name' => 'Morning',
            'order_slot' => DeliverySlot::Morning->value,
            'starts_at' => '06:00',
            'ends_at' => '08:00',
            'is_active' => true,
        ]);

        $cat = Category::query()->create(['slug' => 'veg-pk', 'name' => 'Veg', 'is_active' => true]);
        $product = Product::query()->create([
            'category_id' => $cat->id,
            'name' => 'Tomato',
            'slug' => 'tomato-pk',
            'sku' => 'PK-TOM-1',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 4000,
            'actual_price_paise' => 5000,
            'is_active' => true,
        ]);

        \App\Models\StoreInventory::query()->create([
            'local_store_id' => $store->id,
            'product_id' => $product->id,
            'quantity_on_hand' => '50.000',
            'reserved_quantity' => '0.000',
            'is_active' => true,
        ]);

        return [$store, $sa, $slot, $product];
    }

    private function makeSubscriber(LocalStore $store, ServiceArea $sa, SubscriptionSlot $slot, int $members, string $startDate, ?bool $assignStore = true): Subscription
    {
        $user = User::factory()->create();
        $profile = CustomerProfile::query()->create(['user_id' => $user->id, 'customer_code' => 'CPK-'.$user->id]);
        $addr = CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'service_area_id' => $sa->id,
            'label' => 'Home',
            'recipient_name' => $user->name,
            'recipient_mobile' => '+919876543210',
            'address_line_1' => '1st Main',
            'city' => 'Bengaluru',
            'pincode' => $sa->pincode,
        ]);

        $sub = Subscription::factory()->active()->create([
            'user_id' => $user->id,
            'customer_address_id' => $addr->id,
            'delivery_slot_id' => $slot->id,
            'local_store_id' => $assignStore ? $store->id : null,
            'members' => $members,
            'plan_days' => 2,
            'start_date' => $startDate,
        ]);

        app(SubscriptionScheduleService::class)->generate($sub);

        return $sub;
    }

    public function test_pack_generation_multiplies_qty_skips_vacation_and_is_idempotent(): void
    {
        Notification::fake();
        [$store, $sa, $slot, $product] = $this->makeFixture();
        $tomorrow = CarbonImmutable::now('Asia/Kolkata')->addDay()->toDateString();

        $dueSub = $this->makeSubscriber($store, $sa, $slot, 3, $tomorrow);
        $pausedSub = $this->makeSubscriber($store, $sa, $slot, 2, $tomorrow);
        SubscriptionPause::query()->create([
            'subscription_id' => $pausedSub->id,
            'from_date' => $tomorrow,
            'to_date' => $tomorrow,
            'days' => 1,
            'status' => \App\Enums\SubscriptionPauseStatus::Scheduled,
            'requested_by' => 'customer',
        ]);

        $pack = SubscriptionPack::query()->create([
            'delivery_date' => $tomorrow,
            'active_delivery_date' => $tomorrow,
            'name' => 'Daily pack test',
            'status' => SubscriptionPackStatus::Published,
        ]);
        SubscriptionPackItem::query()->create([
            'pack_id' => $pack->id,
            'product_id' => $product->id,
            'name_snapshot' => 'Tomato',
            'unit_snapshot' => 'kg',
            'quantity_per_person' => '0.5',
            'sort_order' => 0,
        ]);

        $service = app(SubscriptionPackOrderService::class);
        $admin = $this->makeAdmin();
        $res1 = $service->generateOrders($pack, $admin);
        $debug1 = $pack->results()->get()->map(fn ($r) => $r->status->value.':'.($r->reason ?? 'ok'))->implode(', ');
        $this->assertSame(1, $res1['created'], "Expected 1 created, got {$res1['created']}. Results: {$debug1}");
        $this->assertSame(1, $res1['skipped'], "Expected 1 skipped, got {$res1['skipped']}. Results: {$debug1}");

        $order = Order::query()->where('subscription_pack_id', $pack->id)->firstOrFail();
        $this->assertTrue($order->is_subscription);
        $this->assertSame('subscription', $order->source_channel);
        $this->assertSame(0, $order->payable_amount_paise);
        $this->assertSame(1.5, (float) $order->items()->first()->quantity);

        // Idempotent second run creates 0 new orders
        $res2 = $service->generateOrders($pack);
        $this->assertSame(0, $res2['created']);
        $this->assertSame(1, $res2['already_created']);

        // Late subscriber picked up on next run
        $lateSub = $this->makeSubscriber($store, $sa, $slot, 1, $tomorrow);
        $res3 = $service->generateOrders($pack);
        $this->assertSame(1, $res3['created']);
        $this->assertSame(2, Order::query()->where('subscription_pack_id', $pack->id)->count());
    }

    public function test_delivered_listener_increments_and_completes_subscription(): void
    {
        Notification::fake();
        [$store, $sa, $slot, $product] = $this->makeFixture();
        $today = CarbonImmutable::now('Asia/Kolkata')->toDateString();
        $sub = $this->makeSubscriber($store, $sa, $slot, 1, $today);
        $sub->update(['plan_days' => 1]);

        $pack = SubscriptionPack::query()->create([
            'delivery_date' => $today,
            'active_delivery_date' => $today,
            'name' => 'Single day pack',
            'status' => SubscriptionPackStatus::Published,
        ]);
        SubscriptionPackItem::query()->create([
            'pack_id' => $pack->id,
            'product_id' => $product->id,
            'name_snapshot' => 'Tomato',
            'unit_snapshot' => 'kg',
            'quantity_per_person' => '0.5',
            'sort_order' => 0,
        ]);

        $service = app(SubscriptionPackOrderService::class);
        $admin = $this->makeAdmin();
        $res = $service->generateOrders($pack, $admin);
        $debug = $pack->results()->get()->map(fn ($r) => $r->status->value.':'.($r->reason ?? 'ok'))->implode(', ');
        $this->assertSame(1, $res['created'], "Expected 1 created, got {$res['created']}. Results: {$debug}");

        $order = Order::query()->where('subscription_pack_id', $pack->id)->firstOrFail();
        $service->markDeliveryCompletedForOrder($order);
        $this->assertSame(SubscriptionStatus::Completed, $sub->fresh()->status);
        $this->assertSame(1, $sub->deliveries()->where('status', SubscriptionDeliveryStatus::Delivered->value)->count());

        // Excluded from customer spend stats
        $stats = app(CustomerPortalService::class)->profileSummaryStats($order->customerProfile);
        $this->assertSame(0, $stats['local_farm_spent_paise']);
    }

    public function test_packs_index_permissions_and_constant_query_count(): void
    {
        $unauthorized = $this->makeAdmin();
        $unauthorized->syncRoles([AdminRole::PackingStaff->value]);
        $this->actingAs($unauthorized)->get(route('admin.subscriptions.packs.index'))->assertForbidden();

        $admin = $this->makeAdmin();
        $date = CarbonImmutable::now('Asia/Kolkata')->addDays(2);
        SubscriptionPack::query()->create([
            'delivery_date' => $date->toDateString(),
            'active_delivery_date' => $date->toDateString(),
            'name' => 'Pack 1',
            'status' => SubscriptionPackStatus::Draft,
        ]);

        // Warm up caches
        Livewire::actingAs($admin)->test(PacksIndex::class)->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::actingAs($admin)->test(PacksIndex::class)->assertOk();
        $q1 = count(DB::getQueryLog());
        DB::disableQueryLog();

        for ($i = 3; $i <= 12; $i++) {
            $d = CarbonImmutable::now('Asia/Kolkata')->addDays($i)->toDateString();
            SubscriptionPack::query()->create([
                'delivery_date' => $d,
                'active_delivery_date' => $d,
                'name' => "Pack {$i}",
                'status' => SubscriptionPackStatus::Draft,
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::actingAs($admin)->test(PacksIndex::class)->assertOk();
        $q11 = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($q1, $q11, 'Packs index query count must stay constant (no N+1).');
    }
}
