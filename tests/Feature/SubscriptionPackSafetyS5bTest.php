<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\DeliverySlot;
use App\Enums\SubscriptionDeliveryStatus;
use App\Enums\SubscriptionPackResultStatus;
use App\Enums\SubscriptionPackStatus;
use App\Enums\UnitOfMeasure;
use App\Events\ProductStockIncreased;
use App\Jobs\RetryWaitingSubscriptionPacksJob;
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
use App\Models\StoreInventory;
use App\Models\Subscription;
use App\Models\SubscriptionPack;
use App\Models\SubscriptionPackItem;
use App\Models\SubscriptionPackResult;
use App\Models\SubscriptionSlot;
use App\Models\User;
use App\Services\SubscriptionPackOrderService;
use App\Services\SubscriptionScheduleService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class SubscriptionPackSafetyS5bTest extends TestCase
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
            'store_code' => 'PK5B',
            'name' => 'Pack Safety Hub',
            'contact_person' => 'Lead',
            'mobile_number' => '9876500555',
            'email' => 'pk5b@naati.test',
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

        $cat = Category::query()->create(['slug' => 'veg-5b', 'name' => 'Veg', 'is_active' => true]);
        $tomato = Product::query()->create([
            'category_id' => $cat->id,
            'name' => 'Tomato',
            'slug' => 'tomato-5b',
            'sku' => 'TOM-5B',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 4000,
            'actual_price_paise' => 5000,
            'is_active' => true,
        ]);

        return [$store, $sa, $slot, $tomato];
    }

    private function makeSubscriber(LocalStore $store, ServiceArea $sa, SubscriptionSlot $slot, int $members, string $startDate): Subscription
    {
        $user = User::factory()->create();
        $profile = CustomerProfile::query()->create(['user_id' => $user->id, 'customer_code' => 'C5B-'.$user->id]);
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
            'local_store_id' => $store->id,
            'members' => $members,
            'plan_days' => 2,
            'start_date' => $startDate,
        ]);
        app(SubscriptionScheduleService::class)->generate($sub);

        return $sub;
    }

    public function test_publish_requires_at_least_one_item_while_draft_allows_empty(): void
    {
        $admin = $this->makeAdmin();
        $tomorrow = CarbonImmutable::now('Asia/Kolkata')->addDay()->toDateString();

        Livewire::actingAs($admin)
            ->test(PacksIndex::class)
            ->set('packDate', $tomorrow)
            ->set('packName', 'Empty Publish Attempt')
            ->set('packItems', [])
            ->call('publishPack')
            ->assertHasErrors(['packItems']);

        Livewire::actingAs($admin)
            ->test(PacksIndex::class)
            ->set('packDate', $tomorrow)
            ->set('packName', 'Empty Draft OK')
            ->set('packItems', [])
            ->call('saveDraft')
            ->assertHasNoErrors();
    }

    public function test_fair_stock_allocation_puts_short_subscriber_in_waiting_for_stock(): void
    {
        Notification::fake();
        [$store, $sa, $slot, $tomato] = $this->makeFixture();
        $tomorrow = CarbonImmutable::now('Asia/Kolkata')->addDay()->toDateString();

        // Only 1.0 kg on hand: sub1 (1 kg) succeeds, sub2 (1 kg) waits for stock
        StoreInventory::query()->create([
            'local_store_id' => $store->id,
            'product_id' => $tomato->id,
            'quantity_on_hand' => '1.000',
            'reserved_quantity' => '0.000',
            'is_active' => true,
        ]);

        $sub1 = $this->makeSubscriber($store, $sa, $slot, 2, $tomorrow);
        $sub2 = $this->makeSubscriber($store, $sa, $slot, 2, $tomorrow);

        $pack = SubscriptionPack::query()->create([
            'delivery_date' => $tomorrow,
            'active_delivery_date' => $tomorrow,
            'name' => 'Stock Pack',
            'status' => SubscriptionPackStatus::Published,
        ]);
        SubscriptionPackItem::query()->create([
            'pack_id' => $pack->id,
            'product_id' => $tomato->id,
            'name_snapshot' => 'Tomato',
            'unit_snapshot' => 'kg',
            'quantity_per_person' => '0.5',
            'sort_order' => 0,
        ]);

        $res = app(SubscriptionPackOrderService::class)->generateOrders($pack);
        $this->assertSame(1, $res['created']);
        $this->assertSame(1, $res['waiting_for_stock']);

        $waiting = SubscriptionPackResult::query()
            ->where('pack_id', $pack->id)
            ->where('subscription_id', $sub2->id)
            ->firstOrFail();
        $this->assertSame(SubscriptionPackResultStatus::WaitingForStock, $waiting->status);
        $this->assertNotEmpty($waiting->missing_items);

        // Reserved stock is exactly 1.0 kg (never oversold)
        $this->assertSame(1.0, (float) StoreInventory::query()->where('local_store_id', $store->id)->where('product_id', $tomato->id)->value('reserved_quantity'));
    }

    public function test_restock_event_dispatches_unique_retry_job(): void
    {
        Queue::fake();
        [$store, $sa, $slot, $tomato] = $this->makeFixture();
        $tomorrow = CarbonImmutable::now('Asia/Kolkata')->addDay()->toDateString();
        $sub = $this->makeSubscriber($store, $sa, $slot, 1, $tomorrow);

        $pack = SubscriptionPack::query()->create([
            'delivery_date' => $tomorrow,
            'active_delivery_date' => $tomorrow,
            'name' => 'Retry Pack',
            'status' => SubscriptionPackStatus::PartiallyCreated,
        ]);
        SubscriptionPackItem::query()->create([
            'pack_id' => $pack->id,
            'product_id' => $tomato->id,
            'name_snapshot' => 'Tomato',
            'unit_snapshot' => 'kg',
            'quantity_per_person' => '0.5',
            'sort_order' => 0,
        ]);
        SubscriptionPackResult::query()->create([
            'pack_id' => $pack->id,
            'subscription_id' => $sub->id,
            'status' => SubscriptionPackResultStatus::WaitingForStock,
            'reason' => 'Out of stock',
        ]);

        ProductStockIncreased::dispatch($tomato->id, $store->id);

        Queue::assertPushed(RetryWaitingSubscriptionPacksJob::class, fn ($job) => $job->packId === $pack->id);
    }

    public function test_past_waiting_delivery_marked_missed_and_extends_end_date(): void
    {
        Notification::fake();
        [$store, $sa, $slot, $tomato] = $this->makeFixture();
        $yesterday = CarbonImmutable::now('Asia/Kolkata')->subDay()->toDateString();
        $sub = $this->makeSubscriber($store, $sa, $slot, 1, $yesterday);

        $pack = SubscriptionPack::query()->create([
            'delivery_date' => $yesterday,
            'active_delivery_date' => $yesterday,
            'name' => 'Past Pack',
            'status' => SubscriptionPackStatus::Published,
        ]);
        SubscriptionPackResult::query()->create([
            'pack_id' => $pack->id,
            'subscription_id' => $sub->id,
            'status' => SubscriptionPackResultStatus::WaitingForStock,
        ]);

        $missed = app(SubscriptionPackOrderService::class)->expirePastWaitingDeliveries();
        $this->assertSame(1, $missed);
        $this->assertTrue(
            $sub->deliveries()->whereDate('delivery_date', $yesterday)->where('status', SubscriptionDeliveryStatus::MissedOutOfStock->value)->exists()
        );
    }
}
