<?php

namespace Tests\Feature;

use App\Enums\OrderDeliveryStatus;
use App\Livewire\Admin\PartnerWorkspace\DeliveryShow;
use App\Support\MapsLink;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\CreatesSubscriptionFixtures;
use Tests\TestCase;

class MapsLinkDp5Test extends TestCase
{
    use CreatesSubscriptionFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_coordinates_take_priority_and_are_formatted_without_spaces(): void
    {
        $maps = MapsLink::forAddress([
            'address_line_1' => '12 Main Road',
            'area_name' => 'Indiranagar',
            'city_name' => 'Bengaluru',
            'pincode' => '560038',
            'latitude' => 12.9784,
            'longitude' => 77.6408,
        ]);

        $this->assertFalse($maps['approximate']);
        $this->assertSame('https://www.google.com/maps/dir/?api=1&destination=12.9784,77.6408&travelmode=two-wheeler', $maps['navigate']);
        $this->assertSame('https://www.google.com/maps/search/?api=1&query=12.9784,77.6408', $maps['view']);
    }

    public function test_invalid_coordinates_fall_back_to_clean_text_query(): void
    {
        $maps = MapsLink::forAddress([
            'address_line_1' => '100 Feet Road, Indiranagar',
            'address_line_2' => 'Near Metro',
            'area_name' => 'Indiranagar',
            'city_name' => 'Bengaluru — Karnataka',
            'pincode' => '560038',
            'latitude' => 999,
            'longitude' => 77.64,
        ]);

        $this->assertFalse($maps['approximate']);
        $this->assertStringNotContainsString('—', $maps['display']);
        $this->assertStringNotContainsString('–', $maps['display']);
        $this->assertStringNotContainsString('%2520', $maps['navigate']);
        $this->assertStringNotContainsString('%2520', $maps['view']);
        $this->assertSame(1, substr_count($maps['display'], 'Indiranagar'));
        $this->assertStringContainsString('travelmode=two-wheeler', $maps['navigate']);
        $this->assertStringContainsString('India', rawurldecode($maps['view']));
    }

    public function test_approximate_flag_when_address_line_is_too_thin(): void
    {
        $maps = MapsLink::forAddress([
            'address_line_1' => '23',
            'area_name' => 'Indiranagar',
            'city_name' => 'Bengaluru',
            'pincode' => '560038',
        ]);

        $this->assertTrue($maps['approximate']);
        $this->assertStringContainsString('Indiranagar', rawurldecode($maps['view']));
        $this->assertStringContainsString('560038', rawurldecode($maps['view']));
        $this->assertStringNotContainsString('23%2C', $maps['view']);
    }

    public function test_delivery_detail_renders_navigate_and_view_buttons_with_rel_noopener(): void
    {
        $geo = $this->makeGeoAndStore('DP5');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876599001', 'Maps Test');
        $partner = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Maps Rider');

        $order = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-DP5-MAP',
            'assigned_delivery_partner_id' => $partner->id,
            'delivery_status' => OrderDeliveryStatus::PartnerAssigned,
        ]);

        $expected = MapsLink::forAddress($order->delivery_address_snapshot ?? []);

        Livewire::actingAs($partner->user)
            ->test(DeliveryShow::class, ['delivery' => $order->order_code])
            ->assertSee($expected['navigate'])
            ->assertSee($expected['view'])
            ->assertSee('Navigate')
            ->assertSee('View on map')
            ->assertSee('rel="noopener"', false)
            ->assertDontSee('%2520', false);
    }
}
