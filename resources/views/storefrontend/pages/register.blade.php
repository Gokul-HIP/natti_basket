<div>
    <div class="wrap auth-top">
        <div class="auth-grid">
            <section class="plain-card auth-card">
                <div class="auth-brand">
                    <x-brand.logo variant="auth" />
                </div>
                <span class="auth-chip"><span data-icon="wheat" data-icon-class="icon-4"></span> Native Kitchen Club</span>
                <h1>Create Your Account</h1>
                <p class="muted">Join {{ brand()->name() }} and enjoy fresh vegetables harvested at dawn, delivered straight to your kitchen.</p>

                <form wire:submit="register" id="register-form">
                    <div class="field">
                        <div class="field__label-row">
                            <label for="name">Full Name<span class="field__req" aria-hidden="true">*</span></label>
                            <span class="field__hint">As on delivery label</span>
                        </div>
                        <div class="field-control">
                            <span class="field-control__icon" aria-hidden="true"><span data-icon="user" data-icon-class="icon-4"></span></span>
                            <input id="name" type="text" wire:model="name" autocomplete="name" placeholder="e.g. Ananya Rao" @error('name') aria-invalid="true" @enderror>
                        </div>
                        @error('name') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                    </div>

                    <div class="auth-fields-2">
                        <div class="field">
                            <label for="mobile_number">Mobile Number<span class="field__req" aria-hidden="true">*</span></label>
                            <div class="field-control field-control--prefix">
                                <span class="field-control__icon" aria-hidden="true"><span data-icon="smartphone" data-icon-class="icon-4"></span></span>
                                <span class="field-control__prefix" aria-hidden="true">+91</span>
                                <input id="mobile_number" type="tel" data-auth-mobile inputmode="numeric" maxlength="10" pattern="[0-9]{10}" wire:model="mobile_number" autocomplete="tel-national" placeholder="98765 43210" @error('mobile_number') aria-invalid="true" @enderror>
                            </div>
                            @error('mobile_number') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div class="field">
                            <label for="email">Email Address<span class="field__req" aria-hidden="true">*</span></label>
                            <div class="field-control">
                                <span class="field-control__icon" aria-hidden="true"><span data-icon="mail" data-icon-class="icon-4"></span></span>
                                <input id="email" type="email" wire:model="email" autocomplete="email" placeholder="ananya@example.com" @error('email') aria-invalid="true" @enderror>
                            </div>
                            @error('email') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="field">
                        <div class="field__label-row">
                            <label for="password">Create Password<span class="field__req" aria-hidden="true">*</span></label>
                            <span class="field__hint">Enter at least 8 characters</span>
                        </div>
                        <div class="field-control field-control--trailing">
                            <span class="field-control__icon" aria-hidden="true"><span data-icon="lock-keyhole" data-icon-class="icon-4"></span></span>
                            <input id="password" type="{{ $showPassword ? 'text' : 'password' }}" wire:model.live="password" autocomplete="new-password" placeholder="Minimum 8 characters with letters &amp; numbers" @error('password') aria-invalid="true" @enderror>
                            <button type="button" class="field-control__toggle" wire:click="$toggle('showPassword')" aria-label="{{ $showPassword ? 'Hide password' : 'Show password' }}" aria-pressed="{{ $showPassword ? 'true' : 'false' }}">
                                <span data-icon="{{ $showPassword ? 'eye-off' : 'eye' }}" data-icon-class="icon-4"></span>
                            </button>
                        </div>
                        @error('password') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                        <div class="strength is-{{ $passwordStrength }}" aria-live="polite">
                            <div class="strength__bars" aria-hidden="true"><span></span><span></span><span></span></div>
                            <p class="strength__label">
                                @if ($passwordStrength > 0)
                                    Password strength: {{ ['', 'Weak', 'Good', 'Strong'][$passwordStrength] }}
                                @endif
                            </p>
                        </div>
                    </div>

                    <div class="field">
                        <label for="password_confirmation">Confirm Password<span class="field__req" aria-hidden="true">*</span></label>
                        <div class="field-control field-control--trailing">
                            <span class="field-control__icon" aria-hidden="true"><span data-icon="lock-keyhole" data-icon-class="icon-4"></span></span>
                            <input id="password_confirmation" type="{{ $showConfirmPassword ? 'text' : 'password' }}" wire:model="password_confirmation" autocomplete="new-password" placeholder="Re-type your password" @error('password_confirmation') aria-invalid="true" @enderror>
                            <button type="button" class="field-control__toggle" wire:click="$toggle('showConfirmPassword')" aria-label="{{ $showConfirmPassword ? 'Hide password' : 'Show password' }}" aria-pressed="{{ $showConfirmPassword ? 'true' : 'false' }}">
                                <span data-icon="{{ $showConfirmPassword ? 'eye-off' : 'eye' }}" data-icon-class="icon-4"></span>
                            </button>
                        </div>
                        @error('password_confirmation') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                    </div>

                    @if ($referralEnabled)
                        <div class="field" data-testid="register-referral">
                            <div class="field__label-row">
                                <label for="referral_code">Referral code</label>
                                <span class="field__hint">Optional</span>
                            </div>
                            <div class="field-control">
                                <span class="field-control__icon" aria-hidden="true"><span data-icon="user-plus" data-icon-class="icon-4"></span></span>
                                <input id="referral_code" type="text" wire:model="referral_code" autocomplete="off" autocapitalize="characters" placeholder="NB-REF-XXXXXX" @error('referral_code') aria-invalid="true" @enderror>
                            </div>
                            @error('referral_code') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                        </div>
                    @endif

                    <div class="field">
                        <label class="check-row check-row--terms">
                            <input type="checkbox" wire:model="terms" @error('terms') aria-invalid="true" @enderror>
                            <span>I agree to {{ brand()->name() }}'s <b>Terms &amp; Conditions</b> and understand the <b>Privacy Policy</b> regarding daily harvest dispatches.</span>
                        </label>
                        @error('terms') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                    </div>

                    <button type="submit" class="btn btn-primary btn-block" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="register"><span class="btn-inner">Create Account <span data-icon="arrow-right" data-icon-class="icon-4"></span></span></span>
                        <span wire:loading wire:target="register"><span class="btn-inner">Creating account…</span></span>
                    </button>

                    <p class="auth-switch">Already have an account? <a href="{{ route('login') }}">Sign In <span data-icon="chevron-right" data-icon-class="icon-4"></span></a></p>

                    <ul class="auth-trust">
                        <li><span data-icon="wheat" data-icon-class="icon-3"></span> 100% Traceable</li>
                        <li>Morning Slots</li>
                        <li>Zero Cold Store</li>
                    </ul>

                    <p class="auth-demo" style="margin-top:0;border-top:0;padding-top:0">
                        Customer accounts only. Staff and agronomist accounts are created by administrators.
                    </p>
                </form>
            </section>

            @include('storefrontend.partials.auth-register-promo')
        </div>
    </div>

    @include('storefrontend.partials.auth-benefit-strip')
    @include('storefrontend.partials.footer')
    <script src="{{ storefront_asset('storefront/js/auth-mobile.js') }}" defer></script>
</div>
