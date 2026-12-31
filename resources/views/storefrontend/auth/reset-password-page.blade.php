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
    @php
        $emailError = (string) $errors->first('email');
        $hasTokenError = ($tokenInvalid ?? false)
            || ($emailError !== '' && preg_match('/token|invalid|expired/i', $emailError) === 1);
    @endphp
    <main>
        <div class="wrap auth-top auth-top--centered">
            <div class="auth-grid auth-grid--single">
                <section class="plain-card auth-card">
                    <div class="auth-brand">
                        <x-brand.logo variant="auth" />
                    </div>

                    @if ($hasTokenError)
                        <div class="auth-copy">
                            <span class="auth-chip"><span class="auth-chip__dot" aria-hidden="true"></span> Account Recovery</span>
                            <h1>Link expired</h1>
                            <p class="muted">This reset link is invalid or has expired. Please request a new password reset link to continue.</p>
                        </div>

                        <div id="reset-password-form">
                            <p class="auth-feedback is-error" role="alert">This reset link is invalid or has expired.</p>
                            <a href="{{ route('login') }}" class="btn btn-primary btn-block">
                                <span class="btn-inner">Request a new link <x-storefront.icon name="arrow-right" class="icon-4" /></span>
                            </a>
                            <a href="{{ route('login') }}" class="auth-back">
                                <x-storefront.icon name="arrow-left" class="icon-4" /> Back to sign in
                            </a>
                        </div>
                    @else
                        <div class="auth-copy">
                            <span class="auth-chip"><span class="auth-chip__dot" aria-hidden="true"></span> Account Recovery</span>
                            <h1>Create new password</h1>
                            <p class="muted">Choose a strong password for your {{ brand()->name() }} account.</p>
                        </div>

                        <form method="POST" action="{{ route('password.update') }}" id="reset-password-form">
                            @csrf
                            <input type="hidden" name="token" value="{{ $request->route('token') }}">

                            <div class="field">
                                <label for="email">Email Address</label>
                                <div class="field-control">
                                    <span class="field-control__icon" aria-hidden="true">
                                        <x-storefront.icon name="mail" class="icon-4" />
                                    </span>
                                    <input
                                        id="email"
                                        name="email"
                                        type="email"
                                        value="{{ old('email', $request->email) }}"
                                        required
                                        readonly
                                        autocomplete="username"
                                        @error('email') aria-invalid="true" @enderror
                                    >
                                </div>
                                @error('email')
                                    <p class="field-error" role="alert">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="field">
                                <label for="password">New Password</label>
                                <div class="field-control field-control--trailing">
                                    <span class="field-control__icon" aria-hidden="true">
                                        <x-storefront.icon name="lock-keyhole" class="icon-4" />
                                    </span>
                                    <input
                                        id="password"
                                        name="password"
                                        type="password"
                                        required
                                        minlength="8"
                                        autocomplete="new-password"
                                        placeholder="Enter new password"
                                        @error('password') aria-invalid="true" @enderror
                                    >
                                    <button
                                        type="button"
                                        class="field-control__toggle"
                                        data-pw-toggle="password"
                                        aria-label="Show password"
                                        aria-pressed="false"
                                    >
                                        <span data-pw-icon="show"><x-storefront.icon name="eye" class="icon-4" /></span>
                                        <span data-pw-icon="hide" hidden><x-storefront.icon name="eye-off" class="icon-4" /></span>
                                    </button>
                                </div>
                                <p class="field__helper">At least 8 characters</p>
                                @error('password')
                                    <p class="field-error" role="alert">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="field">
                                <label for="password_confirmation">Confirm Password</label>
                                <div class="field-control field-control--trailing">
                                    <span class="field-control__icon" aria-hidden="true">
                                        <x-storefront.icon name="lock-keyhole" class="icon-4" />
                                    </span>
                                    <input
                                        id="password_confirmation"
                                        name="password_confirmation"
                                        type="password"
                                        required
                                        minlength="8"
                                        autocomplete="new-password"
                                        placeholder="Re-type new password"
                                        @error('password_confirmation') aria-invalid="true" @enderror
                                    >
                                    <button
                                        type="button"
                                        class="field-control__toggle"
                                        data-pw-toggle="password_confirmation"
                                        aria-label="Show confirm password"
                                        aria-pressed="false"
                                    >
                                        <span data-pw-icon="show"><x-storefront.icon name="eye" class="icon-4" /></span>
                                        <span data-pw-icon="hide" hidden><x-storefront.icon name="eye-off" class="icon-4" /></span>
                                    </button>
                                </div>
                                @error('password_confirmation')
                                    <p class="field-error" role="alert">{{ $message }}</p>
                                @enderror
                            </div>

                            <button type="submit" class="btn btn-primary btn-block" id="reset-submit-btn">
                                <span class="btn-inner" data-btn-idle>Reset Password <x-storefront.icon name="arrow-right" class="icon-4" /></span>
                                <span class="btn-inner" data-btn-busy hidden>Resetting…</span>
                            </button>

                            <a href="{{ route('login') }}" class="auth-back">
                                <x-storefront.icon name="arrow-left" class="icon-4" /> Back to sign in
                            </a>
                        </form>
                    @endif

                    <p class="auth-demo">
                        <x-storefront.icon name="info" class="icon-3" />
                        Shared secure sign-in for customers and staff. Your role determines where you go after login.
                    </p>
                </section>
            </div>
        </div>
    </main>

    <script>
        (function () {
            document.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
                var targetId = btn.getAttribute('data-pw-toggle');
                var input = document.getElementById(targetId);
                if (!input) return;

                var showIcon = btn.querySelector('[data-pw-icon="show"]');
                var hideIcon = btn.querySelector('[data-pw-icon="hide"]');
                var baseLabel = targetId === 'password_confirmation' ? 'confirm password' : 'password';

                btn.addEventListener('click', function () {
                    var reveal = input.type === 'password';
                    input.type = reveal ? 'text' : 'password';
                    btn.setAttribute('aria-pressed', reveal ? 'true' : 'false');
                    btn.setAttribute('aria-label', (reveal ? 'Hide ' : 'Show ') + baseLabel);
                    if (showIcon) showIcon.hidden = reveal;
                    if (hideIcon) hideIcon.hidden = !reveal;
                });
            });

            var form = document.getElementById('reset-password-form');
            var submitBtn = document.getElementById('reset-submit-btn');
            if (form && form.tagName === 'FORM' && submitBtn) {
                form.addEventListener('submit', function () {
                    submitBtn.disabled = true;
                    var idle = submitBtn.querySelector('[data-btn-idle]');
                    var busy = submitBtn.querySelector('[data-btn-busy]');
                    if (idle) idle.hidden = true;
                    if (busy) busy.hidden = false;
                });
            }
        })();
    </script>
</body>
</html>
