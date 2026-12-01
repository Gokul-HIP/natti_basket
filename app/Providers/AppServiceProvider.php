<?php

namespace App\Providers;

use App\Enums\AdminRole;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::before(function ($user, string $ability): ?bool {
            if (! method_exists($user, 'hasRole')) {
                return null;
            }

            try {
                return $user->hasRole(AdminRole::SuperAdmin->value) ? true : null;
            } catch (\Throwable) {
                return null;
            }
        });
    }
}
