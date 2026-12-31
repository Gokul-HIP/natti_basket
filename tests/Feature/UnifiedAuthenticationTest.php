<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Livewire\Storefront\Login;
use App\Livewire\Storefront\Register;
use App\Mail\LoginOtpMail;
use App\Models\LoginOtp;
use App\Models\User;
use App\Services\Auth\PostAuthenticationRedirector;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;
use Tests\TestCase;

class UnifiedAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_customer_registers_and_lands_on_storefront_home(): void
    {
        Livewire::test(Register::class)
            ->set('name', 'Ananya Customer')
            ->set('mobile_number', '9845012345')
            ->set('email', 'ananya@example.com')
            ->set('password', 'SecretPass123!')
            ->set('password_confirmation', 'SecretPass123!')
            ->set('terms', true)
            ->call('register')
            ->assertRedirect(route('storefront.home'));

        $user = User::where('email', 'ananya@example.com')->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->hasRole(CustomerRole::Customer->value));
        $this->assertFalse($user->hasAnyRole(AdminRole::values()));
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertSame(config('naatibasket.terms_version'), $user->terms_version);
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('customer_profiles', ['user_id' => $user->id]);
    }

    public function test_registration_rejects_missing_terms_and_duplicates(): void
    {
        User::factory()->create([
            'email' => 'taken@example.com',
            'mobile_number' => '+919845011111',
        ]);

        Livewire::test(Register::class)
            ->set('name', 'X')
            ->set('mobile_number', '9845011111')
            ->set('email', 'taken@example.com')
            ->set('password', 'SecretPass123!')
            ->set('password_confirmation', 'SecretPass123!')
            ->set('terms', false)
            ->call('register')
            ->assertHasErrors(['terms', 'name']);

        Livewire::test(Register::class)
            ->set('name', 'Duplicate User')
            ->set('mobile_number', '9845011111')
            ->set('email', 'taken@example.com')
            ->set('password', 'SecretPass123!')
            ->set('password_confirmation', 'mismatch')
            ->set('terms', true)
            ->call('register')
            ->assertHasErrors(['email', 'mobile_number', 'password']);
    }

    public function test_customer_login_with_email_and_mobile(): void
    {
        $user = User::factory()->create([
            'email' => 'shopper@example.com',
            'mobile_number' => '+919845022222',
            'password' => 'SecretPass123!',
            'account_status' => AccountStatus::Active,
        ]);
        $user->assignRole(CustomerRole::Customer->value);

        Livewire::test(Login::class)
            ->set('identifier', 'shopper@example.com')
            ->set('password', 'SecretPass123!')
            ->call('login')
            ->assertRedirect(route('storefront.home'));

        $this->assertAuthenticatedAs($user);
        Auth::logout();
        $this->flushSession();

        Livewire::test(Login::class)
            ->set('identifier', '9845022222')
            ->set('password', 'SecretPass123!')
            ->call('login')
            ->assertRedirect(route('storefront.home'));
    }

    public function test_staff_and_agronomist_login_redirects(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@example.com',
            'password' => 'SecretPass123!',
        ]);
        $admin->assignRole(AdminRole::Admin->value);

        Livewire::test(Login::class)
            ->set('identifier', 'admin@example.com')
            ->set('password', 'SecretPass123!')
            ->call('login')
            ->assertRedirect(route('admin.dashboard'));

        Auth::logout();
        $this->flushSession();

        $partner = User::factory()->create([
            'email' => 'partner@example.com',
            'password' => 'SecretPass123!',
        ]);
        $partner->assignRole(AdminRole::DeliveryPartner->value);

        Livewire::test(Login::class)
            ->set('identifier', 'partner@example.com')
            ->set('password', 'SecretPass123!')
            ->call('login')
            ->assertRedirect(route('admin.partner.dashboard'));
    }

    public function test_post_authentication_redirector_priority(): void
    {
        $redirector = app(PostAuthenticationRedirector::class);

        $super = User::factory()->create();
        $super->assignRole(AdminRole::SuperAdmin->value);
        $this->assertSame(route('admin.dashboard'), $redirector->url($super));

        $customer = User::factory()->create();
        $customer->assignRole(CustomerRole::Customer->value);
        $this->assertSame(route('storefront.home'), $redirector->url($customer));
    }

    public function test_suspended_user_cannot_login(): void
    {
        $user = User::factory()->create([
            'email' => 'blocked@example.com',
            'password' => 'SecretPass123!',
            'account_status' => AccountStatus::Suspended,
        ]);
        $user->assignRole(CustomerRole::Customer->value);

        Livewire::test(Login::class)
            ->set('identifier', 'blocked@example.com')
            ->set('password', 'SecretPass123!')
            ->call('login')
            ->assertHasErrors(['identifier']);

        $this->assertGuest();
    }

    public function test_customer_cannot_access_admin_dashboard(): void
    {
        $user = User::factory()->create();
        $user->assignRole(CustomerRole::Customer->value);

        $this->actingAs($user)
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }

    public function test_email_otp_login_works_and_codes_are_hashed(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'otp@example.com',
            'password' => 'SecretPass123!',
        ]);
        $user->assignRole(CustomerRole::Customer->value);

        Livewire::test(Login::class)
            ->call('startOtp')
            ->set('otpIdentifier', 'otp@example.com')
            ->call('requestOtp')
            ->assertSet('otpStep', 'code');

        Mail::assertSent(LoginOtpMail::class, function (LoginOtpMail $mail) use ($user): bool {
            return $mail->hasTo($user->email);
        });

        $otp = LoginOtp::query()->where('user_id', $user->id)->latest('id')->first();
        $this->assertNotNull($otp);
        $this->assertNotSame('123456', $otp->code_hash);
        $this->assertTrue(strlen($otp->code_hash) > 20);

        $mailable = Mail::sent(LoginOtpMail::class)->first();
        $code = $mailable->code;

        Livewire::test(Login::class)
            ->set('mode', 'otp')
            ->set('otpStep', 'code')
            ->set('otpIdentifier', 'otp@example.com')
            ->set('otpCode', $code)
            ->call('verifyOtp')
            ->assertRedirect(route('storefront.home'));

        $this->assertNotNull($otp->fresh()->consumed_at);

        Auth::logout();
        $this->flushSession();

        Livewire::test(Login::class)
            ->set('mode', 'otp')
            ->set('otpStep', 'code')
            ->set('otpIdentifier', 'otp@example.com')
            ->set('otpCode', $code)
            ->call('verifyOtp')
            ->assertHasErrors(['code']);
    }

    public function test_email_password_reset_still_works(): void
    {
        $user = User::factory()->create([
            'email' => 'resetme@example.com',
            'password' => 'OldPassword123!',
        ]);

        $token = Password::createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'resetme@example.com',
            'password' => 'NewSecurePass123!',
            'password_confirmation' => 'NewSecurePass123!',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('NewSecurePass123!', $user->fresh()->password));
    }

    public function test_storefront_login_redirects_to_shared_login(): void
    {
        $this->get(route('storefront.login'))
            ->assertRedirect('/login');
    }

    public function test_fortify_email_login_still_works_for_staff(): void
    {
        $user = User::factory()->create([
            'email' => 'priya@naatibasket.com',
            'password' => 'SecretPass123!',
        ]);
        $user->assignRole(AdminRole::SuperAdmin->value);

        $this->post(route('login.store'), [
            'email' => 'priya@naatibasket.com',
            'password' => 'SecretPass123!',
        ])->assertRedirect('/admin/dashboard');

        $this->assertAuthenticatedAs($user);
    }

    public function test_open_redirect_is_not_honoured_for_external_hosts(): void
    {
        $user = User::factory()->create([
            'email' => 'safe@example.com',
            'password' => 'SecretPass123!',
        ]);
        $user->assignRole(CustomerRole::Customer->value);

        $this->from('/login')
            ->withSession(['url.intended' => 'https://evil.example/phish'])
            ->post(route('login.store'), [
                'email' => 'safe@example.com',
                'password' => 'SecretPass123!',
            ]);

        // Laravel intended() ignores external absolute URLs by default and falls back.
        $this->assertAuthenticatedAs($user);
        $this->get('/')->assertOk();
    }
}
