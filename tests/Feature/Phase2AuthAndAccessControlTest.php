<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Livewire\Admin\Profile;
use App\Livewire\Admin\Roles\Index as RolesIndex;
use App\Livewire\Admin\Roles\Matrix as RolesMatrix;
use App\Livewire\Admin\Roles\Show as RolesShow;
use App\Livewire\Admin\Staff\Form as StaffForm;
use App\Livewire\Admin\Staff\Index as StaffIndex;
use App\Livewire\Admin\Staff\Show as StaffShow;
use App\Models\AdminAuditLog;
use App\Models\Area;
use App\Models\City;
use App\Models\LocalStore;
use App\Models\StaffProfile;
use App\Models\User;
use App\Notifications\StaffAccountInvitationNotification;
use App\Services\RoleManagementService;
use App\Services\StaffManagementService;
use App\Support\AccessScope;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase2AuthAndAccessControlTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_valid_login_records_last_login_and_invalid_login_fails(): void
    {
        $user = User::factory()->create([
            'email' => 'lead@naatibasket.com',
            'password' => 'StrongPass#123',
            'account_status' => AccountStatus::Active,
        ]);
        $user->assignRole(AdminRole::Admin->value);

        $this->post(route('login.store'), [
            'email' => 'lead@naatibasket.com',
            'password' => 'WrongPassword',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();

        $this->post(route('login.store'), [
            'email' => 'lead@naatibasket.com',
            'password' => 'StrongPass#123',
        ])->assertRedirect('/admin/dashboard');

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_login_is_rate_limited_after_five_attempts(): void
    {
        User::factory()->create([
            'email' => 'ratelimit@naatibasket.com',
            'password' => 'StrongPass#123',
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.store'), [
                'email' => 'ratelimit@naatibasket.com',
                'password' => 'WrongPassword',
            ])->assertStatus(302);
        }

        $this->post(route('login.store'), [
            'email' => 'ratelimit@naatibasket.com',
            'password' => 'WrongPassword',
        ])->assertStatus(429);
    }

    public function test_inactive_suspended_and_pending_users_cannot_authenticate(): void
    {
        $inactive = User::factory()->inactive()->create([
            'email' => 'inactive@naatibasket.com',
            'password' => 'StrongPass#123',
        ]);
        $suspended = User::factory()->suspended()->create([
            'email' => 'suspended@naatibasket.com',
            'password' => 'StrongPass#123',
        ]);
        $pending = User::factory()->pendingActivation()->create([
            'email' => 'pending@naatibasket.com',
            'password' => 'StrongPass#123',
        ]);

        foreach ([$inactive, $suspended, $pending] as $blockedUser) {
            $this->post(route('login.store'), [
                'email' => $blockedUser->email,
                'password' => 'StrongPass#123',
            ])->assertSessionHasErrors('email');

            $this->assertGuest();
        }
    }

    public function test_active_session_is_terminated_when_user_is_suspended_mid_session(): void
    {
        $user = User::factory()->create(['account_status' => AccountStatus::Active]);
        $user->assignRole(AdminRole::OrderManager->value);

        $this->actingAs($user)->get(route('admin.dashboard'))->assertOk();

        $user->update(['account_status' => AccountStatus::Suspended]);

        $this->actingAs($user)
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_pending_activation_user_becomes_active_after_completing_password_reset_link(): void
    {
        $user = User::factory()->pendingActivation()->create([
            'email' => 'newstaff@naatibasket.com',
        ]);

        $token = Password::createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'newstaff@naatibasket.com',
            'password' => 'BrandNewPass#2026',
            'password_confirmation' => 'BrandNewPass#2026',
        ])->assertRedirect(route('login'));

        $fresh = $user->fresh();
        $this->assertSame(AccountStatus::Active, $fresh->account_status);
        $this->assertNotNull($fresh->password_changed_at);
        $this->assertTrue(Hash::check('BrandNewPass#2026', $fresh->password));
    }

    public function test_authorized_admin_can_create_edit_suspend_activate_and_reset_staff(): void
    {
        Notification::fake();

        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        Livewire::actingAs($admin)
            ->test(StaffForm::class)
            ->set('name', 'Kavya Gowda')
            ->set('email', 'kavya@naatibasket.com')
            ->set('mobile_number', '+919845012345')
            ->set('employee_code', 'NB-EMP-101')
            ->set('designation', 'Hub Operations Lead')
            ->set('department', 'Fulfillment')
            ->set('joining_date', '2026-12-01')
            ->set('role', AdminRole::OrderManager->value)
            ->set('account_status', AccountStatus::PendingActivation->value)
            ->call('save')
            ->assertRedirect(route('admin.staff.index'));

        $created = User::where('email', 'kavya@naatibasket.com')->firstOrFail();
        $this->assertTrue($created->hasRole(AdminRole::OrderManager->value));
        $this->assertSame('NB-EMP-101', $created->staffProfile?->employee_code);
        $this->assertSame(AccountStatus::PendingActivation, $created->account_status);

        Notification::assertSentTo($created, StaffAccountInvitationNotification::class);

        $audit = AdminAuditLog::where('action', 'staff.created')->where('subject_id', $created->id)->first();
        $this->assertNotNull($audit);
        $this->assertArrayNotHasKey('password', $audit->new_state ?? []);

        // Duplicate email and duplicate employee code rejected
        Livewire::actingAs($admin)
            ->test(StaffForm::class)
            ->set('name', 'Duplicate Test')
            ->set('email', 'kavya@naatibasket.com')
            ->set('mobile_number', '+919845099999')
            ->set('employee_code', 'NB-EMP-101')
            ->set('designation', 'Staff')
            ->set('department', 'Ops')
            ->set('role', AdminRole::PackingStaff->value)
            ->set('account_status', AccountStatus::Active->value)
            ->call('save')
            ->assertHasErrors(['email', 'employee_code']);

        // Update staff via Livewire form
        Livewire::actingAs($admin)
            ->test(StaffForm::class, ['user' => $created])
            ->set('designation', 'Senior Hub Lead')
            ->set('account_status', AccountStatus::Active->value)
            ->call('save')
            ->assertRedirect(route('admin.staff.show', $created));

        $this->assertSame('Senior Hub Lead', $created->fresh()->staffProfile?->designation);
        $this->assertSame(AccountStatus::Active, $created->fresh()->account_status);

        // Suspend and re-activate via Staff Show
        Livewire::actingAs($admin)
            ->test(StaffShow::class, ['user' => $created])
            ->call('changeStatus', AccountStatus::Suspended->value);

        $this->assertSame(AccountStatus::Suspended, $created->fresh()->account_status);

        Livewire::actingAs($admin)
            ->test(StaffShow::class, ['user' => $created])
            ->call('changeStatus', AccountStatus::Active->value)
            ->call('sendPasswordReset');

        $this->assertSame(AccountStatus::Active, $created->fresh()->account_status);
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'staff.password_reset_initiated',
            'subject_id' => $created->id,
        ]);
    }

    public function test_unauthorized_user_cannot_access_staff_routes_or_actions(): void
    {
        $packingStaff = User::factory()->create(['account_status' => AccountStatus::Active]);
        $packingStaff->assignRole(AdminRole::PackingStaff->value);

        $this->actingAs($packingStaff)->get(route('admin.staff.index'))->assertForbidden();
        $this->actingAs($packingStaff)->get(route('admin.staff.create'))->assertForbidden();
        $this->actingAs($packingStaff)->get(route('admin.roles.index'))->assertForbidden();
        $this->actingAs($packingStaff)->get(route('admin.roles.matrix'))->assertForbidden();
        $this->actingAs($packingStaff)->get(route('admin.audit-logs.index'))->assertForbidden();

        $this->expectException(AuthorizationException::class);

        app(StaffManagementService::class)->createStaff($packingStaff, [
            'name' => 'Unauthorized Attempt',
            'email' => 'unauth@naatibasket.com',
            'mobile_number' => '+919900112233',
            'employee_code' => 'NB-999',
            'designation' => 'Packer',
            'department' => 'Hub',
            'role' => AdminRole::PackingStaff->value,
        ]);
    }

    public function test_ordinary_admin_cannot_assign_super_admin_or_protect_last_super_admin(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $superAdmin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $superAdmin->assignRole(AdminRole::SuperAdmin->value);

        $target = User::factory()->create(['account_status' => AccountStatus::Active]);
        $target->assignRole(AdminRole::OrderManager->value);

        // Ordinary admin cannot assign Super Admin role
        try {
            app(StaffManagementService::class)->updateStaff($admin, $target, [
                'name' => $target->name,
                'email' => $target->email,
                'mobile_number' => $target->mobile_number ?? '+919800000001',
                'employee_code' => 'NB-EMP-200',
                'designation' => 'Manager',
                'department' => 'Ops',
                'joining_date' => '2026-12-01',
                'role' => AdminRole::SuperAdmin->value,
                'account_status' => AccountStatus::Active->value,
            ]);
            $this->fail('Expected AuthorizationException when ordinary admin assigns Super Admin.');
        } catch (AuthorizationException $e) {
            $this->assertTrue(true);
        }

        // Last active Super Admin cannot be demoted even by themselves
        try {
            app(StaffManagementService::class)->updateStaff($superAdmin, $superAdmin, [
                'name' => $superAdmin->name,
                'email' => $superAdmin->email,
                'mobile_number' => $superAdmin->mobile_number ?? '+919800000002',
                'employee_code' => 'NB-EMP-001',
                'designation' => 'Root',
                'department' => 'Platform',
                'joining_date' => '2026-12-01',
                'role' => AdminRole::Admin->value,
                'account_status' => AccountStatus::Active->value,
            ]);
            $this->fail('Expected ValidationException when demoting last active Super Admin.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('role', $e->errors());
        }
    }

    public function test_role_management_and_permission_matrix_enforce_scope_and_canonical_protection(): void
    {
        $superAdmin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $superAdmin->assignRole(AdminRole::SuperAdmin->value);

        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        // Super Admin creates custom role and assigns permissions via matrix
        Livewire::actingAs($superAdmin)
            ->test(RolesIndex::class)
            ->set('newRoleName', 'Quality Inspector')
            ->call('createRole');

        $customRole = Role::findByName('Quality Inspector', 'web');

        Livewire::actingAs($superAdmin)
            ->test(RolesShow::class, ['role' => $customRole])
            ->set('selectedPermissions', ['dashboard.view', 'products.view'])
            ->call('savePermissions');

        $this->assertTrue($customRole->fresh()->hasPermissionTo('products.view'));

        // Toggle via Matrix
        Livewire::actingAs($superAdmin)
            ->test(RolesMatrix::class)
            ->call('togglePermission', $customRole->id, 'inventory.view');

        $this->assertTrue($customRole->fresh()->hasPermissionTo('inventory.view'));

        // Ordinary admin cannot grant permissions outside their scope (e.g., roles.assign-permissions or refunds.approve)
        $roleService = app(RoleManagementService::class);
        $adminRole = Role::findByName(AdminRole::Admin->value, 'web');
        $adminRole->givePermissionTo('roles.assign-permissions');

        $this->expectException(AuthorizationException::class);
        $roleService->syncPermissions($admin, $customRole, ['refunds.approve']);
    }

    public function test_canonical_roles_and_assigned_roles_cannot_be_deleted(): void
    {
        $superAdmin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $superAdmin->assignRole(AdminRole::SuperAdmin->value);

        $canonical = Role::findByName(AdminRole::OrderManager->value, 'web');

        try {
            app(RoleManagementService::class)->deleteRole($superAdmin, $canonical);
            $this->fail('Canonical role deletion should be forbidden.');
        } catch (AuthorizationException $e) {
            $this->assertTrue(true);
        }

        $custom = app(RoleManagementService::class)->createRole($superAdmin, 'Temp Role');
        $staff = User::factory()->create();
        $staff->assignRole($custom);

        try {
            app(RoleManagementService::class)->deleteRole($superAdmin, $custom);
            $this->fail('Assigned custom role deletion should fail validation.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('role', $e->errors());
        }

        $staff->removeRole($custom);
        app(RoleManagementService::class)->deleteRole($superAdmin, $custom);
        $this->assertDatabaseMissing('roles', ['id' => $custom->id]);
    }

    public function test_user_can_update_own_profile_and_password_without_privilege_escalation(): void
    {
        $user = User::factory()->create([
            'name' => 'Original Staff',
            'email' => 'self@naatibasket.com',
            'password' => 'CurrentPass#123',
            'account_status' => AccountStatus::Active,
        ]);
        $user->assignRole(AdminRole::SupportStaff->value);
        StaffProfile::create([
            'user_id' => $user->id,
            'employee_code' => 'NB-SUP-01',
            'designation' => 'Support Executive',
            'department' => 'Customer Care',
        ]);

        Livewire::actingAs($user)
            ->test(Profile::class)
            ->set('name', 'Updated Staff Name')
            ->set('address', 'Bengaluru Hub')
            ->call('updateProfile')
            ->set('current_password', 'CurrentPass#123')
            ->set('password', 'UpdatedPass#456')
            ->set('password_confirmation', 'UpdatedPass#456')
            ->call('updatePassword');

        $fresh = $user->fresh(['staffProfile', 'roles']);
        $this->assertSame('Updated Staff Name', $fresh->name);
        $this->assertSame('Bengaluru Hub', $fresh->staffProfile?->address);
        $this->assertTrue(Hash::check('UpdatedPass#456', $fresh->password));
        // Role, employee code, and account status remain intact
        $this->assertSame(AdminRole::SupportStaff->value, $fresh->getRoleNames()->first());
        $this->assertSame('NB-SUP-01', $fresh->staffProfile?->employee_code);
        $this->assertSame(AccountStatus::Active, $fresh->account_status);
    }

    public function test_staff_listing_audit_logs_and_data_scope_foundation_work(): void
    {
        $superAdmin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $superAdmin->assignRole(AdminRole::SuperAdmin->value);

        $city = City::create([
            'name' => 'Bengaluru',
            'state' => 'Karnataka',
            'country_code' => 'IN',
            'is_active' => true,
        ]);
        $area = Area::create([
            'city_id' => $city->id,
            'name' => 'Indiranagar',
            'is_active' => true,
        ]);
        $store = LocalStore::create([
            'store_code' => 'NB-STR-9042',
            'name' => 'Retail Hub 42',
            'contact_person' => 'Store Lead',
            'mobile_number' => '9876543210',
            'address' => '100 Feet Road',
            'city_id' => $city->id,
            'area_id' => $area->id,
        ]);

        $storeManager = User::factory()->create(['account_status' => AccountStatus::Active]);
        $storeManager->assignRole(AdminRole::LocalStoreManager->value);
        StaffProfile::create([
            'user_id' => $storeManager->id,
            'employee_code' => 'NB-LSM-07',
            'designation' => 'Store Lead',
            'department' => 'Retail Hubs',
            'assigned_store_id' => $store->id,
        ]);

        $this->assertTrue(AccessScope::hasUnrestrictedOperationalScope($superAdmin));
        $this->assertFalse(AccessScope::hasUnrestrictedOperationalScope($storeManager));
        $this->assertSame($store->id, AccessScope::authorizedStoreId($storeManager));

        Livewire::actingAs($superAdmin)
            ->test(StaffIndex::class)
            ->assertSee('NB-LSM-07')
            ->set('search', 'NB-LSM-07')
            ->assertSee($storeManager->name);

        $this->actingAs($superAdmin)
            ->get(route('admin.audit-logs.index'))
            ->assertOk()
            ->assertSee('Administrative Activity Logs');
    }
}
