<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Livewire\Admin\ServiceAreas\AreasIndex;
use App\Livewire\Admin\ServiceAreas\CitiesIndex;
use App\Livewire\Admin\ServiceAreas\Index as ServiceAreasIndex;
use App\Livewire\Admin\ServiceAreas\PincodeTester;
use App\Models\AdminAuditLog;
use App\Models\Area;
use App\Models\City;
use App\Models\ServiceArea;
use App\Models\User;
use App\Services\AreaService;
use App\Services\CityService;
use App\Services\ServiceAreaService;
use App\Support\AdminNavigation;
use App\Support\PermissionRegistry;
use App\Support\ServiceabilityQuery;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase4ServiceAreaManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_role_seeder_assigns_exact_service_area_permissions_and_is_idempotent(): void
    {
        $allServiceAreaPermissions = [
            'service-areas.view',
            'service-areas.create',
            'service-areas.update',
            'service-areas.activate',
            'service-areas.deactivate',
            'service-areas.test-pincode',
            'service-areas.link-customer-address',
        ];

        $this->assertSame(count(PermissionRegistry::allNames()), Permission::count());
        $this->assertEqualsCanonicalizing(
            PermissionRegistry::allNames(),
            Permission::pluck('name')->all(),
        );

        // Super Admin: 0 direct permissions on role, unrestricted via Gate::before
        $superAdminRole = Role::findByName(AdminRole::SuperAdmin->value, 'web');
        $this->assertCount(0, $superAdminRole->permissions);

        $superAdmin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $superAdmin->assignRole(AdminRole::SuperAdmin->value);

        foreach ($allServiceAreaPermissions as $perm) {
            $this->assertTrue(Gate::forUser($superAdmin)->allows($perm));
            $this->assertTrue($superAdmin->can($perm));
        }

        // Exact role matrix expectations
        $expectedMatrix = [
            AdminRole::Admin->value => $allServiceAreaPermissions,
            AdminRole::OrderManager->value => [
                'service-areas.view',
                'service-areas.test-pincode',
                'service-areas.link-customer-address',
            ],
            AdminRole::DeliveryManager->value => [
                'service-areas.view',
                'service-areas.test-pincode',
            ],
            AdminRole::LocalStoreManager->value => [
                'service-areas.view',
                'service-areas.test-pincode',
            ],
            AdminRole::SupportStaff->value => [
                'service-areas.view',
                'service-areas.test-pincode',
            ],
            AdminRole::PackingStaff->value => [],
            AdminRole::DeliveryPartner->value => [],
            AdminRole::AccountsStaff->value => [],
            CustomerRole::Customer->value => [],
        ];

        foreach ($expectedMatrix as $roleName => $expectedServiceAreaGrants) {
            $role = Role::findByName($roleName, 'web');
            $actualServiceAreaGrants = $role->permissions
                ->pluck('name')
                ->filter(static fn (string $name): bool => str_starts_with($name, 'service-areas.'))
                ->values()
                ->all();

            $this->assertEqualsCanonicalizing(
                $expectedServiceAreaGrants,
                $actualServiceAreaGrants,
                "Service-area grants mismatch for role {$roleName}",
            );
        }

        $this->assertCount(0, Role::findByName(CustomerRole::Customer->value, 'web')->permissions);

        // RoleSeeder idempotency: custom grants and revocations survive re-seeding
        $packingRole = Role::findByName(AdminRole::PackingStaff->value, 'web');
        $packingRole->givePermissionTo('inventory.adjust');

        $supportRole = Role::findByName(AdminRole::SupportStaff->value, 'web');
        $supportRole->revokePermissionTo('service-areas.test-pincode');

        $this->seed(RoleSeeder::class);

        $this->assertSame(11, Role::count());
        $this->assertSame(count(PermissionRegistry::allNames()), Permission::count());
        $this->assertTrue($packingRole->fresh()->hasPermissionTo('inventory.adjust'));
        $this->assertFalse($supportRole->fresh()->hasPermissionTo('service-areas.test-pincode'));
        $this->assertCount(0, Role::findByName(CustomerRole::Customer->value, 'web')->permissions);

        // Navigation visibility alignment
        $serviceAreaNav = collect(AdminNavigation::groups())
            ->firstWhere('key', 'delivery-operations')['items'][2];
        $packingUser = User::factory()->create(['account_status' => AccountStatus::Active]);
        $packingUser->assignRole(AdminRole::PackingStaff->value);
        $deliveryManager = User::factory()->create(['account_status' => AccountStatus::Active]);
        $deliveryManager->assignRole(AdminRole::DeliveryManager->value);

        $this->assertTrue(AdminNavigation::isVisibleTo($superAdmin, $serviceAreaNav));
        $this->assertTrue(AdminNavigation::isVisibleTo($deliveryManager, $serviceAreaNav));
        $this->assertFalse(AdminNavigation::isVisibleTo($packingUser, $serviceAreaNav));
    }

    public function test_mysql_unique_restrictive_fk_and_check_constraints_are_enforced(): void
    {
        $bengaluru = City::create(['name' => 'Bengaluru', 'is_active' => true]);
        $mysuru = City::create(['name' => 'Mysuru', 'is_active' => true]);

        // Duplicate city name blocked
        try {
            City::create(['name' => 'Bengaluru', 'is_active' => true]);
            $this->fail('Duplicate city name must fail unique constraint.');
        } catch (QueryException $e) {
            $this->assertTrue(true);
        }

        $areaA = Area::create(['city_id' => $bengaluru->id, 'name' => 'Indiranagar', 'is_active' => true]);
        // Same area name allowed in a different city
        $areaMys = Area::create(['city_id' => $mysuru->id, 'name' => 'Indiranagar', 'is_active' => true]);

        // Duplicate (city_id, name) blocked
        try {
            Area::create(['city_id' => $bengaluru->id, 'name' => 'Indiranagar', 'is_active' => true]);
            $this->fail('Duplicate (city_id, name) must fail unique constraint.');
        } catch (QueryException $e) {
            $this->assertTrue(true);
        }

        $sa1 = ServiceArea::create([
            'area_id' => $areaA->id,
            'pincode' => '560038',
            'delivery_charge_paise' => null,
            'daily_capacity' => null,
            'is_active' => true,
        ]);

        // Same pincode allowed under another area
        $areaB = Area::create(['city_id' => $bengaluru->id, 'name' => 'HAL 2nd Stage', 'is_active' => true]);
        $sa2 = ServiceArea::create([
            'area_id' => $areaB->id,
            'pincode' => '560038',
            'delivery_charge_paise' => 0,
            'daily_capacity' => 50,
            'is_active' => true,
        ]);

        $this->assertSame('560038', $sa1->pincode);
        $this->assertSame('560038', $sa2->pincode);

        // Duplicate (area_id, pincode) blocked
        try {
            ServiceArea::create(['area_id' => $areaA->id, 'pincode' => '560038', 'is_active' => true]);
            $this->fail('Duplicate (area_id, pincode) must fail unique constraint.');
        } catch (QueryException $e) {
            $this->assertTrue(true);
        }

        // MariaDB CHECK constraint rejects leading-zero pincode at DB level
        try {
            DB::table('service_areas')->insert([
                'area_id' => $areaMys->id,
                'pincode' => '060038',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('CHECK constraint must reject pincode starting with 0.');
        } catch (QueryException $e) {
            $this->assertTrue(true);
        }

        // MariaDB CHECK constraint rejects daily_capacity = 0 at DB level
        try {
            DB::table('service_areas')->insert([
                'area_id' => $areaMys->id,
                'pincode' => '570001',
                'daily_capacity' => 0,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('CHECK constraint must reject daily_capacity = 0.');
        } catch (QueryException $e) {
            $this->assertTrue(true);
        }

        // Restrictive FK prevents deleting referenced area and city
        try {
            $areaA->delete();
            $this->fail('Restrictive FK must prevent deleting area with service_areas.');
        } catch (QueryException $e) {
            $this->assertTrue(true);
        }

        try {
            $bengaluru->delete();
            $this->fail('Restrictive FK must prevent deleting city with areas.');
        } catch (QueryException $e) {
            $this->assertTrue(true);
        }
    }

    public function test_shared_serviceability_query_and_null_charge_and_capacity_semantics(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $cityService = app(CityService::class);
        $areaService = app(AreaService::class);
        $serviceAreaService = app(ServiceAreaService::class);

        $city = $cityService->create($admin, 'Shivamogga');
        $area = $areaService->create($admin, $city, 'Vidyanagar', 'ವಿದ್ಯಾನಗರ');

        $saDefaultCharge = $serviceAreaService->create($admin, $area, [
            'pincode' => '577201',
            'delivery_charge_paise' => null,
            'daily_capacity' => null,
        ]);

        $saFreeDelivery = $serviceAreaService->create($admin, $area, [
            'pincode' => '577204',
            'delivery_charge_paise' => 0,
            'daily_capacity' => 120,
        ]);

        // Charge and capacity semantics
        $nullCharge = ServiceabilityQuery::resolveDeliveryCharge($saDefaultCharge);
        $this->assertNull($nullCharge['amount_paise']);
        $this->assertFalse($nullCharge['is_free']);
        $this->assertFalse($nullCharge['is_configured']);
        $this->assertSame('Uses Settings default (not configured yet)', $nullCharge['label']);
        $this->assertSame('Unlimited', $saDefaultCharge->formattedCapacity());

        $freeCharge = ServiceabilityQuery::resolveDeliveryCharge($saFreeDelivery);
        $this->assertSame(0, $freeCharge['amount_paise']);
        $this->assertTrue($freeCharge['is_free']);
        $this->assertTrue($freeCharge['is_configured']);
        $this->assertSame('₹0.00 (Free Delivery)', $freeCharge['label']);
        $this->assertSame('120 / day', $saFreeDelivery->formattedCapacity());

        // Service validation rejects leading zero and zero capacity
        try {
            $serviceAreaService->create($admin, $area, ['pincode' => '077201']);
            $this->fail('Leading-zero pincode must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('pincode', $e->errors());
        }

        try {
            $serviceAreaService->create($admin, $area, ['pincode' => '577209', 'daily_capacity' => 0]);
            $this->fail('Zero capacity must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('daily_capacity', $e->errors());
        }

        // All 3 active -> serviceable
        $this->assertTrue($saDefaultCharge->isServiceable());
        $this->assertSame(2, ServiceArea::serviceable()->count());
        $this->assertSame(1, City::withServiceableAreas()->count());

        // Deactivating parent Area invalidates serviceability without touching child is_active
        $areaService->deactivate($admin, $area, 'Area paused');
        $this->assertTrue($saDefaultCharge->fresh()->is_active);
        $this->assertFalse($saDefaultCharge->fresh()->isServiceable());
        $this->assertSame(0, ServiceArea::serviceable()->count());
        $this->assertSame(0, City::withServiceableAreas()->count());

        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'area.deactivated',
            'subject_id' => $area->id,
            'reason' => 'Area paused',
        ]);

        // Reactivating area restores serviceability; deactivating City invalidates again
        $areaService->activate($admin, $area->fresh());
        $this->assertTrue($saDefaultCharge->fresh()->isServiceable());

        $cityService->deactivate($admin, $city->fresh(), 'Regional storm halt');
        $this->assertFalse($saDefaultCharge->fresh()->isServiceable());
        $this->assertSame(0, ServiceArea::serviceable()->count());

        $cityAudit = AdminAuditLog::where('action', 'city.deactivated')
            ->where('subject_id', $city->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(1, $cityAudit->new_state['affected_areas_count']);
        $this->assertSame(2, $cityAudit->new_state['affected_service_areas_count']);
        $this->assertSame(0, $cityAudit->new_state['affected_customer_addresses_count']);
        $this->assertSame('Regional storm halt', $cityAudit->reason);
    }

    public function test_livewire_crud_deactivation_impact_pincode_tool_and_authorization(): void
    {
        $superAdmin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $superAdmin->assignRole(AdminRole::SuperAdmin->value);

        $support = User::factory()->create(['account_status' => AccountStatus::Active]);
        $support->assignRole(AdminRole::SupportStaff->value);

        $packing = User::factory()->create(['account_status' => AccountStatus::Active]);
        $packing->assignRole(AdminRole::PackingStaff->value);

        $customer = User::factory()->create(['account_status' => AccountStatus::Active]);
        $customer->assignRole(CustomerRole::Customer->value);

        // Route authorization boundaries
        $this->actingAs($customer)->get(route('admin.service-areas.index'))->assertForbidden();
        $this->actingAs($packing)->get(route('admin.service-areas.index'))->assertForbidden();
        $this->actingAs($packing)->get(route('admin.service-areas.pincode-test'))->assertForbidden();
        $this->actingAs($support)->get(route('admin.service-areas.index'))->assertOk();
        $this->actingAs($support)->get(route('admin.service-areas.pincode-test'))->assertOk();
        $this->actingAs($superAdmin)->get(route('admin.service-areas.cities'))->assertOk();
        $this->actingAs($superAdmin)->get(route('admin.service-areas.areas'))->assertOk();

        // Support Staff cannot create, update, activate, or deactivate via Livewire
        Livewire::actingAs($support)
            ->test(CitiesIndex::class)
            ->call('openCreateModal')
            ->assertForbidden();

        // Admin / Super Admin CRUD through Livewire screens (testing Super Admin via Gate::before)
        Livewire::actingAs($superAdmin)
            ->test(CitiesIndex::class)
            ->call('openCreateModal')
            ->set('name', 'Bengaluru')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Bengaluru');

        $city = City::where('name', 'Bengaluru')->firstOrFail();

        Livewire::actingAs($superAdmin)
            ->test(AreasIndex::class)
            ->call('openCreateModal')
            ->set('city_id', $city->id)
            ->set('name', 'Koramangala')
            ->set('name_kn', 'ಕೋರಮಂಗಲ')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Koramangala');

        $area1 = Area::where('name', 'Koramangala')->firstOrFail();

        $area2 = app(AreaService::class)->create($superAdmin, $city, 'HSR Layout');

        // Configure shared pincode 560034 under two areas: one active with charge, one inactive
        Livewire::actingAs($superAdmin)
            ->test(ServiceAreasIndex::class)
            ->call('openCreateModal')
            ->set('selectedCityId', $city->id)
            ->set('area_id', $area1->id)
            ->set('pincode', '560034')
            ->set('charge_rupees', '35.50')
            ->set('daily_capacity', '80')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('560034')
            ->assertSee('₹35.50')
            ->assertSee('80 / day');

        $sa1 = ServiceArea::where('area_id', $area1->id)->where('pincode', '560034')->firstOrFail();

        // Edit charge & capacity and assert separate audit logs
        Livewire::actingAs($superAdmin)
            ->test(ServiceAreasIndex::class)
            ->call('openEditModal', $sa1->id)
            ->set('charge_rupees', '0')
            ->set('daily_capacity', '')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('₹0.00 (Free Delivery)')
            ->assertSee('Unlimited');

        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'service_area.delivery_charge_changed', 'subject_id' => $sa1->id]);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'service_area.capacity_changed', 'subject_id' => $sa1->id]);

        // Second area on same pincode, deactivated via confirmation flow
        $sa2 = app(ServiceAreaService::class)->create($superAdmin, $area2, [
            'pincode' => '560034',
            'delivery_charge_paise' => null,
            'daily_capacity' => 25,
        ]);

        Livewire::actingAs($superAdmin)
            ->test(ServiceAreasIndex::class)
            ->call('prepareDeactivate', $sa2->id)
            ->assertDispatched('open-modal', name: 'confirm-service-area-deactivation')
            ->set('deactivateReason', 'Hub capacity shift')
            ->call('confirmDeactivate')
            ->assertDispatched('close-modal', name: 'confirm-service-area-deactivation');

        $this->assertFalse($sa2->fresh()->is_active);
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'service_area.deactivated',
            'subject_id' => $sa2->id,
            'reason' => 'Hub capacity shift',
        ]);

        // Pincode Test Tool lists BOTH matching areas with distinct active & charge states
        Livewire::actingAs($support)
            ->test(PincodeTester::class)
            ->set('pincode', '560034')
            ->call('runTest')
            ->assertHasNoErrors()
            ->assertSee('2 configured areas found')
            ->assertSee('Koramangala')
            ->assertSee('HSR Layout')
            ->assertSee('₹0.00 (Free Delivery)')
            ->assertSee('Uses Settings default (not configured yet)')
            ->assertSee('Serviceable')
            ->assertSee('Not Serviceable')
            ->set('pincode', '599999')
            ->call('runTest')
            ->assertSee('Unknown Pincode (599999)')
            ->set('pincode', '012345')
            ->call('runTest')
            ->assertHasErrors(['pincode']);

        // Unauthorized service call check
        $this->expectException(AuthorizationException::class);
        app(ServiceAreaService::class)->create($support, $area1, ['pincode' => '560095']);
    }

    public function test_transaction_rolls_back_on_service_error_leaving_no_partial_audit(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $city = app(CityService::class)->create($admin, 'Hubballi');
        $area = app(AreaService::class)->create($admin, $city, 'Vidyanagar');
        $sa = app(ServiceAreaService::class)->create($admin, $area, ['pincode' => '580021']);

        $auditCountBefore = AdminAuditLog::count();

        try {
            app(ServiceAreaService::class)->create($admin, $area, ['pincode' => '580021']);
            $this->fail('Duplicate pincode should fail validation.');
        } catch (ValidationException $e) {
            $this->assertSame($auditCountBefore, AdminAuditLog::count());
        }

        // Row-locked deactivation runs cleanly under InnoDB transaction
        app(ServiceAreaService::class)->deactivate($admin, $sa, 'Tx test');
        $this->assertFalse($sa->fresh()->is_active);
        $this->assertSame($auditCountBefore + 1, AdminAuditLog::count());
    }
}
