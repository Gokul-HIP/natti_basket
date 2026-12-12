<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontHeaderAuthStateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_guest_home_header_exposes_sign_in_not_profile(): void
    {
        $response = $this->get(route('storefront.home'));

        $response->assertOk();
        $response->assertSee('data-authenticated="0"', false);
        $response->assertSee('data-testid="header-signin"', false);
        $response->assertSee('href="'.route('login').'"', false);
        $response->assertSee('Sign In');
        $response->assertDontSee('data-testid="header-profile"', false);
    }

    public function test_authenticated_customer_home_header_exposes_profile_not_sign_in(): void
    {
        $user = User::factory()->create([
            'name' => 'Ananya Customer',
            'email' => 'header-customer@example.com',
            'account_status' => AccountStatus::Active,
        ]);
        $user->assignRole(CustomerRole::Customer->value);

        $response = $this->actingAs($user)->get(route('storefront.home'));

        $response->assertOk();
        $response->assertSee('data-authenticated="1"', false);
        $response->assertSee('data-testid="header-profile"', false);
        $response->assertSee('href="'.route('storefront.profile').'"', false);
        $response->assertSee('>A</a>', false);
        $response->assertDontSee('data-testid="header-signin"', false);
        $response->assertDontSee('>Sign In</a>', false);
    }

    public function test_authenticated_staff_home_header_exposes_profile_icon(): void
    {
        $admin = User::factory()->create([
            'name' => 'Bhavya Admin',
            'email' => 'header-admin@example.com',
            'account_status' => AccountStatus::Active,
        ]);
        $admin->assignRole(AdminRole::Admin->value);

        $response = $this->actingAs($admin)->get(route('storefront.home'));

        $response->assertOk();
        $response->assertSee('data-authenticated="1"', false);
        $response->assertSee('data-testid="header-profile"', false);
        $response->assertSee('>B</a>', false);
        $response->assertDontSee('data-testid="header-signin"', false);
    }

    public function test_after_logout_home_header_returns_to_sign_in(): void
    {
        $user = User::factory()->create([
            'name' => 'Logout User',
            'email' => 'header-logout@example.com',
            'account_status' => AccountStatus::Active,
        ]);
        $user->assignRole(CustomerRole::Customer->value);

        $this->actingAs($user)
            ->post(route('logout'))
            ->assertRedirect('/');

        $response = $this->get(route('storefront.home'));

        $response->assertOk();
        $response->assertSee('data-authenticated="0"', false);
        $response->assertSee('data-testid="header-signin"', false);
        $response->assertDontSee('data-testid="header-profile"', false);
    }
}
