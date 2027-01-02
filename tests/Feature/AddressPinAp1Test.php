<?php

namespace Tests\Feature;

use App\Enums\CustomerRole;
use App\Enums\OrderDeliveryStatus;
use App\Livewire\Admin\PartnerWorkspace\DeliveryShow;
use App\Livewire\Storefront\Address;
use App\Models\CustomerAddress;
use App\Services\WhatsAppLinkToken;
use App\Support\AddressPin;
use App\Support\MapsLink;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\CreatesSubscriptionFixtures;
use Tests\TestCase;

class AddressPinAp1Test extends TestCase
{
    use CreatesSubscriptionFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_address_pin_normalize_validates_pairs_zero_and_india_bounds(): void
    {
        $valid = AddressPin::normalize([
            'latitude' => 12.97841234,
            'longitude' => 77.64081234,
            'location_source' => 'gps',
        ]);
        $this->assertSame(12.9784123, $valid['latitude']);
        $this->assertSame(77.6408123, $valid['longitude']);
        $this->assertSame('gps', $valid['location_source']);
        $this->assertNotNull($valid['location_set_at']);

        // lat without lng rejected
        $this->expectException(ValidationException::class);
        AddressPin::normalize(['latitude' => 12.97, 'longitude' => '']);
    }

    public function test_address_pin_rejects_zero_and_out_of_india(): void
    {
        foreach ([
            ['latitude' => 0, 'longitude' => 0],
            ['latitude' => 51.5074, 'longitude' => -0.1278], // London
            ['latitude' => 12.97, 'longitude' => 150.0],
        ] as $coords) {
            try {
                AddressPin::normalize($coords);
                $this->fail('Expected ValidationException for '.json_encode($coords));
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('latitude', $e->errors());
            }
        }
    }

    public function test_storefront_create_requires_landmark_and_saves_pin_and_edit_keeps_pin(): void
    {
        $geo = $this->makeGeoAndStore('AP1A');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876577001', 'Asha');
        $cust['user']->assignRole(CustomerRole::Customer->value);

        // Missing landmark on create -> rejected
        Livewire::actingAs($cust['user'])
            ->test(Address::class)
            ->call('startCreate')
            ->set('recipient_name', 'Asha')
            ->set('recipient_mobile', '9876577001')
            ->set('address_line_1', '12, 100 Feet Road')
            ->set('landmark', '')
            ->set('city_id', $geo['city']->id)
            ->set('area_id', $geo['area']->id)
            ->set('service_area_id', $geo['serviceArea']->id)
            ->call('save')
            ->assertHasErrors(['landmark']);

        // Valid create with pin
        Livewire::actingAs($cust['user'])
            ->test(Address::class)
            ->call('startCreate')
            ->set('recipient_name', 'Asha')
            ->set('recipient_mobile', '9876577001')
            ->set('address_line_1', '12, 100 Feet Road')
            ->set('landmark', 'Opposite Metro pillar 23')
            ->set('city_id', $geo['city']->id)
            ->set('area_id', $geo['area']->id)
            ->set('service_area_id', $geo['serviceArea']->id)
            ->set('latitude', '12.9784000')
            ->set('longitude', '77.6408000')
            ->set('location_source', 'pin')
            ->call('save')
            ->assertHasNoErrors();

        $created = CustomerAddress::query()->latest('id')->firstOrFail();
        $this->assertSame('12.9784000', (string) $created->latitude);
        $this->assertSame('77.6408000', (string) $created->longitude);
        $this->assertSame('pin', $created->location_source);

        // Edit without touching pin keeps it
        Livewire::actingAs($cust['user'])
            ->test(Address::class)
            ->call('startEdit', $created->id)
            ->set('address_line_2', 'Second floor')
            ->call('save')
            ->assertHasNoErrors();

        $created->refresh();
        $this->assertSame('12.9784000', (string) $created->latitude);
        $this->assertSame('77.6408000', (string) $created->longitude);
        $this->assertSame('Second floor', $created->address_line_2);
    }

    public function test_m_address_api_validates_pin_and_landmark_without_logging_coordinates(): void
    {
        Log::spy();

        $geo = $this->makeGeoAndStore('AP1M');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876577002', 'Meera');
        $cust['user']->assignRole(CustomerRole::Customer->value);
        $token = app(WhatsAppLinkToken::class)->issue($cust['user']->mobile_number);

        $res = $this->postJson(mUrl('api/addresses', $token), [
            'address_type' => 'home',
            'recipient_name' => 'Meera',
            'recipient_mobile' => '9876577002',
            'address_line_1' => '45 CMH Road',
            'landmark' => 'Near Indiranagar Metro',
            'city_id' => $geo['city']->id,
            'area_id' => $geo['area']->id,
            'service_area_id' => $geo['serviceArea']->id,
            'latitude' => 12.9784,
            'longitude' => 77.6408,
            'location_source' => 'gps',
        ]);

        $res->assertOk()->assertJsonPath('ok', true);
        $saved = CustomerAddress::query()->findOrFail($res->json('address_id'));
        $this->assertSame('12.9784000', (string) $saved->latitude);
        $this->assertSame('gps', $saved->location_source);

        Log::shouldNotHaveReceived('info', fn ($msg): bool => str_contains((string) $msg, '12.9784'));
        Log::shouldNotHaveReceived('debug', fn ($msg): bool => str_contains((string) $msg, '12.9784'));
    }

