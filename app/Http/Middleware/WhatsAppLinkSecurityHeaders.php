<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers and zero-cookie guarantee for every stateless /m response.
 */
class WhatsAppLinkSecurityHeaders
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $referrerPolicy = $request->routeIs('whatsapp.m.address')
            ? 'strict-origin-when-cross-origin'
            : 'no-referrer';

        $response->headers->set('Referrer-Policy', $referrerPolicy);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->remove('Set-Cookie');
        $response->headers->remove('set-cookie');

        return $response;
    }
}
