<?php

namespace Tests\Feature;

use App\Enums\SubscriptionPackResultStatus;
use App\Enums\SubscriptionPackStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Subscriptions\PacksShow;
use App\Models\Subscription;
use App\Models\SubscriptionPack;
use App\Models\SubscriptionPackItem;
use App\Models\SubscriptionPackResult;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\CreatesSubscriptionFixtures;
use Tests\TestCase;

class SubscriptionStageS6dTest extends TestCase
{
    use CreatesSubscriptionFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_pack_is_editable_when_no_orders_exist_and_resets_failed_results(): void
    {
        $admin = $this->makeSubAdmin();
        $geo = $this->makeGeoAndStore('S6D1');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea']);
        $slot = $this->makeSubscriptionSlot('Morning');
        $product = $this->makeSubscriptionProduct(null, 'Cabbage', UnitOfMeasure::Piece, 3000, 3500);

        $tomorrow = CarbonImmutable::now('Asia/Kolkata')->startOfDay()->addDay();
        $sub = Subscription::factory()->upcoming()->create([
            'user_id' => $cust['user']->id,
            'customer_name' => $cust['user']->name,
            'customer_phone' => $cust['user']->mobile_number,
            'customer_address_id' => $cust['address']->id,
            'delivery_slot_id' => $slot->id,
            'members' => 1,
            'plan_days' => 30,
            'start_date' => $tomorrow->toDateString(),
            'end_date' => $tomorrow->addDays(29)->toDateString(),
        ]);

        $pack = SubscriptionPack::query()->create([
            'delivery_date' => $tomorrow->toDateString(),
            'active_delivery_date' => $tomorrow->toDateString(),
            'name' => 'Old Name',
            'status' => SubscriptionPackStatus::Published,
            'created_by' => $admin->id,
        ]);

        SubscriptionPackItem::query()->create([
            'pack_id' => $pack->id,
            'product_id' => $product->id,
            'name_snapshot' => 'Cabbage',
            'unit_snapshot' => 'piece',
            'quantity_per_person' => 0.5,
            'unit_price_paise_snapshot' => 3000,
            'mrp_paise_snapshot' => 3500,
            'sort_order' => 0,
        ]);

        SubscriptionPackResult::query()->create([
            'pack_id' => $pack->id,
            'subscription_id' => $sub->id,
            'status' => SubscriptionPackResultStatus::NeedsAttention,
            'reason' => 'Old error',
            'attempts' => 1,
        ]);

        Livewire::actingAs($admin)
            ->test(PacksShow::class, ['pack' => $pack])
            ->assertSee('Piece items need whole numbers')
            ->call('startEdit')
            ->set('editName', 'Updated Pack Name')
            ->set('editNote', 'Packed fresh')
            ->set('editItems.0.quantity_per_person', '1.5')
            ->call('saveEdit')
            ->assertHasErrors(['editItems'])
            ->set('editItems.0.quantity_per_person', '1')
            ->call('saveEdit')
            ->assertHasNoErrors();

        $pack->refresh()->load('items');
        $this->assertSame('Updated Pack Name', $pack->name);
        $this->assertSame('Packed fresh', $pack->note);
        $this->assertSame(SubscriptionPackStatus::Published, $pack->status);
        $this->assertSame(1.0, (float) $pack->items->first()->quantity_per_person);
        $this->assertSame(0, $pack->results()->count());
    }

    public function test_pack_is_locked_when_orders_exist(): void
    {
        $admin = $this->makeSubAdmin();
        $geo = $this->makeGeoAndStore('S6D2');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea']);

        $tomorrow = CarbonImmutable::now('Asia/Kolkata')->startOfDay()->addDay();
        $pack = SubscriptionPack::query()->create([
            'delivery_date' => $tomorrow->toDateString(),
            'active_delivery_date' => $tomorrow->toDateString(),
            'name' => 'Locked Pack',
            'status' => SubscriptionPackStatus::OrdersCreated,
            'created_by' => $admin->id,
        ]);

        $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'is_subscription' => true,
            'subscription_pack_id' => $pack->id,
        ]);

        Livewire::actingAs($admin)
            ->test(PacksShow::class, ['pack' => $pack])
            ->assertSee('Items are locked because orders exist')
            ->call('startEdit')
            ->assertSet('editing', false)
            ->assertHasErrors(['pack']);
    }
}
