@props([
    'title' => 'Admin Dashboard',
    'breadcrumbs' => [],
])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <meta name="csrf-token" content="{{ csrf_token() }}" />

        <title>{{ $title ?? 'Dashboard' }} — {{ brand()->name() }} Admin</title>

        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
        <link
            href="https://fonts.googleapis.com/css2?family=Hanken+Grotesk:ital,wght@0,400..700;1,400..700&family=Manrope:wght@500..800&family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,400,0,0&display=swap"
            rel="stylesheet"
        />

        <link rel="icon" href="{{ brand()->logoUrl() ?? asset('assets/logo-wbg.png') }}" type="image/png">

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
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
    </head>
    <body
        x-data="{
            sidebarCollapsed: localStorage.getItem('naati_sidebar_collapsed') === '1',
            mobileMenuOpen: false,
            toggleSidebar() {
                this.sidebarCollapsed = !this.sidebarCollapsed;
                localStorage.setItem('naati_sidebar_collapsed', this.sidebarCollapsed ? '1' : '0');
            }
        }"
        class="bg-dashboard font-body-md text-text-primary antialiased min-h-screen"
    >
        <x-admin.sidebar />

        <div
            :class="{ 'lg:pl-20': sidebarCollapsed, 'lg:pl-72': !sidebarCollapsed }"
            class="lg:pl-72 min-h-screen flex flex-col transition-all duration-200"
        >
            <x-admin.topbar :page-title="$title ?? 'Dashboard'" :breadcrumbs="$breadcrumbs ?? []" />

            <main class="flex-1 pt-16 bg-dashboard">
                <div class="max-w-[1720px] mx-auto w-full p-4 sm:p-6 lg:p-8">
                    @isset($slot)
                        {{ $slot }}
                    @else
                        @yield('content')
                    @endisset
                </div>
            </main>
        </div>

        <!-- Quick Action Placeholder Modal -->
        <x-admin.modal name="quick-action-placeholder" title="Create Manual Order — Phase 2 Module" maxWidth="md">
            <div class="space-y-3">
                <x-admin.alert type="info" title="Module Scheduled">
                    The <strong>Create Manual Order</strong> workflow is part of the upcoming Sales Management phase. No order records or database tables exist yet in Phase 1.
                </x-admin.alert>
                <p class="font-body-md text-on-surface-variant">
                    Once the Catalogue, Customer, and Order schemas are implemented, this quick-action trigger will launch manual POS, WhatsApp, and phone order entry directly.
                </p>
            </div>
            <x-slot:footer>
                <x-admin.button variant="outline" size="sm" @click="$dispatch('close-modal', 'quick-action-placeholder')">
                    Close
                </x-admin.button>
            </x-slot:footer>
        </x-admin.modal>

        <x-admin.toast />

        {{-- Echo must initialize before Livewire/Alpine boots the notification bell. --}}
        <script data-navigate-once src="{{ asset('admin/js/notifications-realtime.js') }}?v={{ @filemtime(public_path('admin/js/notifications-realtime.js')) ?: 1 }}"></script>
        <script data-navigate-once src="{{ asset('admin/js/notification-bell.js') }}?v={{ @filemtime(public_path('admin/js/notification-bell.js')) ?: 1 }}"></script>
        <script data-navigate-once src="{{ asset('admin/js/ui-select.js') }}?v={{ @filemtime(public_path('admin/js/ui-select.js')) ?: 1 }}"></script>
        <link rel="stylesheet" href="{{ asset('admin/css/support.css') }}?v={{ @filemtime(public_path('admin/css/support.css')) ?: 1 }}" />
        <script data-navigate-once src="{{ asset('admin/js/support-uploader.js') }}?v={{ @filemtime(public_path('admin/js/support-uploader.js')) ?: 1 }}"></script>
        <script data-navigate-once src="{{ asset('admin/js/support-chat.js') }}?v={{ @filemtime(public_path('admin/js/support-chat.js')) ?: 1 }}"></script>
        <script data-navigate-once src="{{ asset('admin/js/ui-lightbox.js') }}?v={{ @filemtime(public_path('admin/js/ui-lightbox.js')) ?: 1 }}"></script>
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
        @livewireScripts
    </body>
</html>
