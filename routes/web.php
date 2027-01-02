<?php

use App\Http\Controllers\Admin\BlogImageController as AdminBlogImageController;
use App\Http\Controllers\Admin\CatalogueMediaController;
use App\Http\Controllers\Admin\PartnerMediaController;
use App\Http\Controllers\InvoiceDownloadController;
use App\Http\Controllers\RazorpayWebhookController;
use App\Http\Controllers\Storefront\BlogImageController as StorefrontBlogImageController;
use App\Http\Controllers\Storefront\CartController as StorefrontCartController;
use App\Http\Controllers\Storefront\CatalogueMediaController as StorefrontCatalogueMediaController;
use App\Http\Controllers\Storefront\ProductsApiController as StorefrontProductsApiController;
use App\Http\Controllers\Storefront\StorefrontProductDetailApiController;
use App\Http\Controllers\Storefront\ReferralLinkController;
use App\Http\Controllers\Storefront\SearchSuggestController as StorefrontSearchSuggestController;
use App\Http\Controllers\Storefront\SubscriptionApiController as StorefrontSubscriptionApiController;
use App\Http\Controllers\Storefront\WishlistController as StorefrontWishlistController;
use App\Http\Controllers\SupportTicketAttachmentController;
use App\Http\Controllers\WhatsJetWebhookController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureActiveAgronomist;
use App\Http\Middleware\EnsureNotAgronomist;
use App\Livewire\Admin\Agronomists\Form as AgronomistForm;
use App\Livewire\Admin\Agronomists\Index as AgronomistsIndex;
use App\Livewire\Admin\Agronomists\Show as AgronomistShow;
use App\Livewire\Admin\AuditLogs\Index as AuditLogsIndex;
use App\Livewire\Admin\Blogs\Form as BlogForm;
use App\Livewire\Admin\Blogs\Index as BlogsIndex;
use App\Livewire\Admin\Blogs\Preview as BlogPreview;
use App\Livewire\Admin\Cashback\Index as CashbackIndex;
use App\Livewire\Admin\Categories\Index as CategoriesIndex;
use App\Livewire\Admin\Coupons\Index as CouponsIndex;
use App\Livewire\Admin\Customers\AddressesIndex as CustomerAddressesIndex;
use App\Livewire\Admin\Customers\Form as CustomerForm;
use App\Livewire\Admin\Customers\Index as CustomersIndex;
use App\Livewire\Admin\Customers\Show as CustomerShow;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\Deals\Index as DealsIndex;
use App\Livewire\Admin\Deliveries\Index as DeliveriesIndex;
use App\Livewire\Admin\DeliveryPartners\Form as DeliveryPartnerForm;
use App\Livewire\Admin\DeliveryPartners\Index as DeliveryPartnersIndex;
use App\Livewire\Admin\DeliveryPartners\Show as DeliveryPartnerShow;
use App\Livewire\Admin\FreeGifts\Index as FreeGiftsIndex;
use App\Livewire\Admin\Subscriptions\Index as SubscriptionsIndex;
use App\Livewire\Admin\Subscriptions\PacksIndex as SubscriptionPacksIndex;
use App\Livewire\Admin\Subscriptions\PacksShow as SubscriptionPacksShow;
use App\Livewire\Admin\Subscriptions\Show as SubscriptionsShow;
use App\Livewire\Admin\Inventory\Index as InventoryIndex;
use App\Livewire\Admin\Inventory\Movements as InventoryMovements;
use App\Livewire\Admin\Inventory\StoreShow as InventoryStoreShow;
use App\Livewire\Admin\Inventory\TransferCreate as InventoryTransferCreate;
use App\Livewire\Admin\Inventory\Transfers as InventoryTransfers;
use App\Livewire\Admin\Inventory\TransferShow as InventoryTransferShow;
use App\Livewire\Admin\LastMinuteAdditions\Index as LastMinuteAdditionsIndex;
use App\Livewire\Admin\LocalStores\Form as LocalStoreForm;
use App\Livewire\Admin\LocalStores\Index as LocalStoresIndex;
use App\Livewire\Admin\LocalStores\Orders as LocalStoreOrders;
use App\Livewire\Admin\LocalStores\Partners as LocalStorePartners;
use App\Livewire\Admin\LocalStores\Show as LocalStoreShow;
use App\Livewire\Admin\LocalStores\Staff as LocalStoreStaff;
use App\Livewire\Admin\Notifications\Index as NotificationsIndex;
use App\Livewire\Admin\Notifications\Settings as NotificationsSettings;
use App\Livewire\Admin\Orders\Create as OrdersCreate;
use App\Livewire\Admin\Orders\Index as OrdersIndex;
use App\Livewire\Admin\Orders\Show as OrdersShow;
use App\Livewire\Admin\PartnerWorkspace\Dashboard as PartnerWorkspaceDashboard;
use App\Livewire\Admin\PartnerWorkspace\Deliveries as PartnerWorkspaceDeliveries;
use App\Livewire\Admin\PartnerWorkspace\DeliveryShow as PartnerWorkspaceDeliveryShow;
use App\Livewire\Admin\PartnerWorkspace\History as PartnerWorkspaceHistory;
use App\Livewire\Admin\PartnerWorkspace\Profile as PartnerWorkspaceProfile;
use App\Livewire\Admin\Payments\Index as PaymentsIndex;
use App\Livewire\Admin\Products\Form as ProductForm;
use App\Livewire\Admin\Products\Index as ProductsIndex;
use App\Livewire\Admin\Products\Show as ProductShow;
use App\Livewire\Admin\ProductVerifications\Index as ProductVerificationsIndex;
use App\Livewire\Admin\Profile;
use App\Livewire\Admin\Recipes\Form as RecipeForm;
use App\Livewire\Admin\Recipes\Index as RecipesIndex;
use App\Livewire\Admin\Recipes\Show as RecipeShow;
use App\Livewire\Admin\Referrals\Index as ReferralsIndex;
use App\Livewire\Admin\Refunds\Index as RefundsIndex;
use App\Livewire\Admin\Reports\Index as ReportsIndex;
use App\Livewire\Admin\Reports\PackageSales as ReportsPackageSales;
use App\Livewire\Admin\Reports\PaymentCollections as ReportsPaymentCollections;
use App\Livewire\Admin\Reports\ProductSales as ReportsProductSales;
use App\Livewire\Admin\Reports\RefundSummary as ReportsRefundSummary;
use App\Livewire\Admin\Reports\RevenueSummary as ReportsRevenueSummary;
use App\Livewire\Admin\Reports\WeeklyBasketSales as ReportsWeeklyBasketSales;
use App\Livewire\Admin\Roles\Index as RolesIndex;
use App\Livewire\Admin\Roles\Matrix as RolesMatrix;
use App\Livewire\Admin\Roles\Show as RolesShow;
use App\Livewire\Admin\ServiceAreas\AreasIndex as ServiceAreasAreasIndex;
use App\Livewire\Admin\ServiceAreas\CitiesIndex as ServiceAreasCitiesIndex;
use App\Livewire\Admin\ServiceAreas\Index as ServiceAreasIndex;
use App\Livewire\Admin\ServiceAreas\PincodeTester as ServiceAreasPincodeTester;
use App\Livewire\Admin\Settings\DeliveryRefundPolicies;
use App\Livewire\Admin\Settings\Index as SettingsIndex;
use App\Livewire\Admin\Staff\Form as StaffForm;
use App\Livewire\Admin\Staff\Index as StaffIndex;
use App\Livewire\Admin\Staff\Show as StaffShow;
use App\Livewire\Admin\SupportTickets\Index as SupportTicketsIndex;
use App\Livewire\Admin\SupportTickets\Show as SupportTicketShow;
use App\Livewire\Admin\WeeklyBaskets\Index as WeeklyBasketsIndex;
use App\Livewire\AgronomistPortal\AssignedProducts as AgronomistAssignedProducts;
use App\Livewire\AgronomistPortal\Dashboard as AgronomistDashboard;
use App\Livewire\AgronomistPortal\Profile as AgronomistProfile;
use App\Livewire\AgronomistPortal\ReviewHistory as AgronomistReviewHistory;
use App\Livewire\AgronomistPortal\ReviewProduct as AgronomistReviewProduct;
use App\Livewire\Storefront\Address as StorefrontAddress;
use App\Livewire\Storefront\BlogIndex as StorefrontBlogIndex;
use App\Livewire\Storefront\BlogShow as StorefrontBlogShow;
use App\Livewire\Storefront\Cart as StorefrontCart;
use App\Livewire\Storefront\Checkout as StorefrontCheckout;
use App\Livewire\Storefront\ErrorPage as StorefrontErrorPage;
use App\Livewire\Storefront\Home as StorefrontHome;
use App\Livewire\Storefront\NotFound as StorefrontNotFound;
use App\Livewire\Storefront\OrderConfirmation as StorefrontOrderConfirmation;
use App\Livewire\Storefront\Orders as StorefrontOrders;
use App\Livewire\Storefront\Product as StorefrontProduct;
use App\Livewire\Storefront\Profile as StorefrontProfile;
use App\Livewire\Storefront\Referral as StorefrontReferral;
use App\Livewire\Storefront\Subscribe as StorefrontSubscribe;
use App\Livewire\Storefront\SubscriptionConfirmed as StorefrontSubscriptionConfirmed;
use App\Livewire\Storefront\Register as StorefrontRegister;
use App\Livewire\Storefront\Support\Create as StorefrontSupportCreate;
use App\Livewire\Storefront\Support\Index as StorefrontSupportIndex;
use App\Livewire\Storefront\Support\Show as StorefrontSupportShow;
use App\Livewire\Storefront\Wallet as StorefrontWallet;
use App\Livewire\Storefront\Wishlist as StorefrontWishlist;
use App\Livewire\Webview\Address as WebviewAddress;
use App\Livewire\Webview\Cart as WebviewCart;
use App\Livewire\Webview\Checkout as WebviewCheckout;
use App\Livewire\Webview\OrderConfirmation as WebviewOrderConfirmation;
use App\Livewire\Webview\Refer as WebviewRefer;
use App\Livewire\Webview\Shop as WebviewShop;
use App\Livewire\Webview\Wallet as WebviewWallet;
use App\Services\SystemSettingService;
use Illuminate\Support\Facades\Route;

