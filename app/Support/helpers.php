<?php

use App\Services\BrandSettings;

if (! function_exists('brand')) {
    function brand(): BrandSettings
    {
        return app(BrandSettings::class);
    }
}

if (! function_exists('public_route')) {
    /**
     * A named route as an absolute link for sharing outside the browser (WhatsApp, e-mail, copy/paste).
     *
     * The link is built from APP_URL (scheme + host, no trailing slash) instead of the host of the current
     * request, so it is the same whichever address the page was opened on. An empty or unusable APP_URL
     * falls back to the current request host.
     *
     * @param  array<string, mixed>  $parameters
     */
    function public_route(string $name, array $parameters = []): string
    {
        $base = rtrim(trim((string) config('app.url')), '/');
        $parts = parse_url($base);

        if ($base === '' || ! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return route($name, $parameters);
        }

        return $base.route($name, $parameters, false);
    }
}

if (! function_exists('mUrl')) {
    /**
     * Build a stateless WhatsApp /m/{token} URL (never falls back to a tokenless route).
     *
     * @param  array<string, scalar|null>  $query
     */
    function mUrl(string $path = '', ?string $token = null, array $query = []): string
    {
        $resolved = $token;

        if ($resolved === null || $resolved === '') {
            $request = app()->bound('request') ? request() : null;
            $fromAttr = $request?->attributes->get('whatsapp_link_token');
            $fromRoute = $request?->route('token');
            $resolved = is_string($fromAttr) && $fromAttr !== ''
                ? $fromAttr
                : (is_string($fromRoute) ? $fromRoute : '');
        }

        if ($resolved === '') {
            throw new RuntimeException('Cannot build an /m URL without a WhatsApp link token.');
        }

        $suffix = ltrim($path, '/');
        $url = '/m/'.rawurlencode($resolved).($suffix !== '' ? '/'.$suffix : '');

        $filtered = array_filter($query, static fn (mixed $value): bool => $value !== null && $value !== '');
        if ($filtered !== []) {
            $url .= '?'.http_build_query($filtered);
        }

        return $url;
    }
}
