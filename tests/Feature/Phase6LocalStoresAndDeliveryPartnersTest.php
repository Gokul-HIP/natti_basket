<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\PartnerAvailabilityStatus;
use App\Enums\StorePartnerAssignmentMode;
use App\Enums\VehicleType;
use App\Livewire\Admin\PartnerWorkspace\Dashboard as PartnerWorkspaceDashboard;
use App\Livewire\Admin\Roles\Show as RolesShow;
use App\Models\Area;
use App\Models\City;
use App\Models\LocalStore;
use App\Models\LocalStoreDeliveryPartner;
use App\Models\ServiceArea;
use App\Models\User;
use App\Services\AssignmentEligibilityService;
use App\Services\DeliveryPartnerService;
use App\Services\LocalStoreService;
use App\Services\StoreStaffService;
use App\Support\AdminNavigation;
use App\Support\PermissionRegistry;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase6LocalStoresAndDeliveryPartnersTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private User $admin;

    private User $deliveryManager;

    private City $cityA;

    private City $cityB;

    private Area $areaA1;

    private Area $areaA2;

    private Area $areaB1;

    private ServiceArea $saA1;

    private ServiceArea $saA2;

    private ServiceArea $saInactive;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->superAdmin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->superAdmin->assignRole(AdminRole::SuperAdmin->value);

        $this->admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->admin->assignRole(AdminRole::Admin->value);

        $this->deliveryManager = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->deliveryManager->assignRole(AdminRole::DeliveryManager->value);

        $this->cityA = City::create([
            'name' => 'Bengaluru',
            'state' => 'Karnataka',
            'country_code' => 'IN',
            'is_active' => true,
        ]);

        $this->cityB = City::create([
            'name' => 'Mysuru',
            'state' => 'Karnataka',
            'country_code' => 'IN',
            'is_active' => true,
        ]);

        $this->areaA1 = Area::create([
            'city_id' => $this->cityA->id,
            'name' => 'Indiranagar',
            'is_active' => true,
        ]);

        $this->areaA2 = Area::create([
            'city_id' => $this->cityA->id,
            'name' => 'Koramangala',
            'is_active' => true,
        ]);

        $this->areaB1 = Area::create([
            'city_id' => $this->cityB->id,
            'name' => 'Vijayanagar',
            'is_active' => true,
        ]);

        $this->saA1 = ServiceArea::create([
            'area_id' => $this->areaA1->id,
            'name' => 'Indiranagar 100ft',
            'pincode' => '560038',
            'is_active' => true,
        ]);

        $this->saA2 = ServiceArea::create([
            'area_id' => $this->areaA2->id,
            'name' => 'Koramangala 4th Block',
            'pincode' => '560034',
            'is_active' => true,
        ]);

        $this->saInactive = ServiceArea::create([
            'area_id' => $this->areaA1->id,
            'name' => 'Indiranagar Inactive',
            'pincode' => '560008',
            'is_active' => false,
        ]);
    }

    public function test_local_store_crud_generates_unique_codes_enforces_city_area_match_and_defaults(): void
    {
        $this->actingAs($this->admin);
        $service = app(LocalStoreService::class);

        // Mismatched city & area rejected server-side
        try {
            $service->create($this->admin, [
                'name' => 'Bad Store',
                'contact_person' => 'Bad Contact',
                'mobile_number' => '9876543210',
                'email' => 'bad@naatibasket.test',
                'address' => '12 Main Rd',
                'city_id' => $this->cityA->id,
                'area_id' => $this->areaB1->id, // belongs to cityB
            ]);
            $this->fail('Expected ValidationException for mismatched city and area.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('area_id', $e->errors());
        }

        $store1 = $service->create($this->admin, [
            'name' => 'Naati Indiranagar Hub',
            'contact_person' => 'Hub Lead 1',
            'mobile_number' => '9876543210',
            'email' => 'indiranagar@naatibasket.test',
            'address' => '100 Feet Road',
            'city_id' => $this->cityA->id,
            'area_id' => $this->areaA1->id,
        ], [$this->saA1->id]);

        $store2 = $service->create($this->admin, [
            'name' => 'Naati Koramangala Hub',
            'contact_person' => 'Hub Lead 2',
            'mobile_number' => '9876543211',
            'email' => 'koramangala@naatibasket.test',
            'address' => '80 Feet Road',
            'city_id' => $this->cityA->id,
            'area_id' => $this->areaA2->id,
        ]);

        $this->assertMatchesRegularExpression('/^NB-STR-\d{4}$/', $store1->store_code);
        $this->assertMatchesRegularExpression('/^NB-STR-\d{4}$/', $store2->store_code);
        $this->assertSame((int) substr($store1->store_code, -4) + 1, (int) substr($store2->store_code, -4));
        $this->assertFalse($store1->auto_assign_enabled);
        $this->assertSame(StorePartnerAssignmentMode::Manual, $store1->partner_assignment_mode);
        $this->assertTrue($store1->is_active);
        $this->assertSame([$this->saA1->id], $store1->serviceAreas->pluck('id')->all());

        // Audit logs recorded
        $this->assertDatabaseHas('admin_audit_logs', [
            'actor_id' => $this->admin->id,
            'action' => 'local_store.created',
            'subject_type' => LocalStore::class,
            'subject_id' => $store1->id,
        ]);
    }

    public function test_local_store_manager_is_strictly_scoped_to_assigned_store_while_admin_and_delivery_manager_are_global(): void
    {
        $storeService = app(LocalStoreService::class);
        $staffService = app(StoreStaffService::class);

        $storeA = $storeService->create($this->admin, [
            'name' => 'Store A',
            'contact_person' => 'Contact A',
            'mobile_number' => '9876500001',
            'email' => 'storea@naatibasket.test',
            'address' => '100 Ft Rd',
            'city_id' => $this->cityA->id,
            'area_id' => $this->areaA1->id,
        ]);

        $storeB = $storeService->create($this->admin, [
            'name' => 'Store B',
            'contact_person' => 'Contact B',
            'mobile_number' => '9876500002',
            'email' => 'storeb@naatibasket.test',
            'address' => '80 Ft Rd',
            'city_id' => $this->cityA->id,
            'area_id' => $this->areaA2->id,
        ]);

        $managerA = $staffService->create($this->admin, $storeA, [
            'name' => 'Store A Manager',
            'email' => 'managera@naatibasket.test',
            'mobile_number' => '9988776655',
            'password' => 'SecretPass123!',
            'designation' => 'Store Lead',
        ]);

        $this->assertTrue($managerA->hasRole(AdminRole::LocalStoreManager->value));
        $this->assertSame($storeA->id, $managerA->staffProfile->assigned_store_id);

        // Manager A can view Store A routes (index, show, partners, orders), but not manage-staff
        $this->actingAs($managerA)->get(route('admin.local-stores.index'))->assertOk();
        $this->actingAs($managerA)->get(route('admin.local-stores.show', $storeA))->assertOk();
        $this->actingAs($managerA)->get(route('admin.local-stores.staff', $storeA))->assertForbidden();
        $this->actingAs($managerA)->get(route('admin.local-stores.partners', $storeA))->assertOk();
        $this->actingAs($managerA)->get(route('admin.local-stores.orders', $storeA))->assertOk();

        // Manager A is FORBIDDEN on Store B routes & cannot create stores
        $this->actingAs($managerA)->get(route('admin.local-stores.show', $storeB))->assertForbidden();
        $this->actingAs($managerA)->get(route('admin.local-stores.staff', $storeB))->assertForbidden();
        $this->actingAs($managerA)->get(route('admin.local-stores.partners', $storeB))->assertForbidden();
        $this->actingAs($managerA)->get(route('admin.local-stores.orders', $storeB))->assertForbidden();
        $this->actingAs($managerA)->get(route('admin.local-stores.create'))->assertForbidden();

        // Admin & DeliveryManager can access BOTH Store A and Store B without assigned_store_id
        $this->actingAs($this->admin)->get(route('admin.local-stores.show', $storeA))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.local-stores.show', $storeB))->assertOk();
        $this->actingAs($this->deliveryManager)->get(route('admin.local-stores.show', $storeA))->assertOk();
        $this->actingAs($this->deliveryManager)->get(route('admin.local-stores.show', $storeB))->assertOk();

        // Customer is completely forbidden
        $customer = User::factory()->create(['account_status' => AccountStatus::Active]);
        $customer->assignRole(CustomerRole::Customer->value);
        $this->actingAs($customer)->get(route('admin.local-stores.index'))->assertForbidden();
    }

    public function test_delivery_partner_deactivation_does_not_disable_global_user_account(): void
    {
        $partnerService = app(DeliveryPartnerService::class);

        $partner = $partnerService->create($this->admin, [
            'name' => 'Raju Rider',
            'email' => 'raju@naatibasket.test',
            'mobile_number' => '9900112233',
            'password' => 'RiderPass123!',
            'vehicle_type' => VehicleType::Scooter->value,
            'vehicle_registration_number' => 'KA01AB1234',
            'joining_date' => '2026-12-01',
        ], [$this->saA1->id]);

        $this->assertMatchesRegularExpression('/^NB-DLP-\d{4}$/', $partner->partner_code);
        $this->assertTrue($partner->is_active);
        $this->assertFalse($partner->auto_assign_enabled);
        $this->assertSame(PartnerAvailabilityStatus::Unavailable, $partner->availability_status);
        $this->assertSame(AccountStatus::Active, $partner->user->account_status);

        // Make available
        $partner = $partnerService->updateAvailability($this->admin, $partner, PartnerAvailabilityStatus::Available->value);
        $this->assertSame(PartnerAvailabilityStatus::Available, $partner->availability_status);

        // Deactivate partner profile
        $partner = $partnerService->toggleStatus($this->admin, $partner, false);
        $partner->refresh();
        $partner->user->refresh();

        $this->assertFalse($partner->is_active);
        $this->assertSame(PartnerAvailabilityStatus::Unavailable, $partner->availability_status);
        // CRITICAL: global users.account_status MUST remain Active
        $this->assertSame(AccountStatus::Active, $partner->user->account_status);

        // Inactive partner cannot become available
        try {
            $partnerService->updateAvailability($this->admin, $partner, PartnerAvailabilityStatus::Available->value);
            $this->fail('Expected ValidationException when setting inactive partner to available.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('availability_status', $e->errors());
        }
    }

    public function test_partner_relinking_requires_explicit_unlink_and_preserves_history_coverage_and_auto_assign(): void
    {
        $storeService = app(LocalStoreService::class);
        $partnerService = app(DeliveryPartnerService::class);

        $storeA = $storeService->create($this->admin, [
            'name' => 'Store A',
            'contact_person' => 'Contact A',
            'mobile_number' => '9876500001',
            'email' => 'storea@naatibasket.test',
            'address' => '100 Ft Rd',
            'city_id' => $this->cityA->id,
            'area_id' => $this->areaA1->id,
        ]);

        $storeB = $storeService->create($this->admin, [
            'name' => 'Store B',
            'contact_person' => 'Contact B',
            'mobile_number' => '9876500002',
            'email' => 'storeb@naatibasket.test',
            'address' => '80 Ft Rd',
            'city_id' => $this->cityA->id,
            'area_id' => $this->areaA2->id,
        ]);

        $partner = $partnerService->create($this->admin, [
            'name' => 'Suresh Rider',
            'email' => 'suresh@naatibasket.test',
            'mobile_number' => '9900112244',
            'password' => 'RiderPass123!',
            'vehicle_type' => VehicleType::Motorcycle->value,
            'vehicle_registration_number' => 'KA03XY9988',
            'auto_assign_enabled' => true,
        ], [$this->saA1->id, $this->saA2->id], $storeA->id);

        // Attempting to link to Store B while actively linked to Store A MUST fail with ValidationException
        try {
            $partnerService->linkToStore($this->admin, $storeB, $partner);
            $this->fail('Expected ValidationException when linking already-linked partner to Store B.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('partner', $e->errors());
        }

        // Partner remains active, linked to Store A, with coverage & auto_assign_enabled untouched
        $partner->refresh();
        $this->assertTrue($partner->is_active);
        $this->assertTrue($partner->auto_assign_enabled);
        $this->assertSame($storeA->id, $partner->activeStoreLink->local_store_id);

        // Explicit unlink from Store A
        $unlinked = $partnerService->unlinkFromStore($this->admin, $storeA, $partner, 'Transferred to Koramangala hub');
        $this->assertFalse($unlinked->is_active);
        $this->assertNotNull($unlinked->unlinked_at);
        $this->assertSame($this->admin->id, $unlinked->unlinked_by);
        $this->assertSame('Transferred to Koramangala hub', $unlinked->unlink_reason);

        // Coverage and independent auto_assign_enabled preserved
        $partner = $partner->fresh(['serviceAreas', 'activeStoreLink']);
        $this->assertTrue($partner->is_active);
        $this->assertTrue($partner->auto_assign_enabled);
        $this->assertCount(2, $partner->serviceAreas);
        $this->assertNull($partner->activeStoreLink);

        // Now link to Store B succeeds
        $linkB = $partnerService->linkToStore($this->admin, $storeB, $partner);
        $this->assertTrue($linkB->is_active);
        $this->assertSame($storeB->id, $linkB->local_store_id);

        // Both historical Store A row and active Store B row exist
        $this->assertSame(2, LocalStoreDeliveryPartner::where('delivery_partner_id', $partner->id)->count());
    }

    public function test_assignment_eligibility_workflows_a_b_c_d1_d2(): void
    {
        $storeService = app(LocalStoreService::class);
        $partnerService = app(DeliveryPartnerService::class);
        $eligibility = app(AssignmentEligibilityService::class);

        // Store A: auto_assign_enabled = true, mode = automatic, covers saA1 & saA2
        $storeA = $storeService->create($this->admin, [
            'name' => 'Auto Store',
            'contact_person' => 'Auto Contact',
            'mobile_number' => '9876500010',
            'email' => 'autostore@naatibasket.test',
            'address' => '100 Ft Rd',
            'city_id' => $this->cityA->id,
            'area_id' => $this->areaA1->id,
            'auto_assign_enabled' => true,
            'partner_assignment_mode' => StorePartnerAssignmentMode::Automatic->value,
        ], [$this->saA1->id, $this->saA2->id]);

        // Store B: manual mode, auto_assign_enabled = false
        $storeB = $storeService->create($this->admin, [
            'name' => 'Manual Store',
            'contact_person' => 'Manual Contact',
            'mobile_number' => '9876500011',
            'email' => 'manualstore@naatibasket.test',
            'address' => '80 Ft Rd',
            'city_id' => $this->cityA->id,
            'area_id' => $this->areaA2->id,
        ], [$this->saA1->id]);

        // Independent eligible partner for saA1
        $indPartner = $partnerService->create($this->admin, [
            'name' => 'Independent Eligible',
            'email' => 'ind1@naatibasket.test',
            'mobile_number' => '9911000001',
            'password' => 'RiderPass123!',
            'vehicle_type' => VehicleType::Scooter->value,
            'vehicle_registration_number' => 'KA01IND01',
            'auto_assign_enabled' => true,
        ], [$this->saA1->id]);
        $indPartner = $partnerService->updateAvailability($this->admin, $indPartner, PartnerAvailabilityStatus::Available->value);

        // Linked to Store A, available, covers ONLY saA1 (not saA2!) -> tests intersection!
        $storePartner = $partnerService->create($this->admin, [
            'name' => 'Store A Rider',
            'email' => 'sr1@naatibasket.test',
            'mobile_number' => '9911000002',
            'password' => 'RiderPass123!',
            'vehicle_type' => VehicleType::Scooter->value,
            'vehicle_registration_number' => 'KA01STR01',
            'auto_assign_enabled' => true, // ignored while store-linked for Workflow A
        ], [$this->saA1->id], $storeA->id);
        $storePartner = $partnerService->updateAvailability($this->admin, $storePartner, PartnerAvailabilityStatus::Available->value);

        // Workflow A: only independent partner eligible on saA1; none on saA2 or inactive saInactive
        $this->assertSame([$indPartner->id], $eligibility->eligibleIndependentPartnersForAutoAssign($this->saA1)->pluck('id')->all());
        $this->assertCount(0, $eligibility->eligibleIndependentPartnersForAutoAssign($this->saA2));
        $this->assertCount(0, $eligibility->eligibleIndependentPartnersForAutoAssign($this->saInactive));

        // Workflow B: only storeA has auto_assign_enabled = true
        $this->assertSame([$storeA->id], $eligibility->eligibleStoresForAutoAssign($this->saA1)->pluck('id')->all());

        // Workflow C (store ∩ partner intersection): storeA covers saA1 & saA2, storePartner covers only saA1
        $this->assertSame([$storePartner->id], $eligibility->eligiblePartnersForStore($storeA, $this->saA1)->pluck('id')->all());
        $this->assertCount(0, $eligibility->eligiblePartnersForStore($storeA, $this->saA2));

        // Workflow D1: automatic selection returns storePartner for storeA/saA1, null for storeA/saA2, null for manual storeB
        $this->assertSame($storePartner->id, $eligibility->selectAutomaticPartnerForStore($storeA, $this->saA1)?->id);
        $this->assertNull($eligibility->selectAutomaticPartnerForStore($storeA, $this->saA2));
        $this->assertNull($eligibility->selectAutomaticPartnerForStore($storeB, $this->saA1));

        // Workflow D2: manual eligibility checks
        $this->assertTrue($eligibility->isPartnerEligibleForManualAssignment($storePartner, $this->saA1, $storeA));
        $this->assertFalse($eligibility->isPartnerEligibleForManualAssignment($storePartner, $this->saA2, $storeA));
        $this->assertFalse($eligibility->isPartnerEligibleForManualAssignment($indPartner, $this->saA1, $storeA));
        $this->assertTrue($eligibility->isPartnerEligibleForManualAssignment($indPartner, $this->saA1, null));
    }

    public function test_delivery_partner_workspace_is_isolated_to_own_partner_only(): void
    {
        $partnerService = app(DeliveryPartnerService::class);

        $partnerA = $partnerService->create($this->admin, [
            'name' => 'Workspace Partner A',
            'email' => 'wpa@naatibasket.test',
            'mobile_number' => '9922000001',
            'password' => 'RiderPass123!',
            'vehicle_type' => VehicleType::Scooter->value,
            'vehicle_registration_number' => 'KA01WP01',
        ], [$this->saA1->id]);

        // Partner can access workspace routes & toggle own availability
        $this->actingAs($partnerA->user)->get(route('admin.partner.dashboard'))->assertOk();
        $this->actingAs($partnerA->user)->get(route('admin.partner.profile'))->assertOk();
        $this->actingAs($partnerA->user)->get(route('admin.partner.deliveries'))->assertOk();
        $this->actingAs($partnerA->user)->get(route('admin.partner.deliveries.show', 'TEST-REF'))->assertOk();
        $this->actingAs($partnerA->user)->get(route('admin.partner.history'))->assertOk();

        // Partner cannot access admin local-stores or delivery-partners CRUD routes
        $this->actingAs($partnerA->user)->get(route('admin.local-stores.index'))->assertForbidden();
        $this->actingAs($partnerA->user)->get(route('admin.delivery-partners.index'))->assertForbidden();

        // Partner can update own availability via workspace Livewire component
        Livewire::actingAs($partnerA->user)
            ->test(PartnerWorkspaceDashboard::class)
            ->set('availability_status', PartnerAvailabilityStatus::Available->value)
            ->call('updateAvailability')
            ->assertHasNoErrors();

        $this->assertSame(PartnerAvailabilityStatus::Available, $partnerA->fresh()->availability_status);

        // Admin cannot access partner workspace without a partner profile / permission
        $this->actingAs($this->admin)->get(route('admin.partner.dashboard'))->assertForbidden();
        $this->actingAs($this->deliveryManager)->get(route('admin.partner.dashboard'))->assertForbidden();
    }

    public function test_navigation_visibility_for_phase6_roles(): void
    {
        $navGroups = AdminNavigation::groups();
        $deliveryOps = collect($navGroups)->firstWhere('key', 'delivery-operations');
        $localStoresItem = collect($deliveryOps['items'])->firstWhere('label', 'Local Stores');
        $partnersItem = collect($deliveryOps['items'])->firstWhere('label', 'Delivery Partners');
        $workspaceItem = collect($deliveryOps['items'])->firstWhere('label', 'Partner Workspace');

        $store = app(LocalStoreService::class)->create($this->admin, [
            'name' => 'Nav Store',
            'contact_person' => 'Nav Contact',
            'mobile_number' => '9876500099',
            'email' => 'navstore@naatibasket.test',
            'address' => '100 Ft Rd',
            'city_id' => $this->cityA->id,
            'area_id' => $this->areaA1->id,
        ]);

        $manager = app(StoreStaffService::class)->create($this->admin, $store, [
            'name' => 'Nav Manager',
            'email' => 'navmgr@naatibasket.test',
            'mobile_number' => '9988776600',
            'password' => 'SecretPass123!',
        ]);

        $partner = app(DeliveryPartnerService::class)->create($this->admin, [
            'name' => 'Nav Partner',
            'email' => 'navpartner@naatibasket.test',
            'mobile_number' => '9988776601',
            'password' => 'SecretPass123!',
            'vehicle_type' => VehicleType::Scooter->value,
            'vehicle_registration_number' => 'KA01NAV01',
        ]);

        $this->assertTrue(AdminNavigation::isVisibleTo($this->admin, $localStoresItem));
        $this->assertTrue(AdminNavigation::isVisibleTo($this->admin, $partnersItem));
        $this->assertFalse(AdminNavigation::isVisibleTo($this->admin, $workspaceItem));

        $this->assertTrue(AdminNavigation::isVisibleTo($manager, $localStoresItem));
        $this->assertTrue(AdminNavigation::isVisibleTo($manager, $partnersItem));
        $this->assertFalse(AdminNavigation::isVisibleTo($manager, $workspaceItem));

        $this->assertFalse(AdminNavigation::isVisibleTo($partner->user, $localStoresItem));
        $this->assertFalse(AdminNavigation::isVisibleTo($partner->user, $partnersItem));
        $this->assertTrue(AdminNavigation::isVisibleTo($partner->user, $workspaceItem));
    }

    public function test_workspace_permission_registration_role_management_and_super_admin_bypass(): void
    {
        // 1. PermissionRegistry contains delivery-partners.workspace
        $this->assertContains('delivery-partners.workspace', PermissionRegistry::allNames());

        // 2. Permission exists with web guard after RoleSeeder (and idempotent re-seed)
        $this->seed(RoleSeeder::class);
        $workspacePermission = Permission::where('name', 'delivery-partners.workspace')
            ->where('guard_name', 'web')
            ->first();
        $this->assertNotNull($workspacePermission);

        // 3. Role Management page renders and saves Delivery Partner role without PermissionDoesNotExist
        $deliveryPartnerRole = Role::findByName(AdminRole::DeliveryPartner->value, 'web');
        Livewire::actingAs($this->superAdmin)
            ->test(RolesShow::class, ['role' => $deliveryPartnerRole])
            ->set('selectedPermissions', [
                'dashboard.view',
                'deliveries.view',
                'delivery-partners.workspace',
                'delivery-partners.manage-availability',
            ])
            ->call('savePermissions')
            ->assertHasNoErrors();

        $this->assertTrue($deliveryPartnerRole->fresh()->hasPermissionTo('delivery-partners.workspace'));

        // 4. Super Admin can access Partner Workspace WITHOUT direct permission grants
        $this->assertSame(0, $this->superAdmin->permissions()->count());
        $this->assertSame(0, $this->superAdmin->roles()->first()->permissions()->count());
        $this->actingAs($this->superAdmin)->get(route('admin.partner.dashboard'))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('admin.partner.profile'))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('admin.partner.deliveries'))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('admin.partner.history'))->assertOk();

        // 5 & 6. Partner A accesses own workspace, cannot access Partner B
        $partnerService = app(DeliveryPartnerService::class);
        $partnerA = $partnerService->create($this->admin, [
            'name' => 'Partner A',
            'email' => 'pa_reg@naatibasket.test',
            'mobile_number' => '9933000001',
            'password' => 'RiderPass123!',
            'vehicle_type' => VehicleType::Scooter->value,
            'vehicle_registration_number' => 'KA01PA01',
        ], [$this->saA1->id]);

        $partnerB = $partnerService->create($this->admin, [
            'name' => 'Partner B',
            'email' => 'pb_reg@naatibasket.test',
            'mobile_number' => '9933000002',
            'password' => 'RiderPass123!',
            'vehicle_type' => VehicleType::Scooter->value,
            'vehicle_registration_number' => 'KA01PB02',
        ], [$this->saA1->id]);

        $this->actingAs($partnerA->user)->get(route('admin.partner.dashboard'))->assertOk();
        $this->assertFalse(Gate::forUser($partnerA->user)->allows('accessWorkspace', $partnerB));

        // 7. Inactive partner is denied workspace access (403)
        $partnerService->toggleStatus($this->admin, $partnerA, false);
        $this->actingAs($partnerA->user->fresh())->get(route('admin.partner.dashboard'))->assertForbidden();

        // 8 & 9. Admin & DeliveryManager retain global access; LocalStoreManager stays store-scoped
        $storeA = app(LocalStoreService::class)->create($this->admin, [
            'name' => 'Scope Store A',
            'contact_person' => 'Lead A',
            'mobile_number' => '9876500101',
            'email' => 'scopea@naatibasket.test',
            'address' => '100 Ft Rd',
            'city_id' => $this->cityA->id,
            'area_id' => $this->areaA1->id,
        ]);
        $storeB = app(LocalStoreService::class)->create($this->admin, [
            'name' => 'Scope Store B',
            'contact_person' => 'Lead B',
            'mobile_number' => '9876500102',
            'email' => 'scopeb@naatibasket.test',
            'address' => '80 Ft Rd',
            'city_id' => $this->cityA->id,
            'area_id' => $this->areaA2->id,
        ]);
        $lsm = app(StoreStaffService::class)->create($this->admin, $storeA, [
            'name' => 'Scope LSM',
            'email' => 'scopelsm@naatibasket.test',
            'mobile_number' => '9988776611',
            'password' => 'SecretPass123!',
        ]);

        $this->actingAs($this->admin)->get(route('admin.local-stores.show', $storeB))->assertOk();
        $this->actingAs($this->deliveryManager)->get(route('admin.local-stores.show', $storeB))->assertOk();
        $this->actingAs($lsm)->get(route('admin.local-stores.show', $storeA))->assertOk();
        $this->actingAs($lsm)->get(route('admin.local-stores.show', $storeB))->assertForbidden();
    }
}
