<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Reset Password — {{ brand()->name() }}</title>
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
                    <h1>Reset your password</h1>
                    <p class="muted">Enter your registered email address. We'll send a secure reset link if an account exists.</p>
                </div>

                @if (session('status'))
                    <p class="auth-feedback is-success" role="status">{{ session('status') }}</p>
                @endif

                @if ($errors->any())
                    <p class="auth-feedback is-error" role="alert">{{ $errors->first() }}</p>
                @endif

                <form method="POST" action="{{ route('password.email') }}">
                    @csrf
                    <div class="field">
                        <label for="email">Email Address</label>
                        <div class="field-control">
                            <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="username" placeholder="you@example.com">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Email Password Reset Link</button>
                    <p class="auth-switch"><a href="{{ route('login') }}">Back to sign in</a></p>
                </form>
            </section>
        </div>
    </div>
</body>
</html>
