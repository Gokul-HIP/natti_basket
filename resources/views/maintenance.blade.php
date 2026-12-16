<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Maintenance — {{ brand()->name() }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[var(--nb-canvas)] text-[var(--nb-text-primary)] flex items-center justify-center p-6">
    <div class="w-full max-w-lg rounded-2xl border border-[var(--nb-border)] bg-[var(--nb-surface)] p-8 shadow-sm text-center space-y-5">
        <div class="flex justify-center">
            <x-admin.brand-logo />
        </div>
        <div class="inline-flex items-center gap-2 rounded-full bg-[var(--nb-surface-muted)] px-3 py-1 text-xs font-semibold text-[var(--nb-text-secondary)]">
            Scheduled Maintenance
        </div>
        <h1 class="text-2xl font-bold tracking-tight text-[var(--nb-text-primary)]">
            We will be back shortly
        </h1>
        <p class="text-sm leading-relaxed text-[var(--nb-text-secondary)]">
            {{ preg_replace('/\bnaati\s?basket\b/i', brand()->name(), $message) }}
        </p>
        <div class="pt-2 flex justify-center gap-3">
            @auth
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <x-admin.button type="submit" variant="secondary" size="sm">Sign Out</x-admin.button>
                </form>
            @else
                <x-admin.button href="{{ route('login') }}" variant="secondary" size="sm">Admin Sign In</x-admin.button>
            @endauth
        </div>
    </div>
</body>
</html>
