<?php

namespace App\Livewire\Storefront;

use App\Services\Auth\LoginOtpService;
use App\Services\Auth\MobileNumberNormalizer;
use App\Services\Auth\OtpSettings;
use App\Services\Auth\PasswordLoginService;
use App\Services\Auth\PostAuthenticationRedirector;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Login extends Component
{
    public string $tab = 'signin';

    public string $mode = 'password';

    public string $otpStep = 'identifier';

    public string $identifier = '';

    public string $password = '';

    public bool $remember = false;

    public string $otpIdentifier = '';

    public string $otpCode = '';

    public string $resetIdentifier = '';

    public string $otpChannelChoice = 'whatsapp';

    public bool $resetViaCode = false;

    public string $resetOtpCode = '';

    public string $resetNewPassword = '';

    public string $resetNewPasswordConfirmation = '';

    public int $otpCooldownUntil = 0;

    public int $resetCooldownUntil = 0;

    public int $otpSendCount = 0;

    public int $resetSendCount = 0;

    public string $statusMessage = '';

    public string $statusTone = 'info';

    public bool $showPassword = false;

    public function mount(): void
    {
        if (Auth::check()) {
            $this->redirect(app(PostAuthenticationRedirector::class)->url(Auth::user()), navigate: false);
        }
    }

    public function switchTab(string $tab): void
    {
        $this->tab = in_array($tab, ['signin', 'reset'], true) ? $tab : 'signin';
        $this->mode = 'password';
        $this->otpStep = 'identifier';
        $this->statusMessage = '';
        $this->resetErrorBag();
    }

    public function startOtp(): void
    {
        $this->mode = 'otp';
        $this->otpStep = 'identifier';
        $this->otpIdentifier = $this->identifier;
        $this->otpCode = '';
        $this->statusMessage = '';
        $this->resetErrorBag();
    }

    public function backToPassword(): void
    {
        $this->mode = 'password';
        $this->otpStep = 'identifier';
        $this->statusMessage = '';
        $this->resetErrorBag();
    }

    public function login(PasswordLoginService $passwordLogin, PostAuthenticationRedirector $redirector, MobileNumberNormalizer $mobileNormalizer): mixed
    {
        $this->validate([
            'identifier' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        if (! $mobileNormalizer->looksLikeEmail($this->identifier)) {
            $canonical = $mobileNormalizer->canonical($this->identifier);
            if ($canonical === null) {
                throw ValidationException::withMessages([
                    'identifier' => ['Enter a valid 10-digit mobile number'],
                ]);
            }
            $this->identifier = $canonical;
        }

        try {
            $user = $passwordLogin->attempt($this->identifier, $this->password);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages([
                'identifier' => $exception->errors()['identifier'] ?? [__('auth.failed')],
            ]);
        }

        Auth::login($user, $this->remember);
        $this->regenerateSession();

        return $this->redirect($redirector->url($user), navigate: false);
    }

    public function requestOtp(LoginOtpService $otpService, MobileNumberNormalizer $mobileNormalizer): void
    {
        $this->validate([
            'otpIdentifier' => ['required', 'string', 'max:255'],
        ]);

        if (! $mobileNormalizer->looksLikeEmail($this->otpIdentifier)) {
            $canonical = $mobileNormalizer->canonical($this->otpIdentifier);
            if ($canonical === null) {
                $this->addError('otpIdentifier', 'Enter a valid 10-digit mobile number');

                return;
            }
            $this->otpIdentifier = $canonical;
        }

        $user = app(PasswordLoginService::class)->findByIdentifier($this->otpIdentifier);
        if ($user === null || ($otpService->resolveChannel($this->otpIdentifier, $this->otpChannelChoice) === LoginOtpService::CHANNEL_EMAIL && blank($user->email))) {
            $this->addError('otpIdentifier', 'Email not found');

            return;
        }

        try {
            $result = $otpService->request(
                $this->otpIdentifier,
                LoginOtpService::PURPOSE_LOGIN,
                $this->otpChannelChoice,
            );
        } catch (ValidationException $e) {
            $msg = (string) (collect($e->errors())->flatten()->first() ?? 'Please wait before requesting another code.');
            $this->statusMessage = '';
            $this->addError($this->otpStep === 'code' ? 'otpCode' : 'otpIdentifier', $msg);

            $cooldownKey = 'otp-cooldown:'.LoginOtpService::PURPOSE_LOGIN.':'.hash('sha256', mb_strtolower(trim($this->otpIdentifier)));
            $wait = \Illuminate\Support\Facades\RateLimiter::availableIn($cooldownKey);
            if ($wait > 0) {
                $this->otpCooldownUntil = time() + $wait;
            }

            return;
        }

        $this->otpSendCount++;
        $waitSeconds = (int) ($result['cooldown'] ?? ($this->otpSendCount >= 2 ? 120 : 60));
        $this->otpCooldownUntil = time() + $waitSeconds;
        $this->otpStep = 'code';
        $this->otpCode = '';
        $this->statusTone = 'success';
        $this->statusMessage = $result['message'];
    }

    public function verifyOtp(LoginOtpService $otpService, PostAuthenticationRedirector $redirector): mixed
    {
        $this->validate([
            'otpIdentifier' => ['required', 'string', 'max:255'],
            'otpCode' => ['required', 'string', 'size:6'],
        ]);

        $user = $otpService->verify($this->otpIdentifier, $this->otpCode, LoginOtpService::PURPOSE_LOGIN);

        Auth::login($user, $this->remember);
        $this->regenerateSession();

        return $this->redirect($redirector->url($user), navigate: false);
    }

    public function sendPasswordResetLink(): void
    {
        $this->validate([
            'resetIdentifier' => ['required', 'string', 'max:255'],
        ]);

        $normalizer = app(MobileNumberNormalizer::class);
        if (! $normalizer->looksLikeEmail($this->resetIdentifier)) {
            $canonical = $normalizer->canonical($this->resetIdentifier);
            if ($canonical === null) {
                $this->addError('resetIdentifier', 'Enter a valid 10-digit mobile number');

                return;
            }
            $this->resetIdentifier = $canonical;
        }

        $otpService = app(LoginOtpService::class);
        $channel = $otpService->resolveChannel($this->resetIdentifier, $this->otpChannelChoice);

        $user = app(PasswordLoginService::class)->findByIdentifier($this->resetIdentifier);
        if ($user === null || ($channel === LoginOtpService::CHANNEL_EMAIL && blank($user->email))) {
            $this->addError('resetIdentifier', 'Email not found');

            return;
        }

        if ($channel === LoginOtpService::CHANNEL_WHATSAPP) {
            $result = $otpService->request(
                $this->resetIdentifier,
                LoginOtpService::PURPOSE_PASSWORD_RESET,
                $this->otpChannelChoice,
            );
            $this->resetSendCount++;
            $this->resetCooldownUntil = time() + (int) ($result['cooldown'] ?? ($this->resetSendCount >= 2 ? 120 : 60));
            $this->resetViaCode = true;
            $this->statusTone = 'success';
            $this->statusMessage = $result['message'];

            return;
        }

        // Enforce progressive cooldown for reset link emails: 1m, 2m, 4m, 6m (+2m per attempt).
        $resetKey = 'reset-link-cooldown:'.hash('sha256', mb_strtolower($this->resetIdentifier));
        $resetCountKey = 'reset-link-count:'.hash('sha256', mb_strtolower($this->resetIdentifier));
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($resetKey, 1)) {
            $wait = \Illuminate\Support\Facades\RateLimiter::availableIn($resetKey);
            $this->resetCooldownUntil = time() + $wait;
            $this->statusMessage = '';
            $this->addError('resetIdentifier', "Please wait {$wait} seconds before requesting another reset link.");

            return;
        }

        // Send password reset link to registered email.
        try {
            Password::broker()->sendResetLink([
                'email' => mb_strtolower((string) $user->email),
            ]);
            $priorResets = (int) \Illuminate\Support\Facades\RateLimiter::attempts($resetCountKey);
            $waitSeconds = LoginOtpService::cooldownForPriorSends($priorResets);
            \Illuminate\Support\Facades\RateLimiter::hit($resetCountKey, 86400);
            \Illuminate\Support\Facades\RateLimiter::hit($resetKey, $waitSeconds);
            $this->resetSendCount++;
            $this->resetCooldownUntil = time() + $waitSeconds;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Password reset email failed.', [
                'identifier_hash' => hash('sha256', mb_strtolower($this->resetIdentifier)),
                'exception' => $e::class,
                'message' => mb_substr($e->getMessage(), 0, 200),
            ]);
        }

        $this->statusTone = 'success';
        $this->statusMessage = LoginOtpService::GENERIC_SENT_MESSAGE;
    }

    public function resetPasswordWithCode(LoginOtpService $otpService): void
    {
        $this->validate([
            'resetIdentifier' => ['required', 'string', 'max:255'],
            'resetOtpCode' => ['required', 'string', 'size:6'],
            'resetNewPassword' => ['required', 'string', 'min:8'],
            'resetNewPasswordConfirmation' => ['required', 'same:resetNewPassword'],
        ]);

        $user = $otpService->verify($this->resetIdentifier, $this->resetOtpCode, LoginOtpService::PURPOSE_PASSWORD_RESET);
        $user->forceFill([
            'password' => \Illuminate\Support\Facades\Hash::make($this->resetNewPassword),
        ])->save();

        $this->resetViaCode = false;
        $this->resetOtpCode = '';
        $this->resetNewPassword = '';
        $this->resetNewPasswordConfirmation = '';
        $this->tab = 'signin';
        $this->statusTone = 'success';
        $this->statusMessage = 'Your password has been reset. You can sign in now.';
    }

    public function render(): View
    {
        return view('storefrontend.pages.login', [
            'smsConfigured' => app(LoginOtpService::class)->smsConfigured(),
            'otpChannelSetting' => OtpSettings::channel(),
            'whatsappTemplateSet' => OtpSettings::isWhatsappTemplateSet(),
        ]);
    }

    private function regenerateSession(): void
    {
        $request = request();

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }
    }
}
