<?php

namespace Tests\Feature;

use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\SubscriptionStatus;
use App\Livewire\Storefront\Address;
use App\Livewire\Storefront\Orders;
use App\Models\OrderAssignmentHistory;
use App\Models\OrderStatusHistory;
use App\Models\Subscription;
use App\Models\SubscriptionDelivery;
use App\Models\SubscriptionPriceTier;
use App\Services\SubscriptionPackOrderService;
use App\Services\SubscriptionSettings;
use App\Services\WhatsAppLinkToken;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\CreatesSubscriptionFixtures;
use Tests\TestCase;

class SubscriptionStageS6bTest extends TestCase
{
    use CreatesSubscriptionFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_auto_assign_partner_assigns_single_partner_and_is_idempotent(): void
    {
        $geo = $this->makeGeoAndStore('S6B1');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea']);
        $partner = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Raju Rider');
        $order = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store']);

        $service = app(SubscriptionPackOrderService::class);
        $assigned = $service->autoAssignPartner($order, $geo['store'], $geo['serviceArea']);

        $this->assertNotNull($assigned);
        $this->assertSame($partner->id, $assigned->id);

        $order->refresh();
        $this->assertSame($partner->id, $order->assigned_delivery_partner_id);
        $this->assertSame(OrderDeliveryStatus::PartnerAssigned, $order->delivery_status);
        $this->assertSame(1, OrderAssignmentHistory::query()->where('order_id', $order->id)->count());
        $this->assertTrue(OrderStatusHistory::query()
            ->where('order_id', $order->id)
            ->where('dimension', 'delivery')
            ->where('to_status', OrderDeliveryStatus::PartnerAssigned->value)
            ->exists());

        // Idempotent: calling again leaves the order unchanged.
        $second = $service->autoAssignPartner($order, $geo['store'], $geo['serviceArea']);
        $this->assertNull($second);
        $this->assertSame(1, OrderAssignmentHistory::query()->where('order_id', $order->id)->count());
    }

    public function test_auto_assign_partner_leaves_order_unassigned_when_no_partner_exists(): void
    {
        $geo = $this->makeGeoAndStore('S6B2');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea']);
        $order = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store']);

        $assigned = app(SubscriptionPackOrderService::class)->autoAssignPartner($order, $geo['store'], $geo['serviceArea']);

        $this->assertNull($assigned);
        $this->assertNull($order->fresh()->assigned_delivery_partner_id);
    }

    public function test_my_orders_shows_subscription_tag_and_included_in_plan_copy(): void
    {
        $geo = $this->makeGeoAndStore('S6B3');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea']);

        $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-SUB-TEST01',
            'order_status' => OrderStatus::Confirmed,
            'payment_status' => OrderPaymentStatus::Paid,
            'delivery_status' => OrderDeliveryStatus::StoreAssigned,
            'payable_amount_paise' => 0,
            'subtotal_paise' => 0,
            'is_subscription' => true,
            'placed_at' => now(),
        ]);

        Livewire::actingAs($cust['user'])
            ->test(Orders::class)
            ->assertSee('Subscription')
            ->assertSee('Included in your plan');
    }

    public function test_m_home_banner_renders_live_and_pitch_states(): void
    {
        $admin = $this->makeSubAdmin();
        app(SubscriptionSettings::class)->update($admin, [
            'enabled' => true,
            'plan_days' => 30,
        ]);
        SubscriptionPriceTier::query()->updateOrCreate(['members' => 1], ['price_paise' => 99900, 'is_active' => true]);

        $geo = $this->makeGeoAndStore('S6B4');
        $slot = $this->makeSubscriptionSlot('Morning');
        $custNoSub = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876543210');

        $tokenNoSub = app(WhatsAppLinkToken::class)->issue($custNoSub['user']->mobile_number);
        $this->get('/m/'.$tokenNoSub)
            ->assertOk()
            ->assertSee('Get your membership')
            ->assertSee('Get membership')
            ->assertSee('per month')
            ->assertDontSee('aria-label="Subscription"', false);

        $custLive = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876543211');
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        $sub = Subscription::factory()->active()->create([
            'user_id' => $custLive['user']->id,
            'customer_name' => $custLive['user']->name,
            'customer_phone' => $custLive['user']->mobile_number,
            'customer_address_id' => $custLive['address']->id,
            'delivery_slot_id' => $slot->id,
            'members' => 2,
            'plan_days' => 30,
            'start_date' => $today->toDateString(),
            'end_date' => $today->addDays(29)->toDateString(),
            'status' => SubscriptionStatus::Active,
        ]);

        SubscriptionDelivery::query()->create([
            'subscription_id' => $sub->id,
            'delivery_date' => $today->addDay()->toDateString(),
            'status' => 'scheduled',
        ]);

        $tokenLive = app(WhatsAppLinkToken::class)->issue($custLive['user']->mobile_number);
        $this->get('/m/'.$tokenLive)
            ->assertOk()
            ->assertSee('Active')
            ->assertSee('0 of 30 delivered')
            ->assertSee('Tomorrow, Morning')
            ->assertSee('Manage');
    }

    public function test_address_return_url_allow_list_permits_only_subscribe(): void
    {
        $this->assertSame('/subscribe', Address::sanitizeReturnUrl('/subscribe'));
        $this->assertSame('', Address::sanitizeReturnUrl('https://evil.example/phish'));
        $this->assertSame('', Address::sanitizeReturnUrl('//evil.example/subscribe'));
        $this->assertSame('', Address::sanitizeReturnUrl('/admin'));
    }
}
