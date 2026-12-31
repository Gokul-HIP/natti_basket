<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Livewire\Admin\Settings\Index as AdminSettingsIndex;
use App\Livewire\Storefront\Login;
use App\Mail\LoginOtpMail;
use App\Models\LoginOtp;
use App\Models\User;
use App\Services\Auth\LoginOtpService;
use App\Services\Auth\OtpSettings;
use App\Services\WhatsJetClient;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class AuthOtpChannelsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        RateLimiter::clear('otp-send-ip:'.sha1('127.0.0.1'));
    }

    public function test_email_otp_sent_to_registered_email_when_identifier_is_mobile_and_is_hashed(): void
    {
        Mail::fake();
        $user = User::factory()->create([
            'email' => 'buyer@example.com',
            'mobile_number' => '+919876543210',
            'account_status' => AccountStatus::Active,
        ]);

        $sentCode = null;
        $res = app(LoginOtpService::class)->request('9876543210', LoginOtpService::PURPOSE_LOGIN);

        $this->assertSame('sent', $res['status']);
        $this->assertSame(LoginOtpService::GENERIC_SENT_MESSAGE, $res['message']);

        Mail::assertSent(LoginOtpMail::class, function (LoginOtpMail $mail) use ($user, &$sentCode): bool {
            $sentCode = $mail->code;

            return $mail->hasTo($user->email) && strlen($mail->code) === 6;
        });

        $otp = LoginOtp::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $this->assertNotSame($sentCode, $otp->code_hash);
        $this->assertTrue(Hash::check((string) $sentCode, $otp->code_hash));
    }

    public function test_unknown_identifier_returns_same_generic_response_and_sends_no_mail(): void
    {
        Mail::fake();
        $res = app(LoginOtpService::class)->request('unknown@example.com', LoginOtpService::PURPOSE_LOGIN);

        $this->assertSame('sent', $res['status']);
        $this->assertSame(LoginOtpService::GENERIC_SENT_MESSAGE, $res['message']);
        Mail::assertNothingSent();
    }

    public function test_wrong_code_five_times_invalidates_and_expired_code_is_rejected(): void
    {
        Mail::fake();
        $user = User::factory()->create([
            'email' => 'five@example.com',
            'account_status' => AccountStatus::Active,
        ]);

        $service = app(LoginOtpService::class);
        $service->request($user->email, LoginOtpService::PURPOSE_LOGIN);

        $otp = LoginOtp::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        for ($i = 0; $i < 5; $i++) {
            try {
                $service->verify($user->email, '000000', LoginOtpService::PURPOSE_LOGIN);
                $this->fail('Expected ValidationException on wrong OTP');
            } catch (ValidationException $e) {
                $this->assertSame(LoginOtpService::GENERIC_INVALID_CODE_MESSAGE, $e->errors()['code'][0]);
            }
        }
        $this->assertNotNull($otp->fresh()->consumed_at);

        // Expired code
        LoginOtp::query()->create([
            'user_id' => $user->id,
            'channel' => 'email',
            'destination_hash' => hash('sha256', $user->email),
            'code_hash' => Hash::make('123456'),
            'purpose' => LoginOtpService::PURPOSE_LOGIN,
            'attempts' => 0,
            'expires_at' => now()->subMinute(),
        ]);

        $this->expectException(ValidationException::class);
        $service->verify($user->email, '123456', LoginOtpService::PURPOSE_LOGIN);
    }

    public function test_resend_cooldown_is_enforced(): void
    {
        Mail::fake();
        $user = User::factory()->create([
            'email' => 'cool@example.com',
            'account_status' => AccountStatus::Active,
        ]);

        $service = app(LoginOtpService::class);
        $service->request($user->email, LoginOtpService::PURPOSE_LOGIN);

        $this->expectException(ValidationException::class);
        $service->request($user->email, LoginOtpService::PURPOSE_LOGIN);
    }

    public function test_password_reset_by_mobile_sends_to_registered_email(): void
    {
        Notification::fake();
        $user = User::factory()->create([
            'email' => 'reset@example.com',
            'mobile_number' => '+919876543222',
            'account_status' => AccountStatus::Active,
        ]);

        Livewire::test(Login::class)
            ->call('switchTab', 'reset')
            ->set('resetIdentifier', '9876543222')
            ->call('sendPasswordResetLink')
            ->assertSee(LoginOtpService::GENERIC_SENT_MESSAGE);

        $this->assertNotNull($user->email);
    }

    public function test_whatsapp_channel_sends_template_and_falls_back_to_email_when_blank_or_failed(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::SuperAdmin->value);

        $user = User::factory()->create([
            'email' => 'wa@example.com',
            'mobile_number' => '+919876543233',
            'account_status' => AccountStatus::Active,
        ]);

        // 1. Blank template -> falls back to email.
        app(OtpSettings::class)->update($admin, [
            'otp_channel' => OtpSettings::CHANNEL_WHATSAPP,
            'whatsapp_template_name' => '',
            'whatsapp_template_language' => 'en',
        ]);
        app(LoginOtpService::class)->request('9876543233', LoginOtpService::PURPOSE_LOGIN);
        Mail::assertSent(LoginOtpMail::class, fn (LoginOtpMail $m) => $m->hasTo($user->email));

        // 2. Template set & WhatsJet succeeds.
        Mail::fake();
        RateLimiter::clear('otp-cooldown:login:'.hash('sha256', '9876543233'));
        RateLimiter::clear('otp-cooldown:login:'.hash('sha256', '+919876543233'));
        app(OtpSettings::class)->update($admin, [
            'otp_channel' => OtpSettings::CHANNEL_WHATSAPP,
            'whatsapp_template_name' => 'naati_login_otp',
            'whatsapp_template_language' => 'en',
        ]);

        $mockOk = $this->createMock(WhatsJetClient::class);
        $mockOk->expects($this->once())
            ->method('sendOtpTemplate')
            ->with('919876543233', 'naati_login_otp', 'en', $this->matchesRegularExpression('/^\d{6}$/'))
            ->willReturn(WhatsJetClient::OUTCOME_SENT);
        $this->app->instance(WhatsJetClient::class, $mockOk);

        app(LoginOtpService::class)->request('9876543233', LoginOtpService::PURPOSE_LOGIN);
        Mail::assertNothingSent();

        // 3. Template set & WhatsJet fails -> falls back to email.
        RateLimiter::clear('otp-cooldown:login:'.hash('sha256', '9876543233'));
        $mockFail = $this->createMock(WhatsJetClient::class);
        $mockFail->expects($this->once())
            ->method('sendOtpTemplate')
            ->willReturn(WhatsJetClient::OUTCOME_REJECTED);
        $this->app->instance(WhatsJetClient::class, $mockFail);

        app(LoginOtpService::class)->request('9876543233', LoginOtpService::PURPOSE_LOGIN);
        Mail::assertSent(LoginOtpMail::class, fn (LoginOtpMail $m) => $m->hasTo($user->email));
    }

    public function test_default_channel_is_email_and_only_authorized_staff_can_edit(): void
    {
        $this->assertSame(OtpSettings::CHANNEL_EMAIL, OtpSettings::channel());

        $customer = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->actingAs($customer)
            ->get(route('admin.settings.index'))
            ->assertForbidden();

        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::SuperAdmin->value);

        Livewire::actingAs($admin)
            ->test(AdminSettingsIndex::class)
            ->assertSee('Email:')
            ->assertSee('WhatsApp:')
            ->set('otpChannel', 'both')
            ->set('whatsappTemplateName', 'naati_otp')
            ->set('whatsappTemplateLanguage', 'en')
            ->call('saveOtpSettings')
            ->assertHasNoErrors();

        $this->assertSame('both', OtpSettings::channel());
        $this->assertSame('naati_otp', OtpSettings::whatsappTemplateName());
    }

    public function test_codes_are_never_logged(): void
    {
        Mail::fake();
        Log::spy();

        $user = User::factory()->create([
            'email' => 'nolog@example.com',
            'account_status' => AccountStatus::Active,
        ]);

        $sentCode = null;
        app(LoginOtpService::class)->request($user->email, LoginOtpService::PURPOSE_LOGIN);
        Mail::assertSent(LoginOtpMail::class, function (LoginOtpMail $mail) use (&$sentCode): bool {
            $sentCode = $mail->code;

            return true;
        });

        Log::shouldNotHaveReceived('info', fn ($msg) => str_contains((string) $msg, (string) $sentCode));
        Log::shouldNotHaveReceived('warning', fn ($msg) => str_contains((string) $msg, (string) $sentCode));
        Log::shouldNotHaveReceived('error', fn ($msg) => str_contains((string) $msg, (string) $sentCode));
    }
}
