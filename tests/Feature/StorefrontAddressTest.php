<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AddressType;
use App\Enums\CustomerRole;
use App\Livewire\Storefront\Address as StorefrontAddress;
use App\Livewire\Storefront\DeliveryAddressIndicator;
use App\Models\Area;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\ServiceArea;
use App\Models\User;
use App\Services\CustomerPortalService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StorefrontAddressTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_guest_address_page_redirects_to_login(): void
    {
        $this->get(route('storefront.address'))
            ->assertRedirect();

        Livewire::test(StorefrontAddress::class)
            ->assertRedirect(route('login', ['redirect' => route('storefront.address')]));
    }

    public function test_authenticated_customer_can_view_and_add_address(): void
    {
        $customer = $this->customerWithProfile();
        $serviceArea = $this->createServiceableLocation('Bengaluru', 'Indiranagar', '560038');

        Livewire::actingAs($customer)
            ->test(StorefrontAddress::class)
            ->assertSee('No saved addresses yet')
            ->call('startCreate')
            ->set('address_type', AddressType::Home->value)
            ->set('recipient_name', 'Session Demo')
            ->set('recipient_mobile', '9845012345')
            ->set('address_line_1', 'Flat 12, Maple Residency')
            ->set('address_line_2', '100 Feet Road')
            ->set('city_id', $serviceArea->area->city_id)
            ->set('area_id', $serviceArea->area_id)
            ->set('service_area_id', $serviceArea->id)
            ->set('is_default', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Address saved.')
            ->assertSee('Flat 12, Maple Residency')
            ->assertSee('560038')
            ->assertDispatched('delivery-address-updated');

        $this->assertDatabaseHas('customer_addresses', [
            'customer_profile_id' => $customer->customerProfile->id,
            'recipient_name' => 'Session Demo',
            'service_area_id' => $serviceArea->id,
            'is_default' => true,
            'pincode' => '560038',
        ]);
    }

    public function test_customer_can_edit_set_default_and_delete_own_address(): void
    {
        $customer = $this->customerWithProfile();
        $firstSa = $this->createServiceableLocation('Bengaluru', 'Koramangala', '560034');
        $secondSa = $this->createServiceableLocation('Bengaluru', 'Jayanagar', '560041');
        $portal = app(CustomerPortalService::class);

        $home = $portal->addOwnAddress($customer, [
            'address_type' => AddressType::Home->value,
            'recipient_name' => 'Home User',
            'recipient_mobile' => '+919845012345',
            'address_line_1' => 'Home Line',
            'city_id' => $firstSa->area->city_id,
            'area_id' => $firstSa->area_id,
            'service_area_id' => $firstSa->id,
            'is_default' => true,
        ]);

        $work = $portal->addOwnAddress($customer, [
            'address_type' => AddressType::Work->value,
            'recipient_name' => 'Work User',
            'recipient_mobile' => '+919845012345',
            'address_line_1' => 'Work Line',
            'city_id' => $secondSa->area->city_id,
            'area_id' => $secondSa->area_id,
            'service_area_id' => $secondSa->id,
            'is_default' => false,
        ]);

        Livewire::actingAs($customer)
            ->test(StorefrontAddress::class)
            ->call('startEdit', $work->id)
            ->set('address_line_1', 'Work Line Updated')
            ->set('city_id', $secondSa->area->city_id)
            ->set('area_id', $secondSa->area_id)
            ->set('service_area_id', $secondSa->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Work Line Updated')
            ->call('setDefault', $work->id)
            ->assertSee('is now your default')
            ->assertDispatched('delivery-address-updated');

        $this->assertFalse($home->fresh()->is_default);
        $this->assertTrue($work->fresh()->is_default);
        $this->assertSame('Work Line Updated', $work->fresh()->address_line_1);

        Livewire::actingAs($customer)
            ->test(DeliveryAddressIndicator::class)
            ->assertSet('hasDefault', true)
            ->assertSet('pin', '560041')
            ->dispatch('delivery-address-updated', hasDefault: true, area: 'Jayanagar', pin: '560041')
            ->assertSet('area', 'Jayanagar')
            ->assertSee('data-testid="header-delivery-address"', false);

        Livewire::actingAs($customer)
            ->test(StorefrontAddress::class)
            ->call('askDelete', $work->id)
            ->assertSet('confirmingDeleteId', $work->id)
            ->call('confirmDelete')
            ->assertSee('Address removed.')
            ->assertDontSee('Work Line Updated');

        $this->assertSoftDeleted('customer_addresses', ['id' => $work->id]);
        $this->assertTrue($home->fresh()->is_default);
    }

    public function test_customer_cannot_modify_another_customers_address_and_rejects_unserviceable_area(): void
    {
        $owner = $this->customerWithProfile('owner-addr@example.com');
        $intruder = $this->customerWithProfile('intruder-addr@example.com');
        $serviceArea = $this->createServiceableLocation('Bengaluru', 'HSR', '560102');
        $portal = app(CustomerPortalService::class);

        $address = $portal->addOwnAddress($owner, [
            'address_type' => AddressType::Home->value,
            'recipient_name' => 'Owner',
            'recipient_mobile' => '+919845000001',
            'address_line_1' => 'Owner Home',
            'city_id' => $serviceArea->area->city_id,
            'area_id' => $serviceArea->area_id,
            'service_area_id' => $serviceArea->id,
            'is_default' => true,
        ]);

        Livewire::actingAs($intruder)
            ->test(StorefrontAddress::class)
            ->assertDontSee('Owner Home')
            ->call('startEdit', $address->id)
            ->assertHasErrors(['recipient_name'])
            ->call('setDefault', $address->id)
            ->assertHasErrors(['recipient_name']);

        $inactiveCity = City::query()->create(['name' => 'Offline City', 'is_active' => false]);
        $inactiveArea = Area::query()->create(['city_id' => $inactiveCity->id, 'name' => 'Offline Area', 'is_active' => false]);
        $inactiveSa = ServiceArea::query()->create([
            'area_id' => $inactiveArea->id,
            'pincode' => '560999',
            'delivery_charge_paise' => 0,
            'is_active' => false,
        ]);

        Livewire::actingAs($owner)
            ->test(StorefrontAddress::class)
            ->call('startCreate')
            ->set('recipient_name', 'Owner')
            ->set('recipient_mobile', '9845000001')
            ->set('address_line_1', 'Somewhere')
            ->set('city_id', $inactiveCity->id)
            ->set('area_id', $inactiveArea->id)
            ->set('service_area_id', $inactiveSa->id)
            ->call('save')
            ->assertHasErrors();
    }

    public function test_default_address_uniqueness_is_preserved(): void
    {
        $customer = $this->customerWithProfile();
        $firstSa = $this->createServiceableLocation('Bengaluru', 'Whitefield', '560066');
        $secondSa = $this->createServiceableLocation('Bengaluru', 'Marathahalli', '560037');
        $portal = app(CustomerPortalService::class);

        $first = $portal->addOwnAddress($customer, [
            'address_type' => AddressType::Home->value,
            'recipient_name' => 'One',
            'recipient_mobile' => '+919845012345',
            'address_line_1' => 'First',
            'city_id' => $firstSa->area->city_id,
            'area_id' => $firstSa->area_id,
            'service_area_id' => $firstSa->id,
            'is_default' => true,
        ]);

        Livewire::actingAs($customer)
            ->test(StorefrontAddress::class)
            ->call('startCreate')
            ->set('address_type', AddressType::Other->value)
            ->set('recipient_name', 'Two')
            ->set('recipient_mobile', '9845012345')
            ->set('address_line_1', 'Second')
            ->set('city_id', $secondSa->area->city_id)
            ->set('area_id', $secondSa->area_id)
            ->set('service_area_id', $secondSa->id)
            ->set('is_default', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertFalse($first->fresh()->is_default);
        $this->assertSame(1, CustomerAddress::query()
            ->where('customer_profile_id', $customer->customerProfile->id)
            ->where('is_default', true)
            ->count());
    }

    public function test_address_page_shows_header_delivery_indicator_payload(): void
    {
        $customer = $this->customerWithProfile();
        $serviceArea = $this->createServiceableLocation('Bengaluru', 'BTM', '560076');
        app(CustomerPortalService::class)->addOwnAddress($customer, [
            'address_type' => AddressType::Home->value,
            'recipient_name' => 'Header User',
            'recipient_mobile' => '+919845012345',
            'address_line_1' => 'Header Home',
            'city_id' => $serviceArea->area->city_id,
            'area_id' => $serviceArea->area_id,
            'service_area_id' => $serviceArea->id,
            'is_default' => true,
        ]);

        $this->actingAs($customer)
            ->get(route('storefront.address'))
            ->assertOk()
            ->assertSee('data-delivery-address-livewire="1"', false)
            ->assertSee('data-has-default="1"', false)
            ->assertSee('data-pin="560076"', false)
            ->assertSee('data-testid="address-card-', false);
    }

    private function customerWithProfile(string $email = 'addr-customer@example.com'): User
    {
        $profile = app(CustomerPortalService::class)->registerFromStorefront([
            'name' => 'Address Customer',
            'email' => $email,
            'mobile_number' => '+91'.str_pad((string) (abs(crc32($email)) % 10000000000), 10, '0', STR_PAD_LEFT),
            'password' => 'Customer#2026',
        ]);

        $user = $profile->user;
        $user->forceFill(['account_status' => AccountStatus::Active])->save();
        if (! $user->hasRole(CustomerRole::Customer->value)) {
            $user->assignRole(CustomerRole::Customer->value);
        }

        return $user->fresh(['customerProfile']);
    }

    private function createServiceableLocation(string $cityName, string $areaName, string $pincode): ServiceArea
    {
        $city = City::query()->firstOrCreate(['name' => $cityName], ['is_active' => true]);
        $city->forceFill(['is_active' => true])->save();

        $area = Area::query()->firstOrCreate(
            ['city_id' => $city->id, 'name' => $areaName],
            ['is_active' => true],
        );
        $area->forceFill(['is_active' => true])->save();

        return ServiceArea::query()->firstOrCreate(
            ['area_id' => $area->id, 'pincode' => $pincode],
            ['delivery_charge_paise' => 1000, 'daily_capacity' => null, 'is_active' => true],
        )->fresh(['area.city']);
    }
}
