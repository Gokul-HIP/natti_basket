<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AddressType;
use App\Enums\AdminRole;
use App\Enums\ServiceAreaMatchType;
use App\Livewire\Admin\Customers\AddressesIndex;
use App\Livewire\Admin\Customers\Form as CustomerForm;
use App\Livewire\Admin\Customers\Show as CustomerShow;
use App\Models\AdminAuditLog;
use App\Models\Area;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\ServiceArea;
use App\Models\User;
use App\Services\CityService;
use App\Services\CustomerAddressService;
use App\Services\CustomerManagementService;
use App\Services\ServiceAreaService;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class Phase4CustomerAddressIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_new_linked_address_persists_all_master_ids_snapshots_and_audit_fields(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $city = City::create(['name' => 'Bengaluru', 'is_active' => true]);
        $area = Area::create(['city_id' => $city->id, 'name' => 'JP Nagar', 'is_active' => true]);
        $sa = ServiceArea::create([
            'area_id' => $area->id,
            'pincode' => '560078',
            'delivery_charge_paise' => 1000,
            'daily_capacity' => 100,
            'is_active' => true,
        ]);

        $profile = app(CustomerManagementService::class)->createCustomer($admin, [
            'name' => 'Abhishek',
            'email' => 'abhishek.stageb@example.com',
            'mobile_number' => '+918745612309',
            'account_status' => AccountStatus::Active->value,
        ])['profile'];

        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->call('openAddAddressModal')
            ->set('addr_type', AddressType::Home->value)
            ->set('addr_label', 'JP Nagar Flat')
            ->set('addr_line_1', 'Akshya Luxury PG')
            ->set('addr_city_id', $city->id)
            ->set('addr_area_id', $area->id)
            ->set('addr_service_area_id', $sa->id)
            ->call('saveAddress')
            ->assertHasNoErrors()
            ->assertSee('Serviceable');

        $saved = CustomerAddress::where('customer_profile_id', $profile->id)->firstOrFail();

        $this->assertSame($city->id, $saved->city_id);
        $this->assertSame($area->id, $saved->area_id);
        $this->assertNull($saved->pincode_id);
        $this->assertSame($sa->id, $saved->service_area_id);
        $this->assertSame(ServiceAreaMatchType::StaffSelected, $saved->service_area_match_type);
        $this->assertSame($admin->id, $saved->service_area_linked_by);
        $this->assertNotNull($saved->service_area_linked_at);
        $this->assertSame('Bengaluru', $saved->city);
        $this->assertSame('JP Nagar', $saved->area);
        $this->assertSame('560078', $saved->pincode);
        $this->assertTrue($saved->isServiceable());
        $this->assertFalse($saved->requiresServiceAreaReview());

        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'customer.address_service_area_linked',
            'subject_id' => $saved->id,
        ]);
    }

    public function test_cascading_dropdowns_reset_children_and_exclude_inactive_hierarchy(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $activeCity = City::create(['name' => 'Bengaluru', 'is_active' => true]);
        $inactiveCity = City::create(['name' => 'Inactive City', 'is_active' => false]);

        $area1 = Area::create(['city_id' => $activeCity->id, 'name' => 'JP Nagar', 'is_active' => true]);
        $area2 = Area::create(['city_id' => $activeCity->id, 'name' => 'Indiranagar', 'is_active' => true]);
        $inactiveArea = Area::create(['city_id' => $activeCity->id, 'name' => 'Paused Area', 'is_active' => false]);
        $areaUnderInactiveCity = Area::create(['city_id' => $inactiveCity->id, 'name' => 'Dead Zone', 'is_active' => true]);

        $sa1 = ServiceArea::create(['area_id' => $area1->id, 'pincode' => '560078', 'is_active' => true]);
        $saInactive = ServiceArea::create(['area_id' => $area1->id, 'pincode' => '560076', 'is_active' => false]);
        $sa2 = ServiceArea::create(['area_id' => $area2->id, 'pincode' => '560038', 'is_active' => true]);
        ServiceArea::create(['area_id' => $inactiveArea->id, 'pincode' => '560099', 'is_active' => true]);
        ServiceArea::create(['area_id' => $areaUnderInactiveCity->id, 'pincode' => '577001', 'is_active' => true]);

        $profile = app(CustomerManagementService::class)->createCustomer($admin, [
            'name' => 'Cascade Patron',
            'email' => 'cascade@example.com',
            'mobile_number' => '+919900112233',
            'account_status' => AccountStatus::Active->value,
        ])['profile'];

        // CustomerShow cascading resets & active-only filtering
        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->assertViewHas('serviceableCities', function (array $cities) use ($activeCity, $inactiveCity): bool {
                return array_key_exists($activeCity->id, $cities)
                    && ! array_key_exists($inactiveCity->id, $cities);
            })
            ->set('addr_city_id', $activeCity->id)
            ->assertViewHas('serviceableAreas', function (array $areas) use ($area1, $area2, $inactiveArea): bool {
                return array_key_exists($area1->id, $areas)
                    && array_key_exists($area2->id, $areas)
                    && ! array_key_exists($inactiveArea->id, $areas);
            })
            ->set('addr_area_id', $area1->id)
            ->assertViewHas('serviceablePincodes', function (array $pins) use ($sa1, $saInactive): bool {
                return array_key_exists($sa1->id, $pins)
                    && ! array_key_exists($saInactive->id, $pins);
            })
            ->set('addr_service_area_id', $sa1->id)
            // Changing Area resets Pincode
            ->set('addr_area_id', $area2->id)
            ->assertSet('addr_service_area_id', null)
            ->set('addr_service_area_id', $sa2->id)
            // Changing City resets both Area and Pincode
            ->set('addr_city_id', null)
            ->assertSet('addr_area_id', null)
            ->assertSet('addr_service_area_id', null);

        // CustomerForm cascading resets
        Livewire::actingAs($admin)
            ->test(CustomerForm::class)
            ->set('addInitialAddress', true)
            ->set('address_city_id', $activeCity->id)
            ->set('address_area_id', $area1->id)
            ->set('address_service_area_id', $sa1->id)
            ->set('address_area_id', $area2->id)
            ->assertSet('address_service_area_id', null)
            ->set('address_city_id', null)
            ->assertSet('address_area_id', null)
            ->assertSet('address_service_area_id', null);
    }

    public function test_backend_rejects_mismatched_and_inactive_service_area_selections(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $cityA = City::create(['name' => 'Bengaluru', 'is_active' => true]);
        $cityB = City::create(['name' => 'Mysuru', 'is_active' => true]);
        $areaA = Area::create(['city_id' => $cityA->id, 'name' => 'JP Nagar', 'is_active' => true]);
        $areaB = Area::create(['city_id' => $cityB->id, 'name' => 'Vijayanagar', 'is_active' => true]);
        $saA = ServiceArea::create(['area_id' => $areaA->id, 'pincode' => '560078', 'is_active' => true]);
        $saInactive = ServiceArea::create(['area_id' => $areaB->id, 'pincode' => '570017', 'is_active' => false]);

        $profile = app(CustomerManagementService::class)->createCustomer($admin, [
            'name' => 'Tamper Patron',
            'email' => 'tamper@example.com',
            'mobile_number' => '+919900112244',
            'account_status' => AccountStatus::Active->value,
        ])['profile'];

        $addressService = app(CustomerAddressService::class);

        // Mismatched City ID vs ServiceArea's parent city
        try {
            $addressService->addAddress($admin, $profile, [
                'recipient_name' => 'Tamper Patron',
                'recipient_mobile' => '+919900112244',
                'address_line_1' => '1 Test Road',
                'city_id' => $cityB->id,
                'area_id' => $areaA->id,
                'service_area_id' => $saA->id,
            ]);
            $this->fail('Expected mismatched city_id rejection.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('city_id', $e->errors());
        }

        // Mismatched Area ID vs ServiceArea's parent area
        try {
            $addressService->addAddress($admin, $profile, [
                'recipient_name' => 'Tamper Patron',
                'recipient_mobile' => '+919900112244',
                'address_line_1' => '1 Test Road',
                'city_id' => $cityA->id,
                'area_id' => $areaB->id,
                'service_area_id' => $saA->id,
            ]);
            $this->fail('Expected mismatched area_id rejection.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('area_id', $e->errors());
        }

        // Inactive ServiceArea rejected
        try {
            $addressService->addAddress($admin, $profile, [
                'recipient_name' => 'Tamper Patron',
                'recipient_mobile' => '+919900112244',
                'address_line_1' => '1 Test Road',
                'city_id' => $cityB->id,
                'area_id' => $areaB->id,
                'service_area_id' => $saInactive->id,
            ]);
            $this->fail('Expected inactive service_area_id rejection.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('service_area_id', $e->errors());
        }

        // Livewire rejection when city is deactivated mid-selection
        app(CityService::class)->deactivate($admin, $cityA, 'City halted');

        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->call('openAddAddressModal')
            ->set('addr_recipient_name', 'Tamper Patron')
            ->set('addr_recipient_mobile', '+919900112244')
            ->set('addr_line_1', '1 Test Road')
            ->set('addr_city_id', $cityA->id)
            ->set('addr_area_id', $areaA->id)
            ->set('addr_service_area_id', $saA->id)
            ->call('saveAddress')
            ->assertHasErrors(['service_area_id']);

        $this->assertSame(0, CustomerAddress::where('customer_profile_id', $profile->id)->count());
    }

    public function test_inactive_linked_address_allows_non_location_edits_and_supports_reselection(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $city = City::create(['name' => 'Bengaluru', 'is_active' => true]);
        $area1 = Area::create(['city_id' => $city->id, 'name' => 'JP Nagar', 'is_active' => true]);
        $area2 = Area::create(['city_id' => $city->id, 'name' => 'Jayanagar', 'is_active' => true]);
        $sa1 = ServiceArea::create(['area_id' => $area1->id, 'pincode' => '560078', 'is_active' => true]);
        $sa2 = ServiceArea::create(['area_id' => $area2->id, 'pincode' => '560011', 'is_active' => true]);

        $profile = app(CustomerManagementService::class)->createCustomer($admin, [
            'name' => 'Inactive Link User',
            'email' => 'inactivelink@example.com',
            'mobile_number' => '+919900112255',
            'account_status' => AccountStatus::Active->value,
        ], [
            'recipient_name' => 'Inactive Link User',
            'recipient_mobile' => '+919900112255',
            'address_line_1' => '100 Main Road',
            'city_id' => $city->id,
            'area_id' => $area1->id,
            'service_area_id' => $sa1->id,
        ])['profile'];

        $address = $profile->addresses->firstOrFail();

        // Deactivate service area -> deactivation impact now counts the 1 linked address!
        app(ServiceAreaService::class)->deactivate($admin, $sa1, 'Maintenance');

        $deactLog = AdminAuditLog::where('action', 'service_area.deactivated')
            ->where('subject_id', $sa1->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame(1, $deactLog->new_state['affected_customer_addresses_count']);

        $this->assertFalse($address->fresh()->isServiceable());

        // Edit modal shows "Inactive, please re-select." with cascading dropdowns null,
        // yet allows non-location field update while preserving historical linkage!
        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->call('openEditAddressModal', $address->id)
            ->assertSee('Inactive, please re-select.')
            ->assertSet('editingHasInactiveServiceArea', true)
            ->assertSet('addr_city_id', null)
            ->assertSet('addr_area_id', null)
            ->assertSet('addr_service_area_id', null)
            ->set('addr_landmark', 'Updated Gate Landmark')
            ->call('saveAddress')
            ->assertHasNoErrors();

        $afterNonLocationEdit = $address->fresh();
        $this->assertSame('Updated Gate Landmark', $afterNonLocationEdit->landmark);
        $this->assertSame($sa1->id, $afterNonLocationEdit->service_area_id);
        $this->assertSame($city->id, $afterNonLocationEdit->city_id);
        $this->assertSame($area1->id, $afterNonLocationEdit->area_id);
        $this->assertFalse($afterNonLocationEdit->isServiceable());

        // Now staff relinks to active service area sa2 -> updates snapshots, IDs & logs relink
        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->call('openEditAddressModal', $address->id)
            ->set('addr_city_id', $city->id)
            ->set('addr_area_id', $area2->id)
            ->set('addr_service_area_id', $sa2->id)
            ->call('saveAddress')
            ->assertHasNoErrors();

        $relinked = $address->fresh();
        $this->assertSame($sa2->id, $relinked->service_area_id);
        $this->assertSame($area2->id, $relinked->area_id);
        $this->assertSame('Jayanagar', $relinked->area);
        $this->assertSame('560011', $relinked->pincode);
        $this->assertTrue($relinked->isServiceable());

        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'customer.address_service_area_relinked',
            'subject_id' => $relinked->id,
        ]);
    }

    public function test_legacy_unlinked_address_preserves_null_link_on_non_location_edit_and_links_when_selected(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $city = City::create(['name' => 'Bengaluru', 'is_active' => true]);
        $area = Area::create(['city_id' => $city->id, 'name' => 'JP Nagar', 'is_active' => true]);
        $sa = ServiceArea::create(['area_id' => $area->id, 'pincode' => '560078', 'is_active' => true]);

        $profile = app(CustomerManagementService::class)->createCustomer($admin, [
            'name' => 'Abhishek',
            'email' => 'abhishek.legacy@example.com',
            'mobile_number' => '+918765432109',
            'account_status' => AccountStatus::Active->value,
        ])['profile'];

        // Seed unlinked legacy address matching real Phase 3 record
        $legacyAddress = CustomerAddress::create([
            'customer_profile_id' => $profile->id,
            'address_type' => AddressType::Home,
            'address_label' => 'Home',
            'recipient_name' => 'Abhishek',
            'recipient_mobile' => '8765432109',
            'address_line_1' => 'Kerala mallapuram',
            'city' => 'mallapuram',
            'area' => 'localilyy',
            'pincode' => '875647',
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->assertTrue($legacyAddress->requiresServiceAreaReview());
        $this->assertFalse($legacyAddress->isServiceable());

        // Service rejects changing location text directly without active service_area_id
        try {
            app(CustomerAddressService::class)->updateAddress($admin, $legacyAddress, [
                'recipient_name' => 'Abhishek',
                'recipient_mobile' => '8765432109',
                'address_line_1' => 'Kerala mallapuram',
                'city' => 'Malappuram',
                'pincode' => '676505',
            ]);
            $this->fail('Expected legacy location text overwrite without service_area_id to fail.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('service_area_id', $e->errors());
        }

        // Editing non-location fields via UI preserves NULL service_area_id and original snapshots
        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->assertSee('Needs Review')
            ->call('openEditAddressModal', $legacyAddress->id)
            ->assertSet('editingIsLegacyUnlinked', true)
            ->set('addr_delivery_instructions', 'Call on arrival')
            ->call('saveAddress')
            ->assertHasNoErrors();

        $freshLegacy = $legacyAddress->fresh();
        $this->assertNull($freshLegacy->service_area_id);
        $this->assertNull($freshLegacy->city_id);
        $this->assertNull($freshLegacy->area_id);
        $this->assertSame('mallapuram', $freshLegacy->city);
        $this->assertSame('localilyy', $freshLegacy->area);
        $this->assertSame('875647', $freshLegacy->pincode);
        $this->assertSame('Call on arrival', $freshLegacy->delivery_instructions);

        // Selecting City without finishing Area/Pincode fails validation
        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->call('openEditAddressModal', $legacyAddress->id)
            ->set('addr_city_id', $city->id)
            ->call('saveAddress')
            ->assertHasErrors(['addr_area_id', 'addr_service_area_id']);

        // Completing active City -> Area -> Pincode links the legacy address cleanly
        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->call('openEditAddressModal', $legacyAddress->id)
            ->set('addr_city_id', $city->id)
            ->set('addr_area_id', $area->id)
            ->set('addr_service_area_id', $sa->id)
            ->call('saveAddress')
            ->assertHasNoErrors();

        $linked = $legacyAddress->fresh();
        $this->assertSame($sa->id, $linked->service_area_id);
        $this->assertSame($city->id, $linked->city_id);
        $this->assertSame($area->id, $linked->area_id);
        $this->assertSame('Bengaluru', $linked->city);
        $this->assertSame('JP Nagar', $linked->area);
        $this->assertSame('560078', $linked->pincode);
        $this->assertTrue($linked->isServiceable());

        // AddressesIndex shows live serviceability badge
        Livewire::actingAs($admin)
            ->test(AddressesIndex::class)
            ->assertSee('Serviceable');
    }

    public function test_authorization_prevents_linking_without_service_area_link_permission(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $support = User::factory()->create(['account_status' => AccountStatus::Active]);
        $support->assignRole(AdminRole::SupportStaff->value);

        $orderManager = User::factory()->create(['account_status' => AccountStatus::Active]);
        $orderManager->assignRole(AdminRole::OrderManager->value);

        $city = City::create(['name' => 'Bengaluru', 'is_active' => true]);
        $area = Area::create(['city_id' => $city->id, 'name' => 'JP Nagar', 'is_active' => true]);
        $sa = ServiceArea::create(['area_id' => $area->id, 'pincode' => '560078', 'is_active' => true]);

        $profile = app(CustomerManagementService::class)->createCustomer($admin, [
            'name' => 'Auth Policy User',
            'email' => 'authpolicy@example.com',
            'mobile_number' => '+919900112266',
            'account_status' => AccountStatus::Active->value,
        ])['profile'];

        $legacyAddress = CustomerAddress::create([
            'customer_profile_id' => $profile->id,
            'address_type' => AddressType::Home,
            'recipient_name' => 'Auth Policy User',
            'recipient_mobile' => '+919900112266',
            'address_line_1' => '1 Old Lane',
            'city' => 'Old City',
            'pincode' => '560001',
            'is_default' => true,
            'is_active' => true,
        ]);

        // SupportStaff has customers.manage-addresses, NOT service-areas.link-customer-address
        $this->assertFalse(Gate::forUser($support)->allows('linkServiceArea', $legacyAddress));
        $this->assertTrue(Gate::forUser($orderManager)->allows('linkServiceArea', $legacyAddress));

        // SupportStaff cannot open Add Address or link a ServiceArea
        Livewire::actingAs($support)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->assertDontSee('Add Address')
            ->call('openAddAddressModal')
            ->assertForbidden();

        // SupportStaff CAN edit non-location fields on existing legacy address
        Livewire::actingAs($support)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->call('openEditAddressModal', $legacyAddress->id)
            ->set('addr_landmark', 'Support Verified Gate')
            ->call('saveAddress')
            ->assertHasNoErrors();

        $this->assertSame('Support Verified Gate', $legacyAddress->fresh()->landmark);
        $this->assertNull($legacyAddress->fresh()->service_area_id);

        // SupportStaff attempting to pass service_area_id directly to service is rejected (403)
        try {
            app(CustomerAddressService::class)->updateAddress($support, $legacyAddress, [
                'recipient_name' => 'Auth Policy User',
                'recipient_mobile' => '+919900112266',
                'address_line_1' => '1 Old Lane',
                'city_id' => $city->id,
                'area_id' => $area->id,
                'service_area_id' => $sa->id,
            ]);
            $this->fail('Expected AuthorizationException when SupportStaff attempts linking service_area_id.');
        } catch (AuthorizationException $e) {
            $this->assertTrue(true);
        }

        // OrderManager CAN link legacy address
        Livewire::actingAs($orderManager)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->call('openEditAddressModal', $legacyAddress->id)
            ->set('addr_city_id', $city->id)
            ->set('addr_area_id', $area->id)
            ->set('addr_service_area_id', $sa->id)
            ->call('saveAddress')
            ->assertHasNoErrors();

        $this->assertSame($sa->id, $legacyAddress->fresh()->service_area_id);
        $this->assertSame($orderManager->id, $legacyAddress->fresh()->service_area_linked_by);
    }
}
