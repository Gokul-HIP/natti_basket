{{--
    Shared Laravel Echo (Reverb) bootstrap for the admin and storefront layouts.
    Must render BEFORE @livewireScripts. The window.__naatiEchoBootstrapped guard keeps
    a single Echo connection per document even if the partial is evaluated again.
--}}
@php
    $broadcastDriver = (string) config('broadcasting.default');
    $reverbKey = (string) config('broadcasting.connections.reverb.key');
    $reverbHost = trim((string) config('broadcasting.connections.reverb.options.host', '127.0.0.1'));
    if ($reverbHost === '') {
        $reverbHost = '127.0.0.1';
    }
    $reverbPort = (int) config('broadcasting.connections.reverb.options.port', 8080);
    if ($reverbPort <= 0) {
        $reverbPort = 8080;
    }
    $reverbScheme = (string) config('broadcasting.connections.reverb.options.scheme', 'http');
    $reverbForceTls = $reverbScheme === 'https';
    $echoEnabled = $broadcastDriver === 'reverb' && $reverbKey !== '';
@endphp
@if ($echoEnabled)
    <script data-navigate-once src="https://cdn.jsdelivr.net/npm/pusher-js@8.4.0-rc2/dist/web/pusher.min.js"></script>
    <script data-navigate-once src="https://cdn.jsdelivr.net/npm/laravel-echo@1.19.0/dist/echo.iife.js"></script>
    <script data-navigate-once>
        if (!window.__naatiEchoBootstrapped && typeof Echo === 'function') {
            window.__naatiEchoBootstrapped = true;
            window.Pusher = Pusher;
            window.Echo = new Echo({
                broadcaster: 'reverb',
                key: @js($reverbKey),
                wsHost: @js($reverbHost),
                wsPort: @js($reverbPort),
                wssPort: @js($reverbPort),
                forceTLS: @js($reverbForceTls),
                enabledTransports: ['ws', 'wss'],
                authEndpoint: @js(url('/broadcasting/auth')),
                auth: {
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                    },
                },
            });
            window.dispatchEvent(new Event('naati-echo-ready'));
        }
    </script>
@endif
