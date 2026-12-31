<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Models\User;
use App\Services\Auth\PasswordLoginService;
use App\Services\Auth\PostAuthenticationRedirector;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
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
                    return app(PostAuthenticationRedirector::class)->redirect($request->user());
                }
            };
        });

        // Shared storefront-styled authentication views (customers + staff).
        Fortify::loginView(fn () => view('storefrontend.auth.login-page'));

        Fortify::requestPasswordResetLinkView(
            fn () => view('storefrontend.auth.forgot-password-page')
        );

        Fortify::resetPasswordView(function (Request $request) {
            $email = trim((string) $request->query('email', old('email', '')));
            $token = (string) $request->route('token', '');
            $tokenInvalid = false;

            if ($email !== '' && $token !== '') {
                $user = User::query()->where('email', $email)->first();
                $tokenInvalid = ! $user || ! \Illuminate\Support\Facades\Password::broker()->tokenExists($user, $token);
            }

            return view('storefrontend.auth.reset-password-page', [
                'request' => $request,
                'tokenInvalid' => $tokenInvalid,
            ]);
        });

        Fortify::authenticateUsing(function (Request $request): ?User {
            $identifier = trim((string) $request->input(
                'login',
                $request->input(Fortify::username(), '')
            ));

            $password = (string) $request->input('password');

            try {
                return app(PasswordLoginService::class)->attempt($identifier, $password);
            } catch (ValidationException $exception) {
                $messages = $exception->errors();
                $first = $messages['identifier'][0] ?? __('auth.failed');

                throw ValidationException::withMessages([
                    Fortify::username() => [$first],
                    'identifier' => [$first],
                ]);
            }
        });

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
                // Ignore gracefully if users migration has not yet run.
            }
        });

        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        RateLimiter::for('login', function (Request $request) {
            $identity = (string) $request->input('login', $request->input(Fortify::username(), ''));
            $throttleKey = Str::transliterate(Str::lower($identity).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by(
                $request->session()->get('login.id')
            );
        });

        RateLimiter::for('passkeys', function (Request $request) {
            $credentialId = $request->input('credential.id');

            return Limit::perMinute(10)->by(
                ($credentialId ?: $request->session()->getId()).'|'.$request->ip()
            );
        });

        RateLimiter::for('otp', function (Request $request) {
            return Limit::perMinute(3)->by($request->ip());
        });

        RateLimiter::for('whatsapp-order-link', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });
    }
}
