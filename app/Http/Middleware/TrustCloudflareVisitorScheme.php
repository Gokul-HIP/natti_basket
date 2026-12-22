<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Treats a request as https when Cloudflare says the visitor used https (CF-Visitor: {"scheme":"https"}).
 *
 * Only honoured when the request itself comes from a trusted proxy, so a direct client cannot spoof it.
 * X-Forwarded-Proto is already handled by the framework's trusted-proxy middleware.
 */
class TrustCloudflareVisitorScheme
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isSecure() && $request->isFromTrustedProxy() && $this->visitorUsedHttps($request)) {
            URL::forceScheme('https');
            $request->server->set('HTTPS', 'on');
        }

        return $next($request);
    }

    private function visitorUsedHttps(Request $request): bool
    {
        $visitor = json_decode((string) $request->header('CF-Visitor', ''), true);

        return is_array($visitor) && strtolower((string) ($visitor['scheme'] ?? '')) === 'https';
    }
}
