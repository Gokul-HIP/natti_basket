<div>
    @if (session()->pull('naati_clear_auth_cooldown'))
        <script>
            try {
                localStorage.removeItem('naati_otp_cooldown_until');
                localStorage.removeItem('naati_reset_cooldown_until');
                localStorage.removeItem('naati_reset_sent');
            } catch (_) {}
        </script>
    @endif
    <div class="wrap auth-top">
        <div class="auth-grid">
            <section class="plain-card auth-card">
                <div class="auth-brand">
                    <x-brand.logo variant="auth" />
                </div>
                <div class="auth-tabs" role="tablist">
                    <button type="button" role="tab" wire:click="switchTab('signin')" aria-selected="{{ $tab === 'signin' ? 'true' : 'false' }}">
                        <x-storefront.icon name="lock-keyhole" class="icon-4" /> Sign In
                    </button>
                    <button type="button" role="tab" wire:click="switchTab('reset')" aria-selected="{{ $tab === 'reset' ? 'true' : 'false' }}">
                        <x-storefront.icon name="key-round" class="icon-4" /> Reset Password
                    </button>
                </div>

                @if ($tab === 'reset')
                    <div class="auth-copy">
                        <span class="auth-chip"><span class="auth-chip__dot" aria-hidden="true"></span> Account Recovery</span>
                        <h1>Reset Password</h1>
                        <p class="muted">Enter the mobile number or email linked to your {{ brand()->name() }} account and we'll send you reset instructions.</p>
                    </div>
                    @if (! empty($resetViaCode))
                        <form wire:submit="resetPasswordWithCode" id="reset-form">
                            <div class="field">
                                <label for="resetOtpCode">6-digit code</label>
                                <div class="field-control">
                                    <span class="field-control__icon" aria-hidden="true"><x-storefront.icon name="lock-keyhole" class="icon-4" /></span>
                                    <input id="resetOtpCode" type="text" inputmode="numeric" maxlength="6" wire:model="resetOtpCode" autocomplete="one-time-code" placeholder="6-digit code" @error('resetOtpCode') aria-invalid="true" @enderror>
                                </div>
                                @error('resetOtpCode') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                            </div>
                            <div class="field">
                                <label for="resetNewPassword">New Password</label>
                                <div class="field-control">
                                    <span class="field-control__icon" aria-hidden="true"><x-storefront.icon name="key-round" class="icon-4" /></span>
                                    <input id="resetNewPassword" type="password" wire:model="resetNewPassword" autocomplete="new-password" placeholder="Minimum 8 characters" @error('resetNewPassword') aria-invalid="true" @enderror>
                                </div>
                                @error('resetNewPassword') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                            </div>
                            <div class="field">
                                <label for="resetNewPasswordConfirmation">Confirm New Password</label>
                                <div class="field-control">
                                    <span class="field-control__icon" aria-hidden="true"><x-storefront.icon name="key-round" class="icon-4" /></span>
                                    <input id="resetNewPasswordConfirmation" type="password" wire:model="resetNewPasswordConfirmation" autocomplete="new-password" placeholder="Re-type new password" @error('resetNewPasswordConfirmation') aria-invalid="true" @enderror>
                                </div>
                                @error('resetNewPasswordConfirmation') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                            </div>
                            @if ($statusMessage !== '')
                                <p class="auth-feedback is-{{ $statusTone }}" role="status">{{ $statusMessage }}</p>
                            @endif
                            <button type="submit" class="btn btn-primary btn-block" wire:loading.attr="disabled">
                                <span wire:loading.remove wire:target="resetPasswordWithCode"><span class="btn-inner">Update Password</span></span>
                                <span wire:loading wire:target="resetPasswordWithCode"><span class="btn-inner">Updating…</span></span>
                            </button>
                        </form>
                    @else
                    <form wire:submit="sendPasswordResetLink" id="reset-form">
                        <div class="field">
                            <label for="resetIdentifier">Mobile Number or Email Address</label>
                            <div class="field-control">
                                <span class="field-control__icon" aria-hidden="true"><x-storefront.icon name="user" class="icon-4" /></span>
                                <input id="resetIdentifier" type="text" data-auth-identifier wire:model="resetIdentifier" autocomplete="username" inputmode="text" placeholder="Mobile number (+91) or email" @error('resetIdentifier') aria-invalid="true" @enderror>
                            </div>
                            @error('resetIdentifier') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                        </div>
                        @if ($statusMessage !== '')
                            <p class="auth-feedback is-{{ $statusTone }}" role="status">{{ $statusMessage }}</p>
                        @endif
                        <p class="field__hint" style="text-align:left;">We'll send password reset instructions to your registered {{ ($otpChannelSetting ?? 'email') === 'whatsapp' && ! empty($whatsappTemplateSet) ? 'WhatsApp' : 'email' }}.</p>
                        @php $resetRemaining = max(0, (int) ($resetCooldownUntil ?? 0) - time()); @endphp
                        <div
                            x-data="{
                                storageKey: 'naati_reset_cooldown_until',
                                sentKey: 'naati_reset_sent',
                                serverRemaining: {{ $resetRemaining }},
                                remaining: 0,
                                sent: {{ ($resetSendCount ?? 0) > 0 ? 'true' : 'false' }},
                                timer: null,
                                init() {
                                    const nowSec = Math.floor(Date.now() / 1000);
                                    try {
                                        if (this.serverRemaining > 0) {
                                            localStorage.setItem(this.storageKey, String(nowSec + this.serverRemaining));
                                            localStorage.setItem(this.sentKey, '1');
                                            this.sent = true;
                                        }
                                        const savedUntil = parseInt(localStorage.getItem(this.storageKey) || '0', 10);
                                        const savedRemaining = Math.max(0, savedUntil - nowSec);
                                        this.remaining = Math.max(this.serverRemaining, savedRemaining);
                                        if (localStorage.getItem(this.sentKey) === '1' && this.remaining > 0) {
                                            this.sent = true;
                                        }
                                        if (this.remaining === 0) {
                                            localStorage.removeItem(this.storageKey);
                                        }
                                    } catch (_) {
                                        this.remaining = this.serverRemaining;
                                    }
                                    if (this.remaining > 0) {
                                        this.startTimer();
                                    }
                                },
                                startTimer() {
                                    if (this.timer) clearInterval(this.timer);
                                    this.timer = setInterval(() => {
                                        this.remaining = Math.max(0, this.remaining - 1);
                                        if (this.remaining === 0) {
                                            clearInterval(this.timer);
                                            this.timer = null;
                                            try { localStorage.removeItem(this.storageKey); } catch (_) {}
                                        }
                                    }, 1000);
                                },
                                fmt() {
                                    const m = Math.floor(this.remaining / 60);
                                    const s = String(this.remaining % 60).padStart(2, '0');
                                    return m > 0 ? `${m}:${s}` : `${this.remaining}s`;
                                }
                            }"
                            wire:key="reset-btn-{{ $resetCooldownUntil ?? 0 }}"
                        >
                            <button type="submit" class="btn btn-primary btn-block" wire:loading.attr="disabled" x-bind:disabled="remaining > 0">
                                <span wire:loading.remove wire:target="sendPasswordResetLink">
                                    <span class="btn-inner" x-show="remaining === 0"><span x-text="sent ? 'Resend Reset Link' : 'Send Reset Instructions'">Send Reset Instructions</span> <x-storefront.icon name="send" class="icon-4" /></span>
                                    <span class="btn-inner" x-show="remaining > 0" x-cloak>Resend link in <span x-text="fmt()"></span></span>
                                </span>
                                <span wire:loading wire:target="sendPasswordResetLink"><span class="btn-inner">Sending…</span></span>
                            </button>
                        </div>
                        <button type="button" class="auth-back" wire:click="switchTab('signin')">
                            <x-storefront.icon name="arrow-left" class="icon-4" /> Back to sign in
                        </button>
                    </form>
                    @endif
                @elseif ($mode === 'otp')
                    @if ($otpStep === 'identifier')
                        <div class="auth-copy">
                            <span class="auth-chip"><span class="auth-chip__dot" aria-hidden="true"></span> One-Time Password</span>
                            <h1>Sign in with OTP</h1>
                            <p class="muted">
                                We'll send a one-time code to your registered {{ ($otpChannelSetting ?? 'email') === 'whatsapp' && ! empty($whatsappTemplateSet) ? 'WhatsApp' : 'email' }}.
                            </p>
                        </div>
                        <form wire:submit="requestOtp" id="otp-mobile">
                            <div class="field">
                                <label for="otpIdentifier">Mobile number or email</label>
                                <div class="field-control">
                                    <span class="field-control__icon" aria-hidden="true"><span data-icon="user" data-icon-class="icon-4"></span></span>
                                    <input id="otpIdentifier" type="text" data-auth-identifier wire:model="otpIdentifier" autocomplete="username" inputmode="text" placeholder="Mobile number (+91) or email" @error('otpIdentifier') aria-invalid="true" @enderror>
                                </div>
                                @error('otpIdentifier') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                            </div>
                            @if (($otpChannelSetting ?? 'email') === 'both')
                                <div class="field" data-testid="otp-channel-selector">
                                    <label>Send code via</label>
                                    <div class="row-between" style="justify-content:flex-start;gap:1rem;">
                                        <label class="check-row"><input type="radio" wire:model="otpChannelChoice" value="whatsapp"> WhatsApp</label>
                                        <label class="check-row"><input type="radio" wire:model="otpChannelChoice" value="email"> Email</label>
                                    </div>
                                </div>
                            @endif
                            @if ($statusMessage !== '')
                                <p class="auth-feedback is-{{ $statusTone }}" role="status">{{ $statusMessage }}</p>
                            @endif
                            <button type="submit" class="btn btn-primary btn-block" wire:loading.attr="disabled">
                                <span wire:loading.remove wire:target="requestOtp"><span class="btn-inner">Send OTP</span></span>
                                <span wire:loading wire:target="requestOtp"><span class="btn-inner">Sending…</span></span>
                            </button>
                            <button type="button" class="auth-back" wire:click="backToPassword">
                                <span data-icon="arrow-left" data-icon-class="icon-4"></span> Back to password sign-in
                            </button>
                        </form>
                    @else
                        <div class="auth-copy">
                            <span class="auth-chip"><span class="auth-chip__dot" aria-hidden="true"></span> One-Time Password</span>
                            <h1>Sign in with OTP</h1>
                            <p class="muted">Enter the 6-digit code for {{ $otpIdentifier }}.</p>
                        </div>
                        <form wire:submit="verifyOtp" id="otp-code">
                            <div class="field">
                                <p id="otp-label" class="field__label-row"><label for="otpCode">One-Time Password</label></p>
                                <div class="field-control">
                                    <span class="field-control__icon" aria-hidden="true"><span data-icon="lock-keyhole" data-icon-class="icon-4"></span></span>
                                    <input id="otpCode" type="text" inputmode="numeric" maxlength="6" wire:model="otpCode" autocomplete="one-time-code" placeholder="6-digit code" aria-labelledby="otp-label" @error('otpCode') aria-invalid="true" @enderror>
                                </div>
                                @error('otpCode') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                            </div>
                            @if ($statusMessage !== '')
                                <p class="auth-feedback is-{{ $statusTone }}" role="status">{{ $statusMessage }}</p>
                            @endif
                            <button type="submit" class="btn btn-primary btn-block" wire:loading.attr="disabled">
                                <span wire:loading.remove wire:target="verifyOtp"><span class="btn-inner">Verify OTP</span></span>
                                <span wire:loading wire:target="verifyOtp"><span class="btn-inner">Verifying…</span></span>
                            </button>
                            @php $otpRemaining = max(0, (int) ($otpCooldownUntil ?? 0) - time()); @endphp
                            <div
                                class="otp-meta"
                                x-data="{
                                    storageKey: 'naati_otp_cooldown_until',
                                    serverRemaining: {{ $otpRemaining }},
                                    remaining: 0,
                                    timer: null,
                                    init() {
                                        const nowSec = Math.floor(Date.now() / 1000);
                                        try {
                                            if (this.serverRemaining > 0) {
                                                localStorage.setItem(this.storageKey, String(nowSec + this.serverRemaining));
                                            }
                                            const savedUntil = parseInt(localStorage.getItem(this.storageKey) || '0', 10);
                                            const savedRemaining = Math.max(0, savedUntil - nowSec);
                                            this.remaining = Math.max(this.serverRemaining, savedRemaining);
                                            if (this.remaining === 0) {
                                                localStorage.removeItem(this.storageKey);
                                            }
                                        } catch (_) {
                                            this.remaining = this.serverRemaining;
                                        }
                                        if (this.remaining > 0) {
                                            this.startTimer();
                                        }
                                    },
                                    startTimer() {
                                        if (this.timer) clearInterval(this.timer);
                                        this.timer = setInterval(() => {
                                            this.remaining = Math.max(0, this.remaining - 1);
                                            if (this.remaining === 0) {
                                                clearInterval(this.timer);
                                                this.timer = null;
                                                try { localStorage.removeItem(this.storageKey); } catch (_) {}
                                            }
                                        }, 1000);
                                    },
                                    fmt() {
                                        const m = Math.floor(this.remaining / 60);
                                        const s = String(this.remaining % 60).padStart(2, '0');
                                        return m > 0 ? `${m}:${s}` : `${this.remaining}s`;
                                    }
                                }"
                                wire:key="otp-resend-{{ $otpCooldownUntil ?? 0 }}"
                            >
                                <button type="button" class="text-link" wire:click="requestOtp" wire:loading.attr="disabled" x-bind:disabled="remaining > 0">
                                    <span x-show="remaining === 0">Resend OTP</span>
                                    <span x-show="remaining > 0" x-cloak>Resend OTP in <span x-text="fmt()"></span></span>
                                </button>
                                <button type="button" class="text-link is-muted" wire:click="startOtp">Change number</button>
                            </div>
                            <button type="button" class="auth-back" wire:click="backToPassword">
                                <span data-icon="arrow-left" data-icon-class="icon-4"></span> Back to password sign-in
                            </button>
                        </form>
                    @endif
                @else
                    <div class="auth-copy">
                        <span class="auth-chip"><span class="auth-chip__dot" aria-hidden="true"></span> Fresh Harvest Access</span>
                        <h1>Welcome Back!</h1>
                        <p class="muted">Sign in to your {{ brand()->name() }} account and continue shopping fresh.</p>
                    </div>
                    <form wire:submit="login" id="signin-form">
                        <div class="field">
                            <label for="identifier">Mobile Number or Email Address</label>
                            <div class="field-control">
                                <span class="field-control__icon" aria-hidden="true"><span data-icon="user" data-icon-class="icon-4"></span></span>
                                <input id="identifier" type="text" data-auth-identifier wire:model="identifier" autocomplete="username" inputmode="text" placeholder="Mobile number (+91) or email" @error('identifier') aria-invalid="true" @enderror>
                            </div>
                            @error('identifier') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div class="field">
                            <label for="password">Password</label>
                            <div class="field-control field-control--trailing">
                                <span class="field-control__icon" aria-hidden="true"><span data-icon="lock-keyhole" data-icon-class="icon-4"></span></span>
                                <input id="password" type="{{ $showPassword ? 'text' : 'password' }}" wire:model="password" autocomplete="current-password" placeholder="Enter your password" @error('password') aria-invalid="true" @enderror>
                                <button type="button" class="field-control__toggle" wire:click="$toggle('showPassword')" aria-label="{{ $showPassword ? 'Hide password' : 'Show password' }}" aria-pressed="{{ $showPassword ? 'true' : 'false' }}">
                                    <span data-icon="{{ $showPassword ? 'eye-off' : 'eye' }}" data-icon-class="icon-4"></span>
                                </button>
                            </div>
                            @error('password') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div class="row-between">
                            <label class="check-row"><input type="checkbox" wire:model="remember"> Remember Me</label>
                            <button type="button" class="text-link" wire:click="switchTab('reset')">Forgot Password?</button>
                        </div>
                        @if ($statusMessage !== '')
                            <p class="auth-feedback is-{{ $statusTone }}" role="status">{{ $statusMessage }}</p>
                        @endif
                        <button type="submit" class="btn btn-primary btn-block" wire:loading.attr="disabled">
                            <span wire:loading.remove wire:target="login"><span class="btn-inner">Login <span data-icon="arrow-right" data-icon-class="icon-4"></span></span></span>
                            <span wire:loading wire:target="login"><span class="btn-inner">Signing in…</span></span>
                        </button>
                        <p class="or-line"><span>Or sign in with OTP</span></p>
                        <button type="button" class="btn btn-secondary btn-block" wire:click="startOtp" wire:loading.attr="disabled">
                            <span class="btn-inner"><span data-icon="smartphone" data-icon-class="icon-4"></span> Sign in with OTP</span>
                        </button>
                        <p class="auth-switch">New to {{ brand()->name() }}? <a href="{{ route('storefront.register') }}">Create an Account</a></p>
                    </form>
                @endif

                <p class="auth-demo">
                    <span data-icon="info" data-icon-class="icon-3"></span>
                    Shared secure sign-in for customers and staff. Your role determines where you go after login.
                </p>
            </section>

            @include('storefrontend.partials.auth-login-promo')
        </div>
    </div>

    @include('storefrontend.partials.auth-benefit-strip')
    @include('storefrontend.partials.footer')
    <script src="{{ storefront_asset('storefront/js/auth-mobile.js') }}" defer></script>
</div>
