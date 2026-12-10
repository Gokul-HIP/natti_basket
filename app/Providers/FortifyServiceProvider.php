<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\AgronomistRole;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        $this->app->singleton(LoginResponseContract::class, function () {
            return new class implements LoginResponseContract
            {
                public function toResponse($request)
                {
                    $user = $request->user();
                    if (
                        $user !== null
                        && $user->hasRole(AgronomistRole::Agronomist->value)
                        && ! $user->hasRole(AdminRole::SuperAdmin->value)
                    ) {
                        return redirect()->intended(route('agronomist.dashboard'));
                    }

                    return redirect()->intended(config('fortify.home', '/admin/dashboard'));
                }
            };
        });

        // Authentication views
        Fortify::loginView(fn () => view('auth.login'));

        Fortify::requestPasswordResetLinkView(
            fn () => view('auth.forgot-password')
        );

        Fortify::resetPasswordView(
            fn ($request) => view('auth.reset-password', [
                'request' => $request,
            ])
        );

        // Enforce password + account status verification without leaking account existence
        Fortify::authenticateUsing(function (Request $request): ?User {
            $email = Str::lower((string) $request->input(Fortify::username()));
            $user = User::where('email', $email)->first();

            if (! $user || ! Hash::check((string) $request->input('password'), $user->password)) {
                return null;
            }

            if (! $user->canAuthenticate()) {
                $status = $user->resolvedStatus();
                $message = match ($status) {
                    AccountStatus::Suspended => 'Your account has been suspended. Please contact an administrator.',
                    AccountStatus::Inactive => 'Your account is currently inactive. Please contact an administrator.',
                    AccountStatus::PendingActivation => 'Your account is pending activation. Please complete password setup using your invitation link.',
                    default => __('auth.failed'),
                };

                throw ValidationException::withMessages([
                    Fortify::username() => [$message],
                ]);
            }

            if ($user->hasRole(AgronomistRole::Agronomist->value)) {
                $agronomist = $user->agronomistProfile()->first();
                if ($agronomist === null || ! $agronomist->is_active || ! $agronomist->portal_access_enabled) {
                    throw ValidationException::withMessages([
                        Fortify::username() => ['Your agronomist portal access is currently inactive or suspended. Please contact an administrator.'],
                    ]);
                }
            }

            return $user;
        });

        // Track last login timestamp and IP safely
        Event::listen(Login::class, function (Login $event): void {
            $user = $event->user;

            if (! $user instanceof User) {
                return;
            }

            try {
                if (Schema::hasColumn('users', 'last_login_at')) {
                    $user->forceFill([
                        'last_login_at' => now(),
                        'last_login_ip' => request()?->ip(),
                    ])->saveQuietly();
                }
            } catch (\Throwable) {
                // Ignore gracefully if users migration has not yet run on a database connection.
            }
        });

        // Existing Fortify actions
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        // Login rate limiter
        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(
                Str::lower($request->input(Fortify::username())).'|'.$request->ip()
            );

            return Limit::perMinute(5)->by($throttleKey);
        });

        // Two-factor rate limiter
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by(
                $request->session()->get('login.id')
            );
        });

        // Passkeys rate limiter
        RateLimiter::for('passkeys', function (Request $request) {
            $credentialId = $request->input('credential.id');

            return Limit::perMinute(10)->by(
                ($credentialId ?: $request->session()->getId()).'|'.$request->ip()
            );
        });
    }
}