/*
| Customer storefront. Shared Fortify /login uses storefront Livewire auth UI.
| welcome.blade.php is unused but retained.
*/
Route::livewire('/', StorefrontHome::class)->name('storefront.home');
Route::get('/api/storefront/products', StorefrontProductsApiController::class)
    ->middleware('throttle:60,1')
    ->name('api.storefront.products');
Route::get('/api/storefront/products/line-details', [StorefrontProductDetailApiController::class, 'batch'])
    ->middleware('throttle:60,1')
    ->name('api.storefront.products.line-details');
Route::get('/api/storefront/products/{productId}/line-detail', StorefrontProductDetailApiController::class)
    ->whereNumber('productId')
    ->middleware('throttle:60,1')
    ->name('api.storefront.products.line-detail');
Route::get('/api/storefront/search/suggest', StorefrontSearchSuggestController::class)
    ->middleware('throttle:60,1')
    ->name('api.storefront.search.suggest');
Route::livewire('/product', StorefrontProduct::class)->name('storefront.product');
Route::get('/storefront/catalogue-media/{path}', StorefrontCatalogueMediaController::class)
    ->where('path', '.*')
    ->name('storefront.catalogue.media');
Route::livewire('/cart', StorefrontCart::class)->name('storefront.cart');
Route::livewire('/checkout', StorefrontCheckout::class)->name('storefront.checkout');
Route::livewire('/subscribe', StorefrontSubscribe::class)->name('storefront.subscribe');
Route::livewire('/subscription/confirmed', StorefrontSubscriptionConfirmed::class)
    ->middleware(['auth', EnsureAccountIsActive::class])
    ->name('storefront.subscription-confirmed');