    public function test_snapshot_fields_and_partner_exact_pin_badge_and_component_markup(): void
    {
        $geo = $this->makeGeoAndStore('AP1S');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876577003', 'Pin Customer');
        $partner = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Pin Rider');

        $cust['address']->update([
            'latitude' => 12.9784,
            'longitude' => 77.6408,
            'location_source' => 'pin',
            'location_set_at' => now(),
        ]);

        $snapFields = AddressPin::snapshotFields($cust['address']->fresh());
        $this->assertSame(12.9784, $snapFields['latitude']);
        $this->assertSame(77.6408, $snapFields['longitude']);
        $this->assertSame('pin', $snapFields['location_source']);

        $order = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-AP1-EXACT',
            'assigned_delivery_partner_id' => $partner->id,
            'delivery_status' => OrderDeliveryStatus::PartnerAssigned,
            'delivery_address_snapshot' => array_merge([
                'recipient_name' => 'Pin Customer',
                'phone' => '+919876577003',
                'address_line_1' => '12 Main Road',
                'area_name' => 'Indiranagar',
                'city_name' => 'Bengaluru',
                'pincode' => '560038',
            ], $snapFields),
        ]);

        // Later address edit must NOT mutate the order snapshot
        $cust['address']->update(['latitude' => 13.0, 'longitude' => 77.5]);
        $this->assertSame(12.9784, (float) $order->fresh()->delivery_address_snapshot['latitude']);

        $maps = MapsLink::resolveForOrder($order->fresh());
        $this->assertTrue($maps['has_exact_pin']);
        $this->assertFalse($maps['approximate']);
        $this->assertStringContainsString('12.9784,77.6408', $maps['navigate']);

        Livewire::actingAs($partner->user)
            ->test(DeliveryShow::class, ['delivery' => $order->order_code])
            ->assertSee('Exact pin from customer')
            ->assertDontSee('Approximate location')
            ->assertDontSee('Ask for location on WhatsApp')
            ->assertDontSee('wa.me', false);

        $pickerHtml = Blade::render('<x-address-pin-picker :livewire="true" id-prefix="test" />');
        $this->assertStringContainsString('name="latitude"', $pickerHtml);
        $this->assertStringContainsString('name="longitude"', $pickerHtml);
        $this->assertStringContainsString('name="location_source"', $pickerHtml);
        $this->assertStringContainsString('OpenStreetMap', $pickerHtml);
        $this->assertStringContainsString('wire:ignore', $pickerHtml);
    }

    public function test_pin_precedence_snapshot_then_active_order_linked_address_then_approximate(): void
    {
        $geo = $this->makeGeoAndStore('AP1P');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876577004', 'Prec Customer');
        $partner = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Prec Rider');

        // 1) Snapshot pin wins over a different linked address pin
        $cust['address']->update([
            'latitude' => 13.0123,
            'longitude' => 77.5456,
            'location_source' => 'pin',
            'location_set_at' => now(),
        ]);

        $snapOrder = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-AP1-SNAP',
            'assigned_delivery_partner_id' => $partner->id,
            'delivery_status' => OrderDeliveryStatus::PartnerAssigned,
            'delivery_address_snapshot' => [
                'recipient_name' => 'Prec Customer',
                'phone' => '+919876577004',
                'address_line_1' => '12 Main Road',
                'area_name' => 'Indiranagar',
                'city_name' => 'Bengaluru',
                'pincode' => '560038',
                'latitude' => 12.9784,
                'longitude' => 77.6408,
            ],
        ]);
        $snapMaps = MapsLink::resolveForOrder($snapOrder->fresh());
        $this->assertTrue($snapMaps['has_exact_pin']);
        $this->assertFalse($snapMaps['approximate']);
        $this->assertStringContainsString('destination=12.9784,77.6408&travelmode=two-wheeler', $snapMaps['navigate']);

        // 2) No snapshot + address has pin + active order -> linked address pin used
        $activeOrder = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-AP1-ACT',
            'assigned_delivery_partner_id' => $partner->id,
            'delivery_status' => OrderDeliveryStatus::PartnerAssigned,
            'delivery_address_snapshot' => [
                'recipient_name' => 'Prec Customer',
                'phone' => '+919876577004',
                'address_line_1' => '23',
                'area_name' => 'Indiranagar',
                'city_name' => 'Bengaluru',
                'pincode' => '560038',
            ],
        ]);
        $activeMaps = MapsLink::resolveForOrder($activeOrder->fresh());
        $this->assertTrue($activeMaps['has_exact_pin']);
        $this->assertFalse($activeMaps['approximate']);
        $this->assertStringContainsString('destination=13.0123,77.5456&travelmode=two-wheeler', $activeMaps['navigate']);

        Livewire::actingAs($partner->user)
            ->test(DeliveryShow::class, ['delivery' => $activeOrder->order_code])
            ->assertSee('Exact pin from customer')
            ->assertDontSee('Approximate location')
            ->assertDontSee('wa.me', false);

        // 3) No snapshot + address has pin + delivered order -> NOT used (approximate)
        $deliveredOrder = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-ORD-AP1-DEL',
            'assigned_delivery_partner_id' => $partner->id,
            'delivery_status' => OrderDeliveryStatus::Delivered,
            'delivery_address_snapshot' => [
                'recipient_name' => 'Prec Customer',
                'phone' => '+919876577004',
                'address_line_1' => '23',
                'area_name' => 'Indiranagar',
                'city_name' => 'Bengaluru',
                'pincode' => '560038',
            ],
        ]);
        $delMaps = MapsLink::resolveForOrder($deliveredOrder->fresh());
        $this->assertFalse($delMaps['has_exact_pin']);
        $this->assertTrue($delMaps['approximate']);

        // 4) No pin anywhere -> approximate
        $cust['address']->update(['latitude' => null, 'longitude' => null, 'location_source' => null, 'location_set_at' => null]);
        $noPinMaps = MapsLink::resolveForOrder($activeOrder->fresh());
        $this->assertFalse($noPinMaps['has_exact_pin']);
        $this->assertTrue($noPinMaps['approximate']);
    }
}
