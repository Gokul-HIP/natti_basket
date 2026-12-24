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
     * Enforce application-level maintenance mode by configured target scope
     * (other admin dashboard roles and/or frontend storefront), while preserving Super Admin and Admin access.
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

        $isAdminRoute = $request->is('admin', 'admin/*', 'agronomist', 'agronomist/*');
        $isLivewireRequest = $request->hasHeader('X-Livewire');

        if ($isAdminRoute) {
            if (! $state['scope_admin_dashboard']) {
                return $next($request);
            }
        } elseif ($isLivewireRequest) {
            $staffRoles = array_map(static fn (AdminRole $role): string => $role->value, AdminRole::cases());
            $isStaffUser = $user !== null && method_exists($user, 'hasAnyRole') && $user->hasAnyRole($staffRoles);

            if ($isStaffUser) {
                if (! $state['scope_admin_dashboard']) {
                    return $next($request);
                }
            } elseif (! $state['scope_storefront']) {
                return $next($request);
            }
        } elseif (! $state['scope_storefront']) {
            return $next($request);
        }

        if ($request->expectsJson() || $isLivewireRequest) {
            return response()->json([
                'message' => $state['message'],
                'maintenance' => true,
                'end_time' => $state['end_time'],
            ], 503);
        }

        return response()->view('maintenance', [
            'message' => $state['message'],
            'endTime' => $state['end_time'],
        ], 503);
    }
}
