<?php

use App\Http\Middleware\CaptureReferralCode;
use App\Http\Middleware\CheckSystemMaintenance;
use App\Http\Middleware\ResolveWhatsAppCustomer;
use App\Http\Middleware\TrustCloudflareVisitorScheme;
use App\Http\Middleware\WhatsAppLinkSecurityHeaders;
use App\Services\Auth\PostAuthenticationRedirector;
use App\Services\WhatsAppLinkToken;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        then: function (): void {
            Route::middleware('whatsapp_link')
                ->group(base_path('routes/whatsapp.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind a reverse proxy or tunnel (Cloudflare Tunnel, load balancer) honour X-Forwarded-Proto/Host/For
        // so URLs are generated as https. Nothing is trusted unless TRUSTED_PROXIES is set in .env.
        $trustedProxies = trim((string) env('TRUSTED_PROXIES', ''));

        if ($trustedProxies !== '') {
            $middleware->trustProxies(
                at: $trustedProxies === '*'
                    ? '*'
                    : array_values(array_filter(array_map('trim', explode(',', $trustedProxies)))),
            );
        }

        $middleware->append(TrustCloudflareVisitorScheme::class);

        $middleware->web(append: [
            CheckSystemMaintenance::class,
            CaptureReferralCode::class,
        ]);

        // Completely stateless middleware group for /m/{token}: no session, no cookies, no CSRF cookie.
        $middleware->group('whatsapp_link', [
            SubstituteBindings::class,
            WhatsAppLinkSecurityHeaders::class,
        ]);

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'whatsapp.customer' => ResolveWhatsAppCustomer::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'webhooks/razorpay',
            'webhooks/whatsjet/*',
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(function () {
            return app(PostAuthenticationRedirector::class)->url(auth()->user());
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->context(static function (): array {
            $request = app()->bound('request') ? request() : null;
            if (! $request instanceof Request || ! $request->is('m/*')) {
                return [];
            }

            $token = (string) $request->route('token', '');

            return [
                'url' => WhatsAppLinkToken::maskUrls($request->fullUrl()),
                'whatsapp_token_prefix' => WhatsAppLinkToken::mask($token),
            ];
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->is('m/*/api/*') || $request->expectsJson(),
        );
    })->create();
