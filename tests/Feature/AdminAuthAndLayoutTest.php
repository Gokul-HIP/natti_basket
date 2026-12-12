<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\AgronomistRole;
use App\Enums\CustomerRole;
use App\Livewire\Admin\Dashboard;
use App\Models\User;
use App\Support\AdminNavigation;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\TestCase;

class AdminAuthAndLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_access_admin_dashboard_and_are_redirected_to_login(): void
    {
        $this->get('/admin/dashboard')->assertRedirect(route('login'));
        $this->get('/admin')->assertRedirect(route('login'));
    }

    public function test_public_registration_is_customer_storefront_only(): void
    {
        $this->assertTrue(Route::has('storefront.register'));
        $this->get('/register')
            ->assertOk()
            ->assertSee('Create Your Account');
    }

    public function test_login_forgot_password_and_reset_password_views_render(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Welcome Back!')
            ->assertSee('Mobile Number or Email Address');

        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('Reset your password');

        $this->get(route('password.reset', ['token' => 'test-token', 'email' => 'admin@naatibasket.com']))
            ->assertOk()
            ->assertSee('Create new password');
    }

    public function test_user_can_login_access_admin_dashboard_and_logout(): void
    {
        $this->seed(RoleSeeder::class);

        $user = User::factory()->create([
            'name' => 'Priya Sharma',
            'email' => 'priya@naatibasket.com',
            'password' => 'SecretPass123!',
        ]);
        $user->assignRole(AdminRole::SuperAdmin->value);

        $loginResponse = $this->post(route('login.store'), [
            'email' => 'priya@naatibasket.com',
            'password' => 'SecretPass123!',
        ]);

        $loginResponse->assertRedirect('/admin/dashboard');
        $this->assertAuthenticatedAs($user);

        // Authenticated user visiting /login is redirected to dashboard
        $this->get(route('login'))->assertRedirect(route('admin.dashboard'));

        $dashboardResponse = $this->get(route('admin.dashboard'));
        $dashboardResponse
            ->assertOk()
            ->assertSee('Naatibasket')
            ->assertSee('Priya Sharma')
            ->assertSee('Super Admin')
            ->assertSee('Sales Management')
            ->assertSee('Delivery Operations')
            ->assertSee("Today's Revenue")
            ->assertSee('Recent Orders')
            ->assertSee('Upcoming Deliveries')
            ->assertSee('Important Alerts')
            ->assertSee('Phase 1 Foundation Active');

        $logoutResponse = $this->post(route('logout'));
        $logoutResponse->assertRedirect('/');
        $this->assertGuest();

        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }

    public function test_password_reset_token_can_reset_password(): void
    {
        $user = User::factory()->create([
            'email' => 'staff@naatibasket.com',
            'password' => 'OldPassword123!',
        ]);

        $token = Password::createToken($user);

        $response = $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'staff@naatibasket.com',
            'password' => 'NewSecurePass123!',
            'password_confirmation' => 'NewSecurePass123!',
        ]);

        $response->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('NewSecurePass123!', $user->fresh()->password));
    }

    public function test_role_seeder_creates_all_nine_canonical_roles_idempotently(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(RoleSeeder::class);

        foreach (AdminRole::values() as $roleName) {
            $this->assertDatabaseHas('roles', [
                'name' => $roleName,
                'guard_name' => 'web',
            ]);
        }

        $this->assertDatabaseHas('roles', [
            'name' => CustomerRole::Customer->value,
            'guard_name' => 'web',
        ]);

        $this->assertDatabaseHas('roles', [
            'name' => AgronomistRole::Agronomist->value,
            'guard_name' => 'web',
        ]);

        $this->assertDatabaseCount('roles', 11);
    }

    public function test_create_super_admin_artisan_command_creates_super_admin_and_rejects_duplicate_email(): void
    {
        $this->artisan('naatibasket:create-super-admin', [
            '--name' => 'Naatibasket Root',
            '--email' => 'root@naatibasket.com',
            '--password' => 'StrongPass#2026',
        ])->assertSuccessful();

        $user = User::where('email', 'root@naatibasket.com')->first();

        $this->assertNotNull($user);
        $this->assertTrue($user->hasRole(AdminRole::SuperAdmin->value));
        $this->assertTrue(Hash::check('StrongPass#2026', $user->password));

        $this->artisan('naatibasket:create-super-admin', [
            '--name' => 'Duplicate Root',
            '--email' => 'root@naatibasket.com',
            '--password' => 'StrongPass#2026',
        ])->assertFailed();
    }

    public function test_navigation_visibility_respects_assigned_roles(): void
    {
        $this->seed(RoleSeeder::class);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole(AdminRole::SuperAdmin->value);

        $packingStaff = User::factory()->create();
        $packingStaff->assignRole(AdminRole::PackingStaff->value);

        $groups = collect(AdminNavigation::groups())->keyBy('key');

        $staffAndRolesItem = $groups['administration']['items'][0];
        $ordersItem = $groups['sales-management']['items'][0];

        $this->assertTrue(AdminNavigation::isVisibleTo($superAdmin, $staffAndRolesItem));
        $this->assertTrue(AdminNavigation::isVisibleTo($superAdmin, $ordersItem));

        $this->assertFalse(AdminNavigation::isVisibleTo($packingStaff, $staffAndRolesItem));
        $this->assertTrue(AdminNavigation::isVisibleTo($packingStaff, $ordersItem));
    }

    public function test_livewire_dashboard_filters_chart_toggle_and_demo_preview_work(): void
    {
        $this->seed(RoleSeeder::class);

        $user = User::factory()->create(['name' => 'Anand Rao']);
        $user->assignRole(AdminRole::Admin->value);

        Livewire::actingAs($user)
            ->test(Dashboard::class)
            ->assertSee('Anand!')
            ->assertSet('showDemoPreview', false)
            ->assertSee('No Orders in Phase 1')
            ->call('setChartView', 'weekly')
            ->assertSet('chartView', 'weekly')
            ->set('dateRange', '7d')
            ->assertSet('dateRange', '7d')
            ->call('toggleDemoPreview')
            ->assertSet('showDemoPreview', true)
            ->assertSee('DEMO-1001')
            ->set('orderSearch', 'Ananya')
            ->assertSee('DEMO-1002')
            ->assertDontSee('DEMO-1001')
            ->call('refreshSnapshot')
            ->assertDispatched('naati-toast');
    }
}