Route::get('/api/storefront/subscription/quote', [StorefrontSubscriptionApiController::class, 'quote'])
    ->middleware('throttle:30,1')
    ->name('storefront.subscription.quote');
Route::post('/api/storefront/subscription/auto-renew', [StorefrontSubscriptionApiController::class, 'toggleAutoRenew'])
    ->middleware(['auth', EnsureAccountIsActive::class])
    ->name('storefront.subscription.auto-renew');
Route::post('/api/storefront/subscription/vacations', [StorefrontSubscriptionApiController::class, 'addVacation'])
    ->middleware(['auth', EnsureAccountIsActive::class])
    ->name('storefront.subscription.vacations.store');
Route::delete('/api/storefront/subscription/vacations/{pauseId}', [StorefrontSubscriptionApiController::class, 'cancelVacation'])
    ->whereNumber('pauseId')
    ->middleware(['auth', EnsureAccountIsActive::class])
    ->name('storefront.subscription.vacations.destroy');
Route::post('/api/storefront/subscription/slot', [StorefrontSubscriptionApiController::class, 'changeSlot'])
    ->middleware(['auth', EnsureAccountIsActive::class])
    ->name('storefront.subscription.slot.update');
Route::livewire('/order-confirmation', StorefrontOrderConfirmation::class)->name('storefront.order-confirmation');
Route::post('/webhooks/razorpay', RazorpayWebhookController::class)->name('webhooks.razorpay');

