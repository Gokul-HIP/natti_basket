<?php

namespace App\Http\Middleware;

use App\Services\ReferralService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks up a "?ref=NB-REF-XXXXXX" on any storefront page and remembers it the same way the /r/{code} link does.
 */
class CaptureReferralCode
{
    public function __construct(private readonly ReferralService $referrals) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET')) {
            $code = $request->query('ref');

            if (is_string($code) && $code !== '' && ReferralService::isWellFormed($code)) {
                $this->referrals->rememberCode($request, $code);
            }
        }

        return $next($request);
    }
}
