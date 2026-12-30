<?php

namespace App\Livewire\Storefront;

use App\Services\Auth\LoginOtpService;
use App\Services\Auth\MobileNumberNormalizer;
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

        if (! $mobileNormalizer->looksLikeEmail($this->otpIdentifier) && ! $otpService->smsConfigured()) {
            // Prefer email OTP when SMS is unavailable — allow email in OTP identifier field.
            $this->addError('otpIdentifier', 'SMS OTP is unavailable. Enter your email address to receive a code, or use password sign-in.');

            return;
        }

        $result = $otpService->request($this->otpIdentifier, LoginOtpService::PURPOSE_LOGIN);

        $this->otpStep = 'code';
        $this->otpCode = '';
        $this->statusTone = 'success';
        $this->statusMessage = $result['channel'] === LoginOtpService::CHANNEL_EMAIL
            ? 'If an account exists for that email, a verification code has been sent.'
            : 'If an account exists for that mobile number, a verification code has been sent.';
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

        if (! $normalizer->looksLikeEmail($this->resetIdentifier)) {
            if (! app(LoginOtpService::class)->smsConfigured()) {
                $this->statusTone = 'error';
                $this->statusMessage = 'Mobile password recovery requires SMS, which is not configured. Use your email address instead.';

                return;
            }
        }

        // Email broker only accepts email. Mobile reset via OTP is separate when SMS exists.
        if ($normalizer->looksLikeEmail($this->resetIdentifier)) {
            Password::broker()->sendResetLink([
                'email' => mb_strtolower(trim($this->resetIdentifier)),
            ]);
        }

        $this->statusTone = 'success';
        $this->statusMessage = 'If an account exists for those details, password reset instructions have been sent.';
    }

    public function render(): View
    {
        return view('storefrontend.pages.login', [
            'smsConfigured' => app(LoginOtpService::class)->smsConfigured(),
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
