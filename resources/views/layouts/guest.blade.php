<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <meta name="csrf-token" content="{{ csrf_token() }}" />

        <title>{{ $title ?? 'Sign In' }} — {{ brand()->name() }} Admin</title>

        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
        <link
            href="https://fonts.googleapis.com/css2?family=Hanken+Grotesk:ital,wght@0,400..700;1,400..700&family=Manrope:wght@500..800&family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,400,0,0&display=swap"
            rel="stylesheet"
        />

        <link rel="icon" href="{{ brand()->logoUrl() ?? asset('assets/logo-wbg.png') }}" type="image/png">

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-dashboard font-body-md text-text-primary antialiased flex flex-col justify-between">
        <div class="flex-1 flex items-center justify-center px-4 py-10 sm:px-6 lg:px-8">
            <div class="w-full max-w-md space-y-6">
                <div class="flex flex-col items-center text-center gap-3">
                    <a href="{{ url('/') }}" class="inline-flex items-center gap-3 group">
                        <x-admin.brand-logo size="lg" />
                        <div class="text-left">
                            <span class="block font-headline-md text-primary tracking-tight"><x-brand.name /></span>
                            <span class="block font-label-sm uppercase text-secondary tracking-wider">Admin Operations</span>
                        </div>
                    </a>
                </div>

                <div class="bg-card rounded-modal border border-card-border shadow-card p-6 sm:p-8">
                    @isset($slot)
                        {{ $slot }}
                    @else
                        @yield('content')
                    @endisset
                </div>

                <p class="text-center font-body-sm text-outline">
                    Authorized {{ brand()->name() }} operations staff only. Protected session authentication.
                </p>
            </div>
        </div>
        <script src="{{ asset('admin/js/ui-select.js') }}?v={{ @filemtime(public_path('admin/js/ui-select.js')) ?: 1 }}"></script>
    </body>
</html>
