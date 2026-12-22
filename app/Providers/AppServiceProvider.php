<?php

namespace App\Providers;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\AdminRole;
use App\Http\Middleware\EnsureWebviewSession;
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
        $this->app->bind(PaymentGatewayInterface::class, function ($app): PaymentGatewayInterface {
            if ($app->environment('testing') && (string) config('payment.gateway') === 'sandbox') {
                return $app->make(SandboxPaymentGateway::class);
            }

            return $app->make(RazorpayPaymentGateway::class);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Livewire::addPersistentMiddleware([
            EnsureWebviewSession::class,
        ]);

        // Opt-in (FORCE_HTTPS=true) for a proxy that does not send X-Forwarded-Proto. Never on by default:
        // it would break direct local http requests, and trusted proxies already provide the right scheme.
        if ((bool) config('app.force_https')
            && ! $this->app->runningInConsole()
            && ! $this->app->environment('testing')) {
            URL::forceScheme('https');
        }

        Paginator::defaultView('vendor.pagination.default');
        Paginator::defaultSimpleView('vendor.pagination.default-simple');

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
    }
}
