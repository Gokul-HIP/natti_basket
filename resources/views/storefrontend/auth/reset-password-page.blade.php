<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Create New Password — {{ brand()->name() }}</title>
    <meta name="robots" content="noindex">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fraunces:wght@500;700&family=Inter:wght@400;600&display=swap">
    <link rel="icon" href="{{ brand()->logoUrl() ?? asset('assets/logo-wbg.png') }}" type="image/png">
    <script>
        window.NAATI_BRAND = @json(['name' => brand()->name(), 'logoUrl' => brand()->logoUrl()]);
    </script>
    @foreach (['tokens', 'base', 'layout', 'components', 'pages', 'auth-pages'] as $sheet)
        <link rel="stylesheet" href="{{ storefront_asset('storefront/css/'.$sheet.'.css') }}">
    @endforeach
</head>
<body class="page-body page-body--auth page-login">
    <div class="wrap auth-top">
        <div class="auth-grid">
            <section class="plain-card auth-card">
                <div class="auth-copy">
                    <span class="auth-chip"><span class="auth-chip__dot" aria-hidden="true"></span> Account Recovery</span>
                    <h1>Create new password</h1>
                    <p class="muted">Choose a strong password for your {{ brand()->name() }} account.</p>
                </div>

                @if ($errors->any())
                    <p class="auth-feedback is-error" role="alert">{{ $errors->first() }}</p>
                @endif

                <form method="POST" action="{{ route('password.update') }}">
                    @csrf
                    <input type="hidden" name="token" value="{{ $request->route('token') }}">

                    <div class="field">
                        <label for="email">Email Address</label>
                        <div class="field-control">
                            <input id="email" name="email" type="email" value="{{ old('email', $request->email) }}" required autocomplete="username">
                        </div>
                    </div>

                    <div class="field">
                        <label for="password">New Password</label>
                        <div class="field-control">
                            <input id="password" name="password" type="password" required autocomplete="new-password">
                        </div>
                    </div>

                    <div class="field">
                        <label for="password_confirmation">Confirm Password</label>
                        <div class="field-control">
                            <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password">
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">Reset Password</button>
                    <p class="auth-switch"><a href="{{ route('login') }}">Back to sign in</a></p>
                </form>
            </section>
        </div>
    </div>
</body>
</html>
