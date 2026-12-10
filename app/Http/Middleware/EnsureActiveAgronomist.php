<?php

namespace App\Http\Middleware;

use App\Enums\AgronomistRole;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAgronomist
{
    /**
     * Ensure the authenticated user is an active agronomist with portal access enabled.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->hasRole(AgronomistRole::Agronomist->value)) {
            abort(403);
        }

        $agronomist = $user->agronomistProfile()->first();

        if ($agronomist === null || ! $agronomist->hasActivePortalAccount()) {
            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return redirect()
                ->route('login')
                ->withErrors([
                    'email' => 'Your agronomist portal access is currently inactive or suspended. Please contact an administrator.',
                ]);
        }

        return $next($request);
    }
}
