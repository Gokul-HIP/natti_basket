<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\DeliverySlot;
use App\Enums\SubscriptionDeliveryStatus;
use App\Enums\SubscriptionPackResultStatus;
use App\Enums\SubscriptionPackStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Orders\Index as AdminOrdersIndex;
use App\Livewire\Admin\Subscriptions\PacksIndex;
use App\Models\AdminAuditLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\SubscriptionDelivery;
use App\Models\SubscriptionPack;
use App\Models\SubscriptionPackResult;
use App\Models\SubscriptionPriceTier;
use App\Models\SubscriptionSlot;
use App\Models\User;
use App\Services\SubscriptionScheduleService;
use App\Services\SubscriptionSettings;
use App\Services\WhatsAppLinkToken;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class SubscriptionStageS6Test extends TestCase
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

    public function test_pack_product_search_shows_active_products_when_empty_and_filters(): void
    {
        $admin = $this->makeAdmin();
        $cat = Category::query()->create(['slug' => 'veg-s6', 'name' => 'Veg', 'is_active' => true]);
        Product::query()->create([
            'category_id' => $cat->id,
            'name' => 'Amaranthus',
            'slug' => 'amaranthus-s6',
            'sku' => 'S6-AM',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Bunch,
            'selling_price_paise' => 3000,
            'actual_price_paise' => 3500,
            'is_active' => true,
        ]);
        Product::query()->create([
            'category_id' => $cat->id,
            'name' => 'Hidden Inactive',
            'slug' => 'hidden-s6',
            'sku' => 'S6-HID',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 4000,
            'actual_price_paise' => 5000,
            'is_active' => false,
        ]);

        Livewire::actingAs($admin)
            ->test(PacksIndex::class)
            ->assertSee('Amaranthus')
            ->assertDontSee('Hidden Inactive')
            ->set('productSearch', 'NoSuchItemXYZ')
            ->assertSee('No products found');
    }

    public function test_change_slot_updates_only_future_scheduled_rows_and_audits(): void
    {
        Notification::fake();
        $admin = $this->makeAdmin();
        app(SubscriptionSettings::class)->update($admin, ['enabled' => true, 'same_day_cutoff_time' => '18:00']);

        $morning = SubscriptionSlot::query()->create(['name' => 'Morning', 'order_slot' => DeliverySlot::Morning->value, 'starts_at' => '06:00', 'ends_at' => '08:00', 'is_active' => true]);
        $evening = SubscriptionSlot::query()->create(['name' => 'Evening', 'order_slot' => DeliverySlot::Evening->value, 'starts_at' => '16:00', 'ends_at' => '18:00', 'is_active' => true]);

        $sub = Subscription::factory()->active()->create([
            'delivery_slot_id' => $morning->id,
            'plan_days' => 3,
            'start_date' => '2026-12-30',
        ]);
        $delivered = SubscriptionDelivery::factory()->delivered()->create([
            'subscription_id' => $sub->id,
            'delivery_date' => '2026-12-30',
            'delivery_slot_id' => $morning->id,
        ]);
        $future = SubscriptionDelivery::factory()->create([
            'subscription_id' => $sub->id,
            'delivery_date' => '2026-12-31',
            'status' => SubscriptionDeliveryStatus::Scheduled,
            'delivery_slot_id' => $morning->id,
        ]);

        $nowBefore = CarbonImmutable::parse('2026-12-30 10:00:00', 'Asia/Kolkata');
        $res = app(SubscriptionScheduleService::class)->changeSlot($sub, $evening, $admin, 'admin', $nowBefore);

        $this->assertSame('2026-12-31', $res['effective_date']);
        $this->assertSame($evening->id, $sub->fresh()->delivery_slot_id);
        $this->assertSame($morning->id, $delivered->fresh()->delivery_slot_id);
        $this->assertSame($evening->id, $future->fresh()->delivery_slot_id);
        $this->assertTrue(AdminAuditLog::query()->where('action', 'subscription.slot_changed')->exists());
    }

    public function test_m_home_banner_and_modal_teleport_attributes(): void
    {
        $admin = $this->makeAdmin();
        app(SubscriptionSettings::class)->update($admin, ['enabled' => true]);
        SubscriptionPriceTier::query()->create(['members' => 1, 'price_paise' => 100000, 'is_active' => true]);
        $slot = SubscriptionSlot::query()->create(['name' => 'Morning', 'order_slot' => DeliverySlot::Morning->value, 'starts_at' => '06:00', 'ends_at' => '08:00', 'is_active' => true]);

        $user = User::factory()->create(['mobile_number' => '+919876543299']);
        \App\Models\CustomerProfile::query()->create([
            'user_id' => $user->id,
            'customer_code' => 'CS6-'.$user->id,
        ]);
        $token = app(WhatsAppLinkToken::class)->issue($user->mobile_number);

        $this->get(route('whatsapp.m.home', ['token' => $token]))
            ->assertOk()
            ->assertSee('data-testid="m-home-subscription-banner"', false)
            ->assertSee('Get your membership')
            ->assertSee('Get membership')
            ->assertDontSee('aria-label="Subscription"', false);

        Subscription::factory()->active()->create([
            'user_id' => $user->id,
            'delivery_slot_id' => $slot->id,
        ]);

        $this->get(route('whatsapp.m.subscription', ['token' => $token]))
            ->assertOk()
            ->assertSee('data-sub-teleport="1"', false)
            ->assertSee('data-testid="subscription-slot-modal"', false);
    }

    public function test_dashboard_alerts_and_admin_orders_order_type_filter(): void
    {
        $admin = $this->makeAdmin();
        $tomorrow = CarbonImmutable::now('Asia/Kolkata')->addDay()->toDateString();

        $pack = SubscriptionPack::query()->create([
            'delivery_date' => $tomorrow,
            'active_delivery_date' => $tomorrow,
            'name' => 'Alert Pack',
            'status' => SubscriptionPackStatus::PartiallyCreated,
        ]);
        $sub = Subscription::factory()->active()->create(['local_store_id' => null]);
        SubscriptionPackResult::query()->create([
            'pack_id' => $pack->id,
            'subscription_id' => $sub->id,
            'status' => SubscriptionPackResultStatus::WaitingForStock,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Subscription orders waiting for stock')
            ->assertSee('Subscriptions without a store');

        Livewire::actingAs($admin)
            ->test(AdminOrdersIndex::class)
            ->set('orderType', 'subscription')
            ->assertOk();
    }
}
