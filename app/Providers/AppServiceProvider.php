<?php

namespace App\Providers;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\AdminRole;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\DeliveryPartner;
use App\Models\InventoryTransfer;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\Product;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\SupportTicket;
use App\Models\User;
use App\Policies\AreaPolicy;
use App\Policies\CategoryPolicy;
use App\Policies\CityPolicy;
use App\Policies\CustomerAddressPolicy;
use App\Policies\CustomerPolicy;
use App\Policies\DeliveryPartnerPolicy;
use App\Policies\InventoryTransferPolicy;
use App\Policies\LocalStorePolicy;
use App\Policies\OrderPolicy;
use App\Policies\ProductPolicy;
use App\Policies\RolePolicy;
use App\Policies\ServiceAreaPolicy;
use App\Policies\StaffPolicy;
use App\Policies\StoreInventoryPolicy;
use App\Policies\SupportTicketPolicy;
use App\Services\RazorpayPaymentGateway;
use App\Services\SandboxPaymentGateway;
use App\Services\SettingValueStore;
use App\Services\StorefrontSearchService;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(SettingValueStore::class);

        $this->app->bind(PaymentGatewayInterface::class, function ($app): PaymentGatewayInterface {
            if ($app->environment('testing') && (string) config('payment.gateway') === 'sandbox') {
                return $app->make(SandboxPaymentGateway::class);
            }

            return $app->make(RazorpayPaymentGateway::class);
        });
    }

    /**
     * Generate https URLs when this request is for the public https host.
     *
     * The same .env can then serve a tunnel (APP_URL=https://tunnel…) and a direct local request
     * (http://127.0.0.1:8000): only a request whose host equals the APP_URL host is forced to https.
     * FORCE_HTTPS=true is an explicit override that forces https for every host. Trusted-proxy
     * X-Forwarded-Proto / CF-Visitor https requests are handled by the proxy middleware.
     */
    private function forceHttpsSchemeWhenRequired(): void
    {
        if ((bool) config('app.force_https') || $this->requestHostMatchesHttpsAppUrl()) {
            URL::forceScheme('https');
        }
    }

    private function requestHostMatchesHttpsAppUrl(): bool
    {
        $appUrl = trim((string) config('app.url'));

        if (! str_starts_with(strtolower($appUrl), 'https://')) {
            return false;
        }

        $appHost = parse_url($appUrl, PHP_URL_HOST);

        return is_string($appHost)
            && $appHost !== ''
            && strtolower(rtrim($appHost, '.')) === strtolower(rtrim($this->app->make('request')->getHost(), '.'));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (! $this->app->runningInConsole() && ! $this->app->environment('testing')) {
            $this->forceHttpsSchemeWhenRequired();
        }

        Paginator::defaultView('vendor.pagination.default');
        Paginator::defaultSimpleView('vendor.pagination.default-simple');

        $clearFuzzy = static fn () => StorefrontSearchService::clearCache();
        Product::saved($clearFuzzy);
        Product::deleted($clearFuzzy);
        Category::saved($clearFuzzy);
        Category::deleted($clearFuzzy);

        if ($this->app->environment('production')) {
            $this->app->make(PaymentGatewayInterface::class);
        }

        try {
            $brandName = brand()->name();
            config([
                'app.name' => $brandName,
                'mail.from.name' => $brandName,
            ]);
        } catch (\Throwable) {
            // Gracefully fall back before migrations/tables exist.
        }

        Gate::policy(User::class, StaffPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(CustomerProfile::class, CustomerPolicy::class);
        Gate::policy(CustomerAddress::class, CustomerAddressPolicy::class);
        Gate::policy(City::class, CityPolicy::class);
        Gate::policy(Area::class, AreaPolicy::class);
        Gate::policy(ServiceArea::class, ServiceAreaPolicy::class);
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(LocalStore::class, LocalStorePolicy::class);
        Gate::policy(DeliveryPartner::class, DeliveryPartnerPolicy::class);
        Gate::policy(StoreInventory::class, StoreInventoryPolicy::class);
        Gate::policy(InventoryTransfer::class, InventoryTransferPolicy::class);
        Gate::policy(Order::class, OrderPolicy::class);
        Gate::policy(SupportTicket::class, SupportTicketPolicy::class);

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

        \Illuminate\Support\Facades\Event::listen(
            \Illuminate\Auth\Events\Login::class,
            static function (\Illuminate\Auth\Events\Login $event): void {
                if ($event->user instanceof User) {
                    \App\Services\Auth\LoginOtpService::clearCooldownForUser($event->user);
                }
                if (request()->hasSession()) {
                    session()->flash('naati_clear_auth_cooldown', true);
                }
            },
        );

        \Illuminate\Support\Facades\Event::listen(
            \Illuminate\Auth\Events\Logout::class,
            static function (\Illuminate\Auth\Events\Logout $event): void {
                if ($event->user instanceof User) {
                    \App\Services\Auth\LoginOtpService::clearCooldownForUser($event->user);
                }
                if (request()->hasSession()) {
                    session()->flash('naati_clear_auth_cooldown', true);
                }
            },
        );
    }
}
