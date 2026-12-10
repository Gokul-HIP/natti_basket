<?php

namespace App\Http\Middleware;

use App\Enums\AdminRole;
use App\Enums\AgronomistRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureNotAgronomist
{
    /**
     * Prevent Agronomist portal accounts from accessing admin/staff routes.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (
            $user !== null
            && $user->hasRole(AgronomistRole::Agronomist->value)
            && ! $user->hasRole(AdminRole::SuperAdmin->value)
        ) {
            abort(403);
        }

        return $next($request);
    }
}