// WhatsApp webhook (stateless /m/{token} ordering pages live in routes/whatsapp.php)
Route::post('/webhooks/whatsjet/{secret}', WhatsJetWebhookController::class)->name('webhooks.whatsjet');
// Whatsapp wishlist
Route::livewire('/wishlist', StorefrontWishlist::class)->name('storefront.wishlist');
Route::livewire('/blog', StorefrontBlogIndex::class)->name('storefront.blog.index');
Route::livewire('/blog/{slug}', StorefrontBlogShow::class)->name('storefront.blog.show');
Route::get('/blog-images/{image}', StorefrontBlogImageController::class)
    ->whereNumber('image')
    ->name('storefront.blog.image');
Route::livewire('/address', StorefrontAddress::class)->name('storefront.address');
Route::middleware(['auth', EnsureAccountIsActive::class])->group(function (): void {
    Route::livewire('/profile', StorefrontProfile::class)->name('storefront.profile');
    Route::livewire('/support', StorefrontSupportIndex::class)->name('storefront.support.index');
    Route::livewire('/support/new', StorefrontSupportCreate::class)->name('storefront.support.create');
    Route::livewire('/support/{ticketCode}', StorefrontSupportShow::class)->name('storefront.support.show');
    Route::get('/support-attachments/{attachment}', [SupportTicketAttachmentController::class, 'download'])
        ->name('support.attachments.download');
    Route::get('/support-attachments/{attachment}/inline', [SupportTicketAttachmentController::class, 'inline'])
        ->name('support.attachments.inline');
    Route::get('/wishlist/status', [StorefrontWishlistController::class, 'status'])
        ->name('storefront.wishlist.status');
    Route::post('/wishlist/{product}', [StorefrontWishlistController::class, 'toggle'])
        ->name('storefront.wishlist.toggle');
    Route::delete('/wishlist/{product}', [StorefrontWishlistController::class, 'destroy'])
        ->name('storefront.wishlist.destroy');
    Route::get('/cart/status', [StorefrontCartController::class, 'status'])
        ->name('storefront.cart.status');
    Route::post('/cart/items', [StorefrontCartController::class, 'store'])
        ->name('storefront.cart.items.store');
    Route::patch('/cart/items/{cartItem}', [StorefrontCartController::class, 'update'])
        ->name('storefront.cart.items.update');
    Route::delete('/cart/items/{cartItem}', [StorefrontCartController::class, 'destroy'])
        ->name('storefront.cart.items.destroy');
    Route::post('/cart/merge', [StorefrontCartController::class, 'merge'])
        ->name('storefront.cart.merge');
    Route::post('/cart/baskets', [StorefrontCartController::class, 'storeBasket'])
        ->name('storefront.cart.baskets.store');
    Route::patch('/cart/baskets/{cartWeeklyBasketLine}', [StorefrontCartController::class, 'updateBasket'])
        ->name('storefront.cart.baskets.update');
    Route::delete('/cart/baskets/{cartWeeklyBasketLine}', [StorefrontCartController::class, 'destroyBasket'])
        ->name('storefront.cart.baskets.destroy');
});
Route::livewire('/orders', StorefrontOrders::class)->name('storefront.orders');
Route::get('/orders/{orderCode}/invoice', [InvoiceDownloadController::class, 'forCustomer'])
    ->middleware(['auth', EnsureAccountIsActive::class])
    ->name('storefront.orders.invoice');
