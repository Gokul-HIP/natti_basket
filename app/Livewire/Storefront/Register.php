<?php

namespace App\Livewire\Storefront;

use App\Services\Auth\MobileNumberNormalizer;
use App\Services\Auth\PostAuthenticationRedirector;
use App\Services\Auth\UserMobileDirectory;
use App\Services\CustomerPortalService;
use App\Services\ReferralService;
use App\Services\ReferralSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Component;

class Register extends Component
{
    public string $name = '';

    public string $mobile_number = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public bool $terms = false;

    public bool $showPassword = false;

    public bool $showConfirmPassword = false;

    public string $referral_code = '';

    public function mount(ReferralService $referrals): void
    {
        if (Auth::check()) {
            $this->redirect(app(PostAuthenticationRedirector::class)->url(Auth::user()), navigate: false);

            return;
        }

        if (ReferralSettings::enabled()) {
            $this->referral_code = (string) $referrals->rememberedCode();
        }
    }

    public function register(CustomerPortalService $portal, MobileNumberNormalizer $mobileNormalizer, UserMobileDirectory $mobileDirectory, PostAuthenticationRedirector $redirector, ReferralService $referrals): mixed
    {
        $canonicalMobile = $mobileNormalizer->canonical($this->mobile_number);
        if ($canonicalMobile === null) {
            $this->addError('mobile_number', 'Enter a valid 10-digit mobile number');

            return null;
        }
        $this->mobile_number = $canonicalMobile;
        $this->email = mb_strtolower(trim($this->email));
        $this->referral_code = ReferralService::normalizeCode($this->referral_code);
        $useReferral = ReferralSettings::enabled() && $this->referral_code !== '';

        $validated = $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'mobile_number' => ['required', 'string', $mobileDirectory->rule()],
            'email' => ['required', 'email:filter', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'confirmed', Password::defaults()],
            'terms' => ['accepted'],
            'referral_code' => ['nullable', 'string', 'max:32', function (string $attribute, mixed $value, \Closure $fail) use ($useReferral, $referrals): void {
                if ($useReferral && $referrals->findCode((string) $value) === null) {
                    $fail("That referral code doesn't look right. Check it and try again.");
                }
            }],
        ], [
            'terms.accepted' => 'You must accept the terms and conditions.',
        ]);

        // Never accept role/permission from the client.
        $profile = $portal->registerFromStorefront([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'mobile_number' => $validated['mobile_number'],
            'password' => $validated['password'],
            'terms_accepted_at' => now(),
            'terms_version' => config('naatibasket.terms_version', '1.0'),
        ]);

        if ($useReferral) {
            $referrals->attach($profile->user, $this->referral_code, 'signup');
        }

        Auth::login($profile->user);

        $request = request();
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        return $this->redirect($redirector->url($profile->user), navigate: false);
    }

    public function render(): View
    {
        return view('storefrontend.pages.register', [
            'termsVersion' => config('naatibasket.terms_version', '1.0'),
            'referralEnabled' => ReferralSettings::enabled(),
            'passwordStrength' => $this->passwordStrength(),
        ])->layout('storefrontend.layouts.app', [
            'title' => 'Create Your Account — '.brand()->name(),
            'description' => 'Join '.brand()->name().' and enjoy fresh vegetables harvested at dawn, delivered straight to your kitchen.',
            'bodyClass' => 'page-body page-body--auth page-register',
            'styles' => ['tokens', 'base', 'layout', 'components', 'pages', 'auth-pages'],
            'pageScript' => 'auth-chrome',
            'robots' => 'noindex',
        ]);
    }

    private function passwordStrength(): int
    {
        $password = $this->password;

        if ($password === '') {
            return 0;
        }

        $basics = strlen($password) >= 8
            && preg_match('/[A-Za-z]/', $password)
            && preg_match('/\d/', $password);

        if (! $basics) {
            return 1;
        }

        $extra = strlen($password) >= 12
            || preg_match('/[^A-Za-z0-9]/', $password)
            || (preg_match('/[a-z]/', $password) && preg_match('/[A-Z]/', $password));

        return $extra ? 3 : 2;
    }
}
