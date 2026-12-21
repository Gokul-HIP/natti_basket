<?php

namespace App\Http\Middleware;

use App\Enums\AdminRole;
use App\Services\SystemSettingService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckSystemMaintenance
{
    public function __construct(
        private readonly SystemSettingService $settings,
    ) {}

    /**
     * Enforce application-level maintenance mode while preserving Super Admin and Admin access.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('login', 'login.*', 'logout', 'password.*', 'maintenance', 'webhooks.razorpay', 'webhooks.whatsjet') || $request->is('up')) {
            return $next($request);
        }

        $state = $this->settings->maintenanceState();
        if (! $state['enabled']) {
            return $next($request);
        }

        $user = $request->user();
        if ($user !== null && method_exists($user, 'hasAnyRole') && $user->hasAnyRole([AdminRole::SuperAdmin->value, AdminRole::Admin->value])) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
            return response()->json([
                'message' => $state['message'],
                'maintenance' => true,
            ], 503);
        }

        return response()->view('maintenance', [
            'message' => $state['message'],
        ], 503);
    }
}
