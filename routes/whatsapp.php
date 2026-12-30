<?php

use App\Http\Controllers\WhatsAppMobileController;
use App\Http\Middleware\ResolveWhatsAppCustomer;
use Illuminate\Support\Facades\Route;

// Missing token always renders the generic unavailable page (with /m security headers, no Set-Cookie).
Route::get('/m', static function () {
    return response()->view('webview.pages.link-unavailable', [
        'title' => 'Link unavailable',
        'message' => ResolveWhatsAppCustomer::GENERIC_MESSAGE,
    ], 404);
});

Route::prefix('/m/{token}')
    ->where(['token' => '[A-Za-z0-9_-]+'])
    ->middleware(['whatsapp.customer'])
    ->name('whatsapp.m.')
    ->group(function (): void {
        Route::get('/', [WhatsAppMobileController::class, 'shop'])->name('home');
        Route::get('/search', [WhatsAppMobileController::class, 'search'])->name('search');
        Route::get('/cart', [WhatsAppMobileController::class, 'cart'])->name('cart');
        Route::get('/address', [WhatsAppMobileController::class, 'address'])->name('address');
        Route::get('/checkout', [WhatsAppMobileController::class, 'checkout'])->name('checkout');
        Route::get('/wallet', [WhatsAppMobileController::class, 'wallet'])->name('wallet');
        Route::get('/refer', [WhatsAppMobileController::class, 'refer'])->name('refer');
        Route::get('/subscription', [WhatsAppMobileController::class, 'subscription'])->name('subscription');
        Route::get('/order-confirmation/{publicReference}', [WhatsAppMobileController::class, 'orderConfirmation'])
            ->where('publicReference', '[A-Za-z0-9_-]*[A-Za-z_-][A-Za-z0-9_-]*')
            ->name('order-confirmation');

        // Stateless JSON API endpoints (re-verify token on every request via whatsapp.customer middleware).
        Route::prefix('/api')->name('api.')->group(function (): void {
            Route::post('/cart/items', [WhatsAppMobileController::class, 'cartAdd'])->name('cart.items.add');
            Route::patch('/cart/items/{itemId}', [WhatsAppMobileController::class, 'cartUpdate'])->whereNumber('itemId')->name('cart.items.update');
            Route::delete('/cart/items/{itemId}', [WhatsAppMobileController::class, 'cartRemove'])->whereNumber('itemId')->name('cart.items.remove');

            Route::post('/cart/baskets', [WhatsAppMobileController::class, 'basketAdd'])->name('cart.baskets.add');
            Route::patch('/cart/baskets/{lineId}', [WhatsAppMobileController::class, 'basketUpdate'])->whereNumber('lineId')->name('cart.baskets.update');
            Route::delete('/cart/baskets/{lineId}', [WhatsAppMobileController::class, 'basketRemove'])->whereNumber('lineId')->name('cart.baskets.remove');

            Route::post('/cart/gifts', [WhatsAppMobileController::class, 'giftClaim'])->name('cart.gifts.claim');

            Route::get('/serviceability/areas', [WhatsAppMobileController::class, 'areas'])->name('serviceability.areas');
            Route::get('/serviceability/pincodes', [WhatsAppMobileController::class, 'pincodes'])->name('serviceability.pincodes');
            Route::get('/search', [WhatsAppMobileController::class, 'searchSuggest'])->middleware('throttle:60,1')->name('search');

            Route::post('/addresses', [WhatsAppMobileController::class, 'addressStore'])->name('addresses.store');
            Route::put('/addresses/{addressId}', [WhatsAppMobileController::class, 'addressUpdate'])->whereNumber('addressId')->name('addresses.update');
            Route::post('/addresses/{addressId}/default', [WhatsAppMobileController::class, 'addressSetDefault'])->whereNumber('addressId')->name('addresses.default');
            Route::delete('/addresses/{addressId}', [WhatsAppMobileController::class, 'addressDelete'])->whereNumber('addressId')->name('addresses.delete');

            Route::post('/checkout/summary', [WhatsAppMobileController::class, 'checkoutSummary'])->name('checkout.summary');
            Route::post('/checkout/coupon', [WhatsAppMobileController::class, 'checkoutCoupon'])->name('checkout.coupon');
            Route::post('/checkout/pay', [WhatsAppMobileController::class, 'checkoutPay'])->name('checkout.pay');
            Route::post('/checkout/confirm', [WhatsAppMobileController::class, 'checkoutConfirm'])->name('checkout.confirm');

            Route::get('/wallet', [WhatsAppMobileController::class, 'walletData'])->name('wallet');
            Route::get('/wallet/fragment', [WhatsAppMobileController::class, 'walletFragment'])->name('wallet.fragment');
            Route::post('/subscription/auto-renew', [WhatsAppMobileController::class, 'subscriptionAutoRenew'])->name('subscription.auto-renew');
            Route::post('/subscription/vacations', [WhatsAppMobileController::class, 'subscriptionAddVacation'])->name('subscription.vacations.store');
            Route::delete('/subscription/vacations/{pauseId}', [WhatsAppMobileController::class, 'subscriptionCancelVacation'])->whereNumber('pauseId')->name('subscription.vacations.destroy');
            Route::post('/subscription/slot', [WhatsAppMobileController::class, 'subscriptionChangeSlot'])->name('subscription.slot.update');
            Route::get('/order-confirmation/{publicReference}', [WhatsAppMobileController::class, 'orderConfirmationStatus'])
                ->where('publicReference', '[A-Za-z0-9_-]*[A-Za-z_-][A-Za-z0-9_-]*')
                ->name('order-confirmation.status');
        });
    });
