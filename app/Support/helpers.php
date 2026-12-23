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