Route::livewire('/orders/{orderCode}', StorefrontOrders::class)->name('storefront.orders.show');
Route::livewire('/wallet', StorefrontWallet::class)->name('storefront.wallet');
Route::livewire('/referral', StorefrontReferral::class)->name('storefront.referral');
Route::get('/r/{code}', ReferralLinkController::class)
    ->where('code', '[A-Za-z0-9-]{1,32}')
    ->name('referral.link');
Route::redirect('/storefront/login', '/login')->name('storefront.login');
Route::livewire('/register', StorefrontRegister::class)->name('storefront.register');
Route::livewire('/storefront/404', StorefrontNotFound::class)->name('storefront.404');
Route::livewire('/storefront/error', StorefrontErrorPage::class)->name('storefront.error');

Route::get('/maintenance', function (SystemSettingService $settings) {
    $state = $settings->maintenanceState();

    return response()->view('maintenance', [
        'message' => $state['message'],
        'endTime' => $state['end_time'],
    ], $state['enabled'] ? 503 : 200);
})->name('maintenance');

Route::middleware(['auth', EnsureAccountIsActive::class, EnsureNotAgronomist::class, 'permission:dashboard.view'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function (): void {
        Route::redirect('/', '/admin/dashboard');

        Route::livewire('/dashboard', Dashboard::class)->name('dashboard');
        Route::livewire('/profile', Profile::class)->name('profile');

        Route::middleware('permission:customers.view')->group(function (): void {
            Route::livewire('/customers', CustomersIndex::class)->name('customers.index');
            Route::livewire('/customers/create', CustomerForm::class)
                ->middleware('permission:customers.create')
                ->name('customers.create');
            Route::livewire('/customers/{customer}', CustomerShow::class)->name('customers.show');
            Route::livewire('/customers/{customer}/edit', CustomerForm::class)
                ->middleware('permission:customers.update')
                ->name('customers.edit');

            Route::livewire('/customer-addresses', CustomerAddressesIndex::class)->name('customer-addresses.index');
        });

        Route::middleware('permission:staff.view')->group(function (): void {
            Route::livewire('/staff', StaffIndex::class)->name('staff.index');
            Route::livewire('/staff/create', StaffForm::class)
                ->middleware('permission:staff.create')
                ->name('staff.create');
            Route::livewire('/staff/{user}', StaffShow::class)->name('staff.show');
            Route::livewire('/staff/{user}/edit', StaffForm::class)
                ->middleware('permission:staff.update')
                ->name('staff.edit');
        });

        Route::middleware('permission:roles.view')->group(function (): void {
            Route::livewire('/roles', RolesIndex::class)->name('roles.index');
            Route::livewire('/roles/matrix', RolesMatrix::class)->name('roles.matrix');
            Route::livewire('/roles/{role}', RolesShow::class)->name('roles.show');
        });

        Route::livewire('/audit-logs', AuditLogsIndex::class)
            ->middleware('permission:audit-logs.view')
            ->name('audit-logs.index');

        Route::get('/search', \App\Http\Controllers\Admin\TopbarSearchController::class)
            ->middleware('throttle:60,1')
            ->name('search');

        Route::middleware('permission:notifications.view|delivery-partners.workspace')->group(function (): void {
            Route::livewire('/notifications', NotificationsIndex::class)->name('notifications.index');
            Route::livewire('/notifications/settings', NotificationsSettings::class)
                ->middleware('permission:notifications.settings.view')
                ->name('notifications.settings');
        });

        Route::middleware('permission:support.view')->group(function (): void {
            Route::livewire('/support-tickets', SupportTicketsIndex::class)->name('support-tickets.index');
            Route::livewire('/support-tickets/{ticket}', SupportTicketShow::class)->name('support-tickets.show');
        });

        Route::prefix('service-areas')->name('service-areas.')->group(function (): void {
            Route::livewire('/', ServiceAreasIndex::class)
                ->middleware('permission:service-areas.view')
                ->name('index');
            Route::livewire('/cities', ServiceAreasCitiesIndex::class)
                ->middleware('permission:service-areas.view')
                ->name('cities');
            Route::livewire('/areas', ServiceAreasAreasIndex::class)
                ->middleware('permission:service-areas.view')
                ->name('areas');
            Route::livewire('/pincode-test', ServiceAreasPincodeTester::class)
                ->middleware('permission:service-areas.test-pincode')
                ->name('pincode-test');
        });

        Route::livewire('/categories', CategoriesIndex::class)
            ->middleware('permission:categories.view')
            ->name('categories.index');

        Route::livewire('/coupons', CouponsIndex::class)
            ->middleware('permission:coupons.view')
            ->name('coupons.index');

        Route::livewire('/cashback', CashbackIndex::class)
            ->middleware('permission:cashback.view')
            ->name('cashback.index');

        Route::livewire('/referrals', ReferralsIndex::class)
            ->middleware('permission:referral.view')
            ->name('referrals.index');

        Route::livewire('/deals', DealsIndex::class)
            ->middleware('permission:deals.view')
            ->name('deals.index');

        Route::livewire('/last-minute-additions', LastMinuteAdditionsIndex::class)
            ->middleware('permission:last-minute-additions.manage')
            ->name('last-minute-additions.index');

        Route::livewire('/free-gifts', FreeGiftsIndex::class)
            ->middleware('permission:free-gifts.manage')
            ->name('free-gifts.index');

        Route::livewire('/weekly-baskets', WeeklyBasketsIndex::class)
            ->middleware('permission:weekly-baskets.manage')
            ->name('weekly-baskets.index');

        Route::middleware('permission:subscriptions.manage')->group(function (): void {
            Route::livewire('/subscriptions', SubscriptionsIndex::class)->name('subscriptions.index');
            Route::get('/subscriptions/settings', fn () => redirect()->route('admin.subscriptions.index', ['settings' => 1]))
                ->name('subscriptions.settings');
            Route::get('/subscriptions/packs', fn () => redirect()->route('admin.subscriptions.index'))
                ->name('subscriptions.packs.index');
            Route::get('/subscriptions/packs/{pack}', fn () => redirect()->route('admin.subscriptions.index'))
                ->name('subscriptions.packs.show');
            Route::livewire('/subscriptions/{subscription}', SubscriptionsShow::class)->name('subscriptions.show');
        });

        Route::middleware('permission:products.view')->group(function (): void {
            Route::livewire('/products', ProductsIndex::class)->name('products.index');
            Route::livewire('/products/create', ProductForm::class)
                ->middleware('permission:products.create')
                ->name('products.create');
            Route::livewire('/products/{product}', ProductShow::class)->name('products.show');
            Route::livewire('/products/{product}/edit', ProductForm::class)
                ->middleware('permission:products.update')
                ->name('products.edit');
        });

        Route::get('/catalogue-media/{path}', CatalogueMediaController::class)
            ->middleware('permission:products.view|agronomists.view|product-verifications.view|recipes.view')
            ->where('path', '.*')
            ->name('catalogue.media');

        Route::middleware('permission:agronomists.view')->group(function (): void {
            Route::livewire('/agronomists', AgronomistsIndex::class)->name('agronomists.index');
            Route::livewire('/agronomists/create', AgronomistForm::class)
                ->middleware('permission:agronomists.create')
                ->name('agronomists.create');
            Route::livewire('/agronomists/{agronomist}', AgronomistShow::class)->name('agronomists.show');
            Route::livewire('/agronomists/{agronomist}/edit', AgronomistForm::class)
                ->middleware('permission:agronomists.update')
                ->name('agronomists.edit');
        });

        Route::livewire('/product-verifications', ProductVerificationsIndex::class)
            ->middleware('permission:product-verifications.view')
            ->name('product-verifications.index');

        Route::middleware('permission:recipes.view')->group(function (): void {
            Route::livewire('/recipes', RecipesIndex::class)->name('recipes.index');
            Route::livewire('/recipes/create', RecipeForm::class)
                ->middleware('permission:recipes.create')
                ->name('recipes.create');
            Route::livewire('/recipes/{recipe}', RecipeShow::class)->name('recipes.show');
            Route::livewire('/recipes/{recipe}/edit', RecipeForm::class)
                ->middleware('permission:recipes.update')
                ->name('recipes.edit');
        });

        Route::middleware('permission:blogs.view')->group(function (): void {
            Route::livewire('/blogs', BlogsIndex::class)->name('blogs.index');
            Route::get('/blogs/images/{image}', AdminBlogImageController::class)->name('blogs.images.show');
            Route::livewire('/blogs/create', BlogForm::class)
                ->middleware('permission:blogs.create')
                ->name('blogs.create');
            Route::livewire('/blogs/{blog}/preview', BlogPreview::class)->name('blogs.preview');
            Route::livewire('/blogs/{blog}/edit', BlogForm::class)
                ->middleware('permission:blogs.update')
                ->name('blogs.edit');
        });

        Route::middleware('permission:local-stores.view|local-stores.view-own')->group(function (): void {
            Route::livewire('/local-stores', LocalStoresIndex::class)->name('local-stores.index');
            Route::livewire('/local-stores/create', LocalStoreForm::class)
                ->middleware('permission:local-stores.create')
                ->name('local-stores.create');
            Route::livewire('/local-stores/{store}', LocalStoreShow::class)->name('local-stores.show');
            Route::livewire('/local-stores/{store}/edit', LocalStoreForm::class)
                ->middleware('permission:local-stores.update')
                ->name('local-stores.edit');
            Route::livewire('/local-stores/{store}/staff', LocalStoreStaff::class)
                ->middleware('permission:local-stores.manage-staff')
                ->name('local-stores.staff');
            Route::livewire('/local-stores/{store}/partners', LocalStorePartners::class)
                ->middleware('permission:local-stores.manage-partners')
                ->name('local-stores.partners');
            Route::livewire('/local-stores/{store}/orders', LocalStoreOrders::class)->name('local-stores.orders');
        });

        Route::middleware('permission:delivery-partners.view')->group(function (): void {
            Route::livewire('/delivery-partners', DeliveryPartnersIndex::class)->name('delivery-partners.index');
            Route::livewire('/delivery-partners/create', DeliveryPartnerForm::class)
                ->middleware('permission:delivery-partners.create')
                ->name('delivery-partners.create');
            Route::livewire('/delivery-partners/{partner}', DeliveryPartnerShow::class)->name('delivery-partners.show');
            Route::livewire('/delivery-partners/{partner}/edit', DeliveryPartnerForm::class)
                ->middleware('permission:delivery-partners.update')
                ->name('delivery-partners.edit');
        });

        Route::get('/partner-media/{path}', PartnerMediaController::class)
            ->middleware('permission:delivery-partners.view|delivery-partners.workspace')
            ->where('path', '.*')
            ->name('delivery-partners.media');

        Route::middleware('permission:delivery-partners.workspace')
            ->prefix('partner')
            ->name('partner.')
            ->group(function (): void {
                Route::livewire('/dashboard', PartnerWorkspaceDashboard::class)->name('dashboard');
                Route::livewire('/profile', PartnerWorkspaceProfile::class)->name('profile');
                Route::livewire('/deliveries', PartnerWorkspaceDeliveries::class)->name('deliveries');
                Route::livewire('/deliveries/{delivery}', PartnerWorkspaceDeliveryShow::class)->name('deliveries.show');
                Route::livewire('/history', PartnerWorkspaceHistory::class)->name('history');
            });

        Route::middleware('permission:inventory.view')
            ->prefix('inventory')
            ->name('inventory.')
            ->group(function (): void {
                Route::livewire('/', InventoryIndex::class)->name('index');
                Route::livewire('/stores/{store}', InventoryStoreShow::class)->name('store');
                Route::livewire('/movements', InventoryMovements::class)->name('movements');
                Route::livewire('/transfers', InventoryTransfers::class)->name('transfers');
                Route::livewire('/transfers/create', InventoryTransferCreate::class)
                    ->middleware('permission:inventory.transfer')
                    ->name('transfers.create');
                Route::livewire('/transfers/{transfer}', InventoryTransferShow::class)->name('transfers.show');
            });

        Route::middleware('permission:orders.view')
            ->prefix('orders')
            ->name('orders.')
            ->group(function (): void {
                Route::livewire('/', OrdersIndex::class)->name('index');
                Route::livewire('/create', OrdersCreate::class)
                    ->middleware('permission:orders.create')
                    ->name('create');
                Route::livewire('/refund-policies', DeliveryRefundPolicies::class)
                    ->middleware('permission:orders.manage-refund-policy')
                    ->name('refund-policies');
                Route::get('/{order}/invoice', [InvoiceDownloadController::class, 'forAdmin'])->name('invoice');
                Route::livewire('/{order}', OrdersShow::class)->name('show');
            });

        Route::livewire('/deliveries', DeliveriesIndex::class)
            ->middleware('permission:deliveries.view')
            ->name('deliveries.index');

        Route::livewire('/payments', PaymentsIndex::class)
            ->middleware('permission:payments.view')
            ->name('payments.index');

        Route::livewire('/refunds', RefundsIndex::class)
            ->middleware('permission:refunds.view')
            ->name('refunds.index');

        Route::livewire('/settings', SettingsIndex::class)
            ->middleware('permission:settings.view')
            ->name('settings.index');
    });

Route::middleware(['auth', EnsureAccountIsActive::class, EnsureNotAgronomist::class, 'permission:reports.view'])
    ->prefix('admin/reports')
    ->name('admin.reports.')
    ->group(function (): void {
        Route::livewire('/', ReportsIndex::class)->name('index');
        Route::livewire('/products', ReportsProductSales::class)->name('products');
        Route::livewire('/packages', ReportsPackageSales::class)->name('packages');
        Route::livewire('/weekly-baskets', ReportsWeeklyBasketSales::class)->name('weekly-baskets');

        Route::middleware('permission:reports.financial.view')->group(function (): void {
            Route::livewire('/revenue', ReportsRevenueSummary::class)->name('revenue');
            Route::livewire('/collections', ReportsPaymentCollections::class)->name('collections');
            Route::livewire('/refunds', ReportsRefundSummary::class)->name('refunds');
        });
    });

Route::middleware(['auth', EnsureAccountIsActive::class, EnsureActiveAgronomist::class, 'permission:agronomist.portal'])
    ->prefix('agronomist')
    ->name('agronomist.')
    ->group(function (): void {
        Route::redirect('/', '/agronomist/dashboard');

        Route::livewire('/dashboard', AgronomistDashboard::class)->name('dashboard');
        Route::livewire('/products', AgronomistAssignedProducts::class)
            ->middleware('permission:agronomist.view-assigned')
            ->name('products.index');
        Route::livewire('/products/{verification}/review', AgronomistReviewProduct::class)
            ->middleware('permission:agronomist.submit-review')
            ->name('products.review');
        Route::livewire('/history', AgronomistReviewHistory::class)
            ->middleware('permission:agronomist.view-history')
            ->name('history');
        Route::livewire('/profile', AgronomistProfile::class)->name('profile');
        Route::get('/catalogue-media/{path}', [CatalogueMediaController::class, 'show'])
            ->where('path', '.*')
            ->name('catalogue.media');
    });
