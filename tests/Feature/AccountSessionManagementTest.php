<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Livewire\Storefront\Login;
use App\Livewire\Storefront\Profile;
use App\Models\User;
use App\Services\Auth\SessionManagementService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

class AccountSessionManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        // Exercise the real sessions table while the rest of the suite keeps array sessions.
        config(['session.driver' => 'database']);
    }

    public function test_guest_cannot_open_profile_or_invoke_session_actions(): void
    {
        $this->get(route('storefront.profile'))
            ->assertRedirect(route('login'));
    }

    public function test_user_sees_only_own_active_sessions_and_current_device(): void
    {
        $user = $this->makeCustomer();
        $other = $this->makeCustomer(['email' => 'other@example.com', 'mobile_number' => '+919845099999']);

        $this->actingAs($user);
        $currentId = session()->getId();
        $this->insertSession($user->id, 'sess-current', [
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0.0.0',
        ], $currentId);

        $this->insertSession($user->id, 'sess-other-device', [
            'user_agent' => 'Mozilla/5.0 (Linux; Android 13) Chrome/120.0.0.0',
            'ip_address' => '203.0.113.10',
        ]);
        $this->insertSession($other->id, 'sess-foreign', [
            'user_agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Safari/604.1',
        ]);
        $this->insertSession($user->id, 'sess-expired', [
            'user_agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 Safari/605.1',
            'last_activity' => now()->subHours(5)->getTimestamp(),
        ]);

        $service = app(SessionManagementService::class);
        $sessions = $service->listActiveSessions($user, $currentId);

        $this->assertTrue($sessions->contains(fn (array $row): bool => $row['is_current']));
        $this->assertTrue($sessions->contains(fn (array $row): bool => $row['platform'] === 'Android' && $row['device'] === 'Chrome'));
        $this->assertFalse($sessions->contains(fn (array $row): bool => $row['platform'] === 'iOS'));
        $this->assertFalse($sessions->contains(fn (array $row): bool => $row['platform'] === 'macOS'));
        $this->assertTrue($sessions->every(fn (array $row): bool => ! str_contains(json_encode($row), 'sess-')));

        Livewire::actingAs($user)
            ->test(Profile::class)
            ->assertSee('Manage Devices')
            ->assertSee('This device')
            ->assertSee('Android')
            ->assertDontSee('sess-foreign')
            ->assertDontSee('sess-other-device');
    }

    public function test_incorrect_password_does_not_revoke_sessions(): void
    {
        $user = $this->makeCustomer();
        $this->actingAs($user);
        $this->insertSession($user->id, 'keep-me', [
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0.0.0',
        ]);

        Livewire::actingAs($user)
            ->test(Profile::class)
            ->call('openLogoutAll')
            ->set('password', 'WrongPassword!')
            ->call('logoutFromAllDevices')
            ->assertHasErrors(['password']);

        $this->assertDatabaseHas('sessions', [
            'id' => 'keep-me',
            'user_id' => $user->id,
        ]);
        $this->assertAuthenticatedAs($user);
    }

    public function test_logout_from_all_devices_requires_password_and_clears_all_sessions(): void
    {
        $user = $this->makeCustomer();
        $this->actingAs($user);
        $this->insertSession($user->id, 'device-a', [
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0.0.0',
        ]);
        $this->insertSession($user->id, 'device-b', [
            'user_agent' => 'Mozilla/5.0 (Linux; Android 13) Chrome/120.0.0.0',
        ]);

        Livewire::actingAs($user)
            ->test(Profile::class)
            ->call('openLogoutAll')
            ->set('password', 'SecretPass123!')
            ->call('logoutFromAllDevices')
            ->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
    }

    public function test_logout_from_all_devices_does_not_touch_other_users(): void
    {
        $user = $this->makeCustomer();
        $other = $this->makeCustomer(['email' => 'peer@example.com', 'mobile_number' => '+919845088888']);
        $this->actingAs($user);
        $this->insertSession($user->id, 'mine', [
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0.0.0',
        ]);
        $this->insertSession($other->id, 'theirs', [
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0.0.0',
        ]);

        Livewire::actingAs($user)
            ->test(Profile::class)
            ->call('openLogoutAll')
            ->set('password', 'SecretPass123!')
            ->call('logoutFromAllDevices')
            ->assertRedirect(route('login'));

        $this->assertDatabaseHas('sessions', [
            'id' => 'theirs',
            'user_id' => $other->id,
        ]);
        $this->assertDatabaseMissing('sessions', [
            'id' => 'mine',
        ]);
    }

    public function test_password_confirmation_is_rate_limited(): void
    {
        $user = $this->makeCustomer();
        $this->actingAs($user);

        $component = Livewire::actingAs($user)->test(Profile::class)->call('openLogoutAll');

        for ($i = 0; $i < SessionManagementService::LOGOUT_ALL_MAX_ATTEMPTS; $i++) {
            $component->set('password', 'WrongPassword!')
                ->call('logoutFromAllDevices')
                ->assertHasErrors(['password']);
        }

        $component->set('password', 'WrongPassword!')
            ->call('logoutFromAllDevices')
            ->assertHasErrors(['password']);

        $this->assertTrue(
            RateLimiter::tooManyAttempts(
                app(SessionManagementService::class)->logoutAllThrottleKey($user),
                SessionManagementService::LOGOUT_ALL_MAX_ATTEMPTS
            )
        );
    }

    public function test_individual_termination_removes_only_selected_session(): void
    {
        $user = $this->makeCustomer();
        $this->actingAs($user);
        $service = app(SessionManagementService::class);

        $this->insertSession($user->id, 'keep-current-extra', [
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Firefox/120.0',
        ]);
        $this->insertSession($user->id, 'revoke-me', [
            'user_agent' => 'Mozilla/5.0 (Linux; Android 13) Chrome/120.0.0.0',
            'ip_address' => '198.51.100.20',
        ]);

        $token = $service->publicToken('revoke-me');

        Livewire::actingAs($user)
            ->test(Profile::class)
            ->call('confirmRevoke', $token)
            ->call('revokeDevice')
            ->assertSet('statusTone', 'success')
            ->assertSee('That device has been signed out.');

        $this->assertDatabaseMissing('sessions', ['id' => 'revoke-me']);
        $this->assertDatabaseHas('sessions', ['id' => 'keep-current-extra', 'user_id' => $user->id]);
        $this->assertAuthenticatedAs($user);
    }

    public function test_individual_termination_cannot_remove_another_users_session(): void
    {
        $user = $this->makeCustomer();
        $other = $this->makeCustomer(['email' => 'victim@example.com', 'mobile_number' => '+919845077777']);
        $this->actingAs($user);
        $service = app(SessionManagementService::class);

        $this->insertSession($other->id, 'foreign-session', [
            'user_agent' => 'Mozilla/5.0 (Linux; Android 13) Chrome/120.0.0.0',
        ]);

        $token = $service->publicToken('foreign-session');

        Livewire::actingAs($user)
            ->test(Profile::class)
            ->call('confirmRevoke', $token)
            ->call('revokeDevice')
            ->assertSet('statusTone', 'error');

        $this->assertDatabaseHas('sessions', [
            'id' => 'foreign-session',
            'user_id' => $other->id,
        ]);
    }

    public function test_cannot_individually_revoke_current_session_via_device_list(): void
    {
        $user = $this->makeCustomer();
        $this->actingAs($user);
        $service = app(SessionManagementService::class);
        $currentId = session()->getId();
        $token = $service->publicToken($currentId);

        Livewire::actingAs($user)
            ->test(Profile::class)
            ->call('confirmRevoke', $token)
            ->call('revokeDevice')
            ->assertSet('statusTone', 'error');

        $this->assertAuthenticatedAs($user);
    }

    public function test_fortify_logout_still_ends_only_current_session(): void
    {
        $user = $this->makeCustomer();
        $this->actingAs($user);
        $this->insertSession($user->id, 'other-device', [
            'user_agent' => 'Mozilla/5.0 (Linux; Android 13) Chrome/120.0.0.0',
        ]);

        $this->post(route('logout'))->assertRedirect('/');

        $this->assertGuest();
        $this->assertDatabaseHas('sessions', [
            'id' => 'other-device',
            'user_id' => $user->id,
        ]);
    }

    public function test_new_login_does_not_terminate_existing_sessions(): void
    {
        $user = $this->makeCustomer();
        $this->insertSession($user->id, 'existing-device', [
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0.0.0',
        ]);

        Livewire::test(Login::class)
            ->set('identifier', $user->email)
            ->set('password', 'SecretPass123!')
            ->call('login')
            ->assertRedirect(route('storefront.home'));

        $this->assertDatabaseHas('sessions', [
            'id' => 'existing-device',
            'user_id' => $user->id,
        ]);
        $this->assertAuthenticatedAs($user);
    }

    public function test_staff_can_manage_own_sessions_only(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin-sessions@example.com',
            'password' => 'SecretPass123!',
            'account_status' => AccountStatus::Active,
        ]);
        $admin->assignRole(AdminRole::Admin->value);

        $other = $this->makeCustomer(['email' => 'cust@example.com', 'mobile_number' => '+919845066666']);
        $this->actingAs($admin);
        $this->insertSession($admin->id, 'admin-device', [
            'user_agent' => 'Mozilla/5.0 (Macintosh) Chrome/120.0.0.0',
        ]);
        $this->insertSession($other->id, 'customer-device', [
            'user_agent' => 'Mozilla/5.0 (Linux; Android 13) Chrome/120.0.0.0',
        ]);

        Livewire::actingAs($admin)
            ->test(Profile::class)
            ->assertSee('Manage Devices')
            ->assertDontSee('customer-device');

        $token = app(SessionManagementService::class)->publicToken('customer-device');

        Livewire::actingAs($admin)
            ->test(Profile::class)
            ->call('confirmRevoke', $token)
            ->call('revokeDevice')
            ->assertSet('statusTone', 'error');

        $this->assertDatabaseHas('sessions', [
            'id' => 'customer-device',
            'user_id' => $other->id,
        ]);
    }

    public function test_suspended_account_cannot_use_session_management(): void
    {
        $user = $this->makeCustomer([
            'account_status' => AccountStatus::Suspended,
        ]);

        $this->actingAs($user)
            ->get(route('storefront.profile'))
            ->assertRedirect(route('login'));
    }

    public function test_profile_manage_devices_renders_single_device_state_without_sign_out_all(): void
    {
        $user = $this->makeCustomer();
        $this->actingAs($user);

        $currentId = session()->getId();
        $this->insertSession($user->id, $currentId, [
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0.0.0 Safari/537.36',
            'last_activity' => now()->timestamp,
        ]);

        Livewire::actingAs($user)
            ->test(Profile::class)
            ->assertSee('1 active session')
            ->assertSee('Chrome on Windows')
            ->assertSee('127.0.0.1 • Active now')
            ->assertSee('This device')
            ->assertSee('No other devices are signed in.')
            ->assertSee('Sign out of this device')
            ->assertDontSee('Sign out from all devices');
    }

    public function test_profile_manage_devices_renders_multi_device_cards_and_unknown_fallback(): void
    {
        $user = $this->makeCustomer();
        $this->actingAs($user);

        $currentId = session()->getId();
        $this->insertSession($user->id, $currentId, [
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0.0.0',
            'last_activity' => now()->subMinutes(10)->timestamp,
        ]);
        $this->insertSession($user->id, 'phone-device', [
            'ip_address' => '10.0.0.2',
            'user_agent' => 'Mozilla/5.0 (Linux; Android 14; Pixel 8) Chrome/122.0.0.0 Mobile',
            'last_activity' => now()->subMinutes(2)->timestamp,
        ]);
        $this->insertSession($user->id, 'unknown-device', [
            'ip_address' => '10.0.0.3',
            'user_agent' => 'CustomAgent/1.0',
            'last_activity' => now()->subMinutes(30)->timestamp,
        ]);

        Livewire::actingAs($user)
            ->test(Profile::class)
            ->assertSee('3 active sessions')
            ->assertSee('Chrome on Windows')
            ->assertSee('Chrome on Android')
            ->assertSee('Unknown device')
            ->assertSeeHtml('aria-label="Sign out Chrome on Android, 10.0.0.2"')
            ->assertSee('Sign out from all devices')
            ->assertDontSee('No other devices are signed in.')
            ->assertSeeInOrder(['Chrome on Windows', 'Chrome on Android', 'Unknown device']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeCustomer(array $overrides = []): User
    {
        $user = User::factory()->create(array_merge([
            'email' => 'shopper@example.com',
            'mobile_number' => '+919845022222',
            'password' => 'SecretPass123!',
            'account_status' => AccountStatus::Active,
        ], $overrides));
        $user->assignRole(CustomerRole::Customer->value);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function insertSession(int $userId, string $id, array $attributes = [], ?string $forceId = null): void
    {
        $sessionId = $forceId ?? $id;

        DB::table('sessions')->updateOrInsert(
            ['id' => $sessionId],
            [
                'user_id' => $userId,
                'ip_address' => $attributes['ip_address'] ?? '127.0.0.1',
                'user_agent' => $attributes['user_agent'] ?? 'PHPUnit',
                'payload' => base64_encode(serialize([])),
                'last_activity' => $attributes['last_activity'] ?? now()->getTimestamp(),
            ]
        );
    }
}
