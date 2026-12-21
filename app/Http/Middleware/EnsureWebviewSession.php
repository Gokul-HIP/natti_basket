<?php

namespace App\Http\Middleware;

use App\Http\Controllers\WhatsappOrderLinkController;
use App\Services\WhatsappOrderLinkService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces the isolated "webview" authentication guard and active order-link
 * binding on every /w page and Livewire update originating from /w.
 */
class EnsureWebviewSession
{
    public function __construct(
        private readonly WhatsappOrderLinkService $orderLinks,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard(WhatsappOrderLinkController::GUARD)->user();
        $validation = $this->orderLinks->validateSession($request->session(), $user);

        if (! $validation['ok']) {
            Auth::guard(WhatsappOrderLinkController::GUARD)->logout();
            $request->session()->forget(WhatsappOrderLinkService::SESSION_LINK_KEY);

            return $this->orderLinks->unavailableResponse($validation['status']);
        }

        $previousDefaultGuard = (string) config('auth.defaults.guard', 'web');
        Auth::shouldUse(WhatsappOrderLinkController::GUARD);

        try {
            return $next($request);
        } finally {
            Auth::shouldUse($previousDefaultGuard);
        }
    }
}
