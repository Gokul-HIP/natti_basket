<div>
    @include('storefrontend.partials.header')

    <main id="main" class="sub-shell">
        <div class="wrap sub-wrap">
            @if (! $available)
                <section class="sub-state-card" data-testid="subscribe-unavailable">
                    <div class="sub-state-icon" aria-hidden="true">
                        <x-storefront.icon name="calendar" class="icon-6" />
                    </div>
                    <p class="eyebrow">Daily Subscription</p>
                    <h1 class="display-title">Not available right now</h1>
                    <p class="muted">Our daily fresh basket subscriptions are currently paused or being updated. Please check back soon or continue shopping fresh produce.</p>
                    <div class="sub-state-actions">
                        <a href="{{ route('storefront.home') }}" class="btn btn-primary">Back to shop</a>
                    </div>
                </section>
            @elseif ($existingLive !== null)
                <section class="sub-state-card" data-testid="subscribe-already-active">
                    <div class="sub-state-icon sub-state-icon--ok" aria-hidden="true">
                        <x-storefront.icon name="check-circle-2" class="icon-6" />
                    </div>
                    <p class="eyebrow">Daily Subscription</p>
                    <h1 class="display-title">You already have a {{ strtolower($existingLive->status->label()) }} subscription</h1>
                    <p class="muted">
                        {{ $existingLive->members }} {{ $existingLive->members === 1 ? 'member' : 'members' }} ·
                        Starts {{ $existingLive->start_date->format('D j M Y') }} ·
                        {{ $existingLive->plan_days }} deliveries.
                    </p>
                    <div class="sub-state-actions">
                        <a href="{{ route('storefront.profile') }}#my-subscription" class="btn btn-primary">View My Subscription</a>
                    </div>
                </section>
            @else
                <div class="sub-head">
                    <p class="eyebrow">Daily Farm-Fresh Basket</p>
                    <h1 class="display-title">Start your subscription</h1>
                    <p class="muted">{{ $planDays }} fresh deliveries, one every day, directly from partner farms.</p>
                </div>

                <div
                    id="subscribe-app"
                    class="sub-layout"
                    data-quote-url="{{ route('storefront.subscription.quote') }}"
                    data-max-members="{{ $maxMembers }}"
                    data-plan-days="{{ $planDays }}"
                    data-initial-total="{{ (int) ($quote['total_amount_paise'] ?? 0) }}"
                    data-draft-key="naati_subscribe_draft_v1"
                    data-draft-ttl-ms="7200000"
                    x-data="{
                        draftKey: 'naati_subscribe_draft_v1',
                        draftVersion: 1,
                        draftTtlMs: 7200000,
                        validAddressIds: {{ \Illuminate\Support\Js::from($addresses->where('serviceable', true)->pluck('id')->values()->all()) }},
                        validSlotIds: {{ \Illuminate\Support\Js::from($deliverySlots->where('is_full', false)->pluck('id')->values()->all()) }},
                        canStartTomorrow: {{ $canStartTomorrow ? 'true' : 'false' }},
                        returnedAddressId: {{ (int) $returnedAddressId }},
                        returnedAddressServiceable: {{ $returnedAddressServiceable ? 'true' : 'false' }},
                        step: 1,
                        maxStep: 6,
                        members: @entangle('members').live,
                        quote: {{ \Illuminate\Support\Js::from($quote) }},
                        quoting: false,
                        quoteError: '',
                        name: @entangle('customerName'),
                        addressId: @entangle('customerAddressId'),
                        slotId: @entangle('deliverySlotId'),
                        startChoice: @entangle('startChoice'),
                        autoRenew: @entangle('autoRenew'),
                        stepTitles: ['Your details', 'Delivery address', 'Delivery time', 'Members', 'Start date', 'Summary'],
                        init() {
                            this.restoreDraft();
                            this.applyHashOrReturnedStep();
                            window.addEventListener('popstate', (e) => {
                                const fromState = e.state && Number(e.state.subStep);
                                const fromHash = this.parseStepHash();
                                const target = fromState || fromHash;
                                if (target >= 1 && target <= this.maxStep) {
                                    this.step = target;
                                }
                            });
                            ['step', 'name', 'addressId', 'slotId', 'members', 'startChoice', 'autoRenew'].forEach((field) => {
                                this.$watch(field, () => this.saveDraft());
                            });
                        },
                        parseStepHash() {
                            const m = /^#step-([1-6])$/.exec(window.location.hash || '');
                            return m ? Number(m[1]) : 0;
                        },
                        syncHistory(push = true) {
                            const hash = '#step-' + this.step;
                            try {
                                if (push) {
                                    history.pushState({ subStep: this.step }, '', hash);
                                } else {
                                    history.replaceState({ subStep: this.step }, '', hash);
                                }
                            } catch (e) {}
                        },
                        saveDraft() {
                            try {
                                const payload = {
                                    v: this.draftVersion,
                                    savedAt: Date.now(),
                                    step: this.step,
                                    name: this.name,
                                    addressId: Number(this.addressId || 0),
                                    slotId: Number(this.slotId || 0),
                                    members: Number(this.members || 1),
                                    startChoice: this.startChoice,
                                    autoRenew: Boolean(this.autoRenew),
                                };
                                window.sessionStorage.setItem(this.draftKey, JSON.stringify(payload));
                            } catch (e) {}
                        },
                        restoreDraft() {
                            try {
                                const raw = window.sessionStorage.getItem(this.draftKey);
                                if (!raw) return;
                                const data = JSON.parse(raw);
                                if (!data || data.v !== this.draftVersion || !data.savedAt || (Date.now() - Number(data.savedAt)) > this.draftTtlMs) {
                                    window.sessionStorage.removeItem(this.draftKey);
                                    return;
                                }
                                if (typeof data.name === 'string' && data.name.trim() !== '') this.name = data.name;
                                if (this.validAddressIds.includes(Number(data.addressId))) {
                                    this.addressId = Number(data.addressId);
                                } else if (data.addressId) {
                                    this.addressId = 0;
                                }
                                if (this.validSlotIds.includes(Number(data.slotId))) {
                                    this.slotId = Number(data.slotId);
                                } else if (data.slotId) {
                                    this.slotId = 0;
                                }
                                if (Number(data.members) >= 1 && Number(data.members) <= {{ $maxMembers }}) {
                                    const restoredMembers = Number(data.members);
                                    if (restoredMembers !== Number(this.members)) {
                                        this.updateMembers(restoredMembers);
                                    }
                                }
                                if (data.startChoice === 'next_week' || (data.startChoice === 'tomorrow' && this.canStartTomorrow)) {
                                    this.startChoice = data.startChoice;
                                }
                                this.autoRenew = Boolean(data.autoRenew);
                                if (Number(data.step) >= 1 && Number(data.step) <= this.maxStep) {
                                    this.step = Number(data.step);
                                }
                            } catch (e) {}
                        },
                        applyHashOrReturnedStep() {
                            if (this.returnedAddressId > 0) {
                                if (this.returnedAddressServiceable && this.validAddressIds.includes(this.returnedAddressId)) {
                                    this.addressId = this.returnedAddressId;
                                    this.step = 3;
                                } else {
                                    this.step = 2;
                                }
                                this.syncHistory(false);
                                this.saveDraft();
                                return;
                            }
                            const fromHash = this.parseStepHash();
                            if (fromHash >= 1 && fromHash <= this.maxStep) {
                                this.step = fromHash;
                            }
                            this.syncHistory(false);
                        },
                        clearDraft() {
                            try {
                                window.sessionStorage.removeItem(this.draftKey);
                            } catch (e) {}
                        },
                        formatMoney(paise) {
                            const num = Number(paise || 0) / 100;
                            return '₹' + (Number.isInteger(num) ? num.toLocaleString('en-IN') : num.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
                        },
                        async updateMembers(next) {
                            const clamped = Math.max(1, Math.min({{ $maxMembers }}, next));
                            if (clamped === this.members && this.quote) return;
                            this.members = clamped;
                            this.quoting = true;
                            this.quoteError = '';
                            try {
                                const res = await fetch($el.dataset.quoteUrl + '?members=' + encodeURIComponent(clamped), {
                                    headers: { 'Accept': 'application/json' },
                                });
                                if (!res.ok) throw new Error('Could not load quote');
                                this.quote = await res.json();
                            } catch (e) {
                                this.quoteError = 'Unable to update price right now.';
                            } finally {
                                this.quoting = false;
                            }
                        },
                        goToStep(n) {
                            if (n >= 1 && n <= this.maxStep) {
                                this.step = n;
                                this.syncHistory(true);
                                window.scrollTo({ top: 0, behavior: 'smooth' });
                            }
                        },
                        nextStep() {
                            if (this.step < this.maxStep) {
                                this.goToStep(this.step + 1);
                            }
                        },
                        prevStep() {
                            if (this.step > 1) {
                                this.goToStep(this.step - 1);
                            }
                        },
                        canProceed() {
                            if (this.step === 1) return String(this.name || '').trim().length > 0;
                            if (this.step === 2) return Number(this.addressId) > 0;
                            if (this.step === 3) return Number(this.slotId) > 0;
                            if (this.step === 4) return Number(this.members) >= 1 && !this.quoting;
                            if (this.step === 5) return this.startChoice === 'tomorrow' || this.startChoice === 'next_week';
                            return true;
                        }
                    }"
                >
                    <div class="sub-main">
                        {{-- Mobile Progress Bar Stepper --}}
                        <div class="sub-mobile-progress" data-testid="subscribe-mobile-stepper">
                            <div class="sub-mobile-progress__meta">
                                <span x-text="'Step ' + step + ' of ' + maxStep + ' · ' + stepTitles[step - 1]"></span>
                                <span x-text="Math.round((step / maxStep) * 100) + '%'"></span>
                            </div>
                            <div
                                class="sub-mobile-progress__track"
                                role="progressbar"
                                aria-label="Subscription steps progress"
                                aria-valuemin="1"
                                :aria-valuemax="maxStep"
                                :aria-valuenow="step"
                            >
                                <div class="sub-mobile-progress__fill" :style="{ width: ((step / maxStep) * 100) + '%' }"></div>
                            </div>
                        </div>

                        {{-- Desktop Stepper Header --}}
                        <div class="sub-stepper" role="tablist" aria-label="Subscription steps">
                            <template x-for="(label, idx) in stepTitles" :key="idx">
                                <button
                                    type="button"
                                    class="sub-step-dot"
                                    :class="{ 'is-active': step === idx + 1, 'is-done': step > idx + 1 }"
                                    :aria-current="step === idx + 1 ? 'step' : null"
                                    @click="if (idx + 1 <= step) goToStep(idx + 1)"
                                >
                                    <span class="sub-step-num" x-text="step > idx + 1 ? '✓' : (idx + 1)"></span>
                                    <span class="sub-step-label" x-text="label"></span>
                                </button>
                            </template>
                        </div>

                        @if ($paymentMessage !== '')
                            <div class="sub-alert" role="alert" data-testid="subscribe-payment-message">
                                <x-storefront.icon name="info" class="icon-4" />
                                <span>{{ $paymentMessage }}</span>
                            </div>
                        @endif

                        {{-- Step 1: Your details --}}
                        <section class="sub-card" x-show="step === 1 || window.innerWidth >= 960" x-cloak data-step="1">
                            <div class="sub-card__head">
                                <span class="sub-card__num">1</span>
                                <div>
                                    <h2>Your details</h2>
                                    <p class="muted">We’ll use this name and mobile number for delivery updates.</p>
                                </div>
                            </div>
                            <div class="sub-fields">
                                <div class="sub-field">
                                    <label for="sub-name">Full name</label>
                                    <input id="sub-name" type="text" x-model="name" placeholder="Your full name" class="sub-input" maxlength="120" />
                                    @error('customerName') <p class="sub-error">{{ $message }}</p> @enderror
                                </div>
                                <div class="sub-field">
                                    <label for="sub-phone">Mobile number</label>
                                    <input id="sub-phone" type="text" value="{{ $profileUser?->mobile_number ?? '' }}" readonly class="sub-input sub-input--readonly" />
                                    <small class="muted">Linked to your account (read-only).</small>
                                </div>
                            </div>
                        </section>

                        {{-- Step 2: Delivery address --}}
                        <section class="sub-card" x-show="step === 2 || window.innerWidth >= 960" x-cloak data-step="2">
                            <div class="sub-card__head">
                                <span class="sub-card__num">2</span>
                                <div>
                                    <h2>Delivery address</h2>
                                    <p class="muted">Choose a serviceable address for your daily basket.</p>
                                </div>
                            </div>

                            @if ($addresses->isEmpty())
                                <div class="sub-empty" data-testid="subscribe-no-addresses">
                                    <p class="muted">You haven’t saved a delivery address yet. Add one now and we’ll bring you right back to finish your subscription.</p>
                                    <a href="{{ route('storefront.address', ['mode' => 'new', 'return' => '/subscribe']) }}" class="btn btn-primary" data-testid="subscribe-add-address-primary">Add new address</a>
                                </div>
                            @else
                                <div class="sub-option-grid">
                                    @foreach ($addresses as $addr)
                                        <button
                                            type="button"
                                            class="sub-option {{ $addr['serviceable'] ? '' : 'is-disabled' }}"
                                            :class="{ 'is-selected': Number(addressId) === {{ $addr['id'] }} }"
                                            @if ($addr['serviceable'])
                                                @click="addressId = {{ $addr['id'] }}"
                                            @else
                                                disabled
                                            @endif
                                        >
                                            <div class="sub-option__top">
                                                <span class="sub-chip">{{ $addr['label'] }}</span>
                                                @if (! $addr['serviceable'])
                                                    <span class="sub-chip sub-chip--warn">Not serviceable</span>
                                                @else
                                                    <span class="sub-check" aria-hidden="true">✓</span>
                                                @endif
                                            </div>
                                            <strong>{{ $addr['recipient_name'] }}</strong>
                                            <span class="muted">
                                                {{ $addr['line_1'] }}@if($addr['area']), {{ $addr['area'] }}@endif, {{ $addr['city'] }} {{ $addr['pincode'] }}
                                            </span>
                                        </button>
                                    @endforeach
                                </div>
                                <div class="sub-card__foot-link">
                                    <a href="{{ route('storefront.address', ['mode' => 'new', 'return' => '/subscribe']) }}" class="sub-link" data-testid="subscribe-add-address-link">+ Add new address</a>
                                </div>
                            @endif
                            @error('customerAddressId') <p class="sub-error">{{ $message }}</p> @enderror
                            @error('customer_address_id') <p class="sub-error">{{ $message }}</p> @enderror
                        </section>

                        {{-- Step 3: Delivery time --}}
                        <section class="sub-card" x-show="step === 3 || window.innerWidth >= 960" x-cloak data-step="3">
                            <div class="sub-card__head">
                                <span class="sub-card__num">3</span>
                                <div>
                                    <h2>Delivery time</h2>
                                    <p class="muted">Pick your preferred daily delivery window.</p>
                                </div>
                            </div>
                            <div class="sub-option-grid sub-option-grid--slots">
                                @foreach ($deliverySlots as $slot)
                                    <button
                                        type="button"
                                        class="sub-option {{ $slot['is_full'] ? 'is-disabled' : '' }}"
                                        :class="{ 'is-selected': Number(slotId) === {{ $slot['id'] }} }"
                                        @if (! $slot['is_full'])
                                            @click="slotId = {{ $slot['id'] }}"
                                        @else
                                            disabled
                                        @endif
                                    >
                                        <div class="sub-option__top">
                                            <strong>{{ $slot['name'] }}</strong>
                                            @if ($slot['is_full'])
                                                <span class="sub-chip sub-chip--warn">Full</span>
                                            @else
                                                <span class="sub-check" aria-hidden="true">✓</span>
                                            @endif
                                        </div>
                                        <span class="muted">{{ $slot['window'] }}</span>
                                    </button>
                                @endforeach
                            </div>
                            @error('deliverySlotId') <p class="sub-error">{{ $message }}</p> @enderror
                            @error('delivery_slot_id') <p class="sub-error">{{ $message }}</p> @enderror
                        </section>

                        {{-- Step 4: Members --}}
                        <section class="sub-card" x-show="step === 4 || window.innerWidth >= 960" x-cloak data-step="4">
                            <div class="sub-card__head">
                                <span class="sub-card__num">4</span>
                                <div>
                                    <h2>Household members</h2>
                                    <p class="muted">{{ $planDays }} deliveries, one every day. Larger families get bigger daily baskets.</p>
                                </div>
                            </div>
                            <div class="sub-members-row">
                                <div class="sub-stepper-ctrl">
                                    <button type="button" class="sub-qty-btn" @click="updateMembers(members - 1)" :disabled="members <= 1 || quoting" aria-label="Decrease members">−</button>
                                    <span class="sub-qty-val" x-text="members" data-testid="subscribe-members-value">{{ $members }}</span>
                                    <button type="button" class="sub-qty-btn" @click="updateMembers(members + 1)" :disabled="members >= {{ $maxMembers }} || quoting" aria-label="Increase members">+</button>
                                </div>
                                <div class="sub-members-note">
                                    <strong x-text="members + (members === 1 ? ' member' : ' members')"></strong>
                                    <span class="muted">{{ $planDays }} daily deliveries</span>
                                </div>
                            </div>
                            <p class="sub-error" x-show="quoteError" x-text="quoteError"></p>
                            @error('members') <p class="sub-error">{{ $message }}</p> @enderror
                        </section>

                        {{-- Step 5: Start date --}}
                        <section class="sub-card" x-show="step === 5 || window.innerWidth >= 960" x-cloak data-step="5">
                            <div class="sub-card__head">
                                <span class="sub-card__num">5</span>
                                <div>
                                    <h2>Start date</h2>
                                    <p class="muted">When would you like your first basket?</p>
                                </div>
                            </div>
                            <div class="sub-option-grid sub-option-grid--2">
                                <button
                                    type="button"
                                    class="sub-option {{ $canStartTomorrow ? '' : 'is-disabled' }}"
                                    :class="{ 'is-selected': startChoice === 'tomorrow' }"
                                    @if ($canStartTomorrow)
                                        @click="startChoice = 'tomorrow'"
                                    @else
                                        disabled
                                    @endif
                                >
                                    <div class="sub-option__top">
                                        <strong>Tomorrow ({{ $tomorrowLabel }})</strong>
                                        @if ($canStartTomorrow)
                                            <span class="sub-check" aria-hidden="true">✓</span>
                                        @else
                                            <span class="sub-chip sub-chip--warn">Cut-off passed</span>
                                        @endif
                                    </div>
                                    <span class="muted">
                                        @if ($canStartTomorrow)
                                            Starts right away tomorrow morning.
                                        @else
                                            Daily cut-off ({{ $sameDayCutoff }}) has passed for tomorrow.
                                        @endif
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    class="sub-option"
                                    :class="{ 'is-selected': startChoice === 'next_week' }"
                                    @click="startChoice = 'next_week'"
                                >
                                    <div class="sub-option__top">
                                        <strong>Next week ({{ $nextWeekLabel }})</strong>
                                        <span class="sub-check" aria-hidden="true">✓</span>
                                    </div>
                                    <span class="muted">Fresh start on the next week start day.</span>
                                </button>
                            </div>
                            @error('start_choice') <p class="sub-error">{{ $message }}</p> @enderror
                        </section>

                        {{-- Step 6: Summary & Policy --}}
                        <section class="sub-card" x-show="step === 6 || window.innerWidth >= 960" x-cloak data-step="6">
                            <div class="sub-card__head">
                                <span class="sub-card__num">✓</span>
                                <div>
                                    <h2>Review &amp; confirm</h2>
                                    <p class="muted">Check your plan details before payment.</p>
                                </div>
                            </div>

                            <label class="sub-autorenew">
                                <input type="checkbox" x-model="autoRenew" />
                                <div>
                                    <strong>Auto-renew when this plan ends</strong>
                                    <p class="muted">We will charge your wallet if it has enough balance, otherwise send a payment link.</p>
                                </div>
                            </label>

                            <div class="sub-policy">
                                <h3>Good to know</h3>
                                <ul>
                                    <li>Vacation pauses must be informed at least a day before (cut-off {{ $noticeCutoff }} IST). Skipped days are added at the end of your plan.</li>
                                    <li>Cancellation with a refund is available only before your first delivery is completed.</li>
                                </ul>
                            </div>
                        </section>

                        {{-- Mobile step nav buttons --}}
                        <div class="sub-step-nav">
                            <button type="button" class="btn btn-outline" x-show="step > 1" @click="prevStep()">Back</button>
                            <button type="button" class="btn btn-primary" x-show="step < maxStep" :disabled="!canProceed()" @click="nextStep()">Continue</button>
                        </div>
                    </div>

                    {{-- Sticky Desktop Summary Card --}}
                    <aside class="sub-summary-col">
                        <div class="sub-summary-card">
                            <h2>Plan Summary</h2>
                            <dl class="sub-summary-list">
                                <div>
                                    <dt>Deliveries</dt>
                                    <dd>{{ $planDays }} days (daily)</dd>
                                </div>
                                <div>
                                    <dt>Members</dt>
                                    <dd x-text="members"></dd>
                                </div>
                                <div>
                                    <dt>Plan price</dt>
                                    <dd x-text="quote ? formatMoney(quote.price_amount_paise) : '—'"></dd>
                                </div>
                                <div x-show="quote && quote.delivery_charge_enabled">
                                    <dt>One-time delivery fee</dt>
                                    <dd x-text="quote ? formatMoney(quote.delivery_charge_amount_paise) : '₹0'"></dd>
                                </div>
                                <div class="sub-summary-total">
                                    <dt>Total payable</dt>
                                    <dd x-text="quote ? formatMoney(quote.total_amount_paise) : '—'" data-testid="subscribe-summary-total"></dd>
                                </div>
                            </dl>

                            <button
                                type="button"
                                class="btn btn-primary sub-pay-btn"
                                wire:click="startPayment"
                                wire:loading.attr="disabled"
                                wire:target="startPayment"
                                :disabled="quoting"
                                data-testid="subscribe-pay-btn"
                            >
                                <span wire:loading.remove wire:target="startPayment">Pay <span x-text="quote ? formatMoney(quote.total_amount_paise) : ''"></span></span>
                                <span wire:loading wire:target="startPayment">Preparing payment…</span>
                            </button>
                            @if ($paymentMessage !== '')
                                <p class="sub-error" role="alert" data-testid="subscribe-pay-error">{{ $paymentMessage }}</p>
                            @endif
                            <p class="sub-secure muted">Secured by Razorpay · UPI, cards &amp; netbanking</p>
                        </div>
                    </aside>

                    {{-- Mobile Sticky Bottom Bar --}}
                    <div class="sub-sticky-bar">
                        <div class="sub-sticky-total">
                            <span class="muted">Total</span>
                            <strong x-text="quote ? formatMoney(quote.total_amount_paise) : '—'"></strong>
                        </div>
                        <button type="button" class="btn btn-primary" x-show="step < maxStep" :disabled="!canProceed()" @click="nextStep()">Next</button>
                        <button type="button" class="btn btn-primary" x-show="step === maxStep" wire:click="startPayment" wire:loading.attr="disabled" wire:target="startPayment">
                            <span wire:loading.remove wire:target="startPayment">Pay Now</span>
                            <span wire:loading wire:target="startPayment">Opening…</span>
                        </button>
                    </div>
                </div>
            @endif
        </div>
    </main>

</div>

@if ($available && $existingLive === null)
@script
<script>
    let subRazorpayOpening = false;

    const loadSubRazorpay = () => new Promise((resolve, reject) => {
        if (typeof window.Razorpay === 'function') {
            resolve(window.Razorpay);
            return;
        }
        const existing = document.querySelector('script[data-razorpay-checkout="1"]');
        if (existing) {
            if (existing.dataset.failed === '1') {
                existing.remove();
            } else {
                existing.addEventListener('load', () => resolve(window.Razorpay), { once: true });
                existing.addEventListener('error', () => reject(new Error('Failed to load Razorpay Checkout.')), { once: true });
                return;
            }
        }
        const script = document.createElement('script');
        script.src = 'https://checkout.razorpay.com/v1/checkout.js';
        script.async = true;
        script.dataset.razorpayCheckout = '1';
        const timer = window.setTimeout(() => {
            script.dataset.failed = '1';
            reject(new Error('Timed out loading Razorpay Checkout.'));
        }, 12000);
        script.onload = () => {
            window.clearTimeout(timer);
            resolve(window.Razorpay);
        };
        script.onerror = () => {
            window.clearTimeout(timer);
            script.dataset.failed = '1';
            reject(new Error('Failed to load Razorpay Checkout script.'));
        };
        document.head.appendChild(script);
    });

    window.naatiOpenSubscriptionRazorpay = async (payload) => {
        if (!payload || !payload.keyId || !payload.orderId || !payload.amount) {
            console.error('Subscription Razorpay missing required payment payload.');
            $wire.set('awaitingGateway', false);
            $wire.set('paymentMessage', !payload || !payload.keyId
                ? 'Online payment is not available right now. Please contact support.'
                : 'Payment could not be started. Please try again.');
            return;
        }
        if (subRazorpayOpening) {
            return;
        }
        subRazorpayOpening = true;
        try {
            const RazorpayCtor = await loadSubRazorpay();
            const rzp = new RazorpayCtor({
                key: payload.keyId,
                amount: payload.amount,
                currency: payload.currency || 'INR',
                name: @js(brand()->name()),
                description: 'Daily Fresh Basket Subscription',
                order_id: payload.orderId,
                prefill: {
                    name: payload.name || '',
                    email: payload.email || '',
                    contact: payload.contact || '',
                },
                theme: { color: '#1b4332' },
                handler: function (response) {
                    subRazorpayOpening = false;
                    try { window.sessionStorage.removeItem('naati_subscribe_draft_v1'); } catch (e) {}
                    $wire.confirmRazorpayPayment(response.razorpay_payment_id, response.razorpay_signature);
                },
                modal: {
                    ondismiss: function () {
                        subRazorpayOpening = false;
                        $wire.paymentDismissed();
                    },
                },
            });
            rzp.on('payment.failed', function (err) {
                subRazorpayOpening = false;
                console.error('Subscription Razorpay payment.failed', err?.error?.description || '');
                $wire.paymentDismissed();
            });
            rzp.open();
        } catch (error) {
            subRazorpayOpening = false;
            console.error('Subscription Razorpay error:', error);
            $wire.set('awaitingGateway', false);
            $wire.set('paymentMessage', 'Payment window could not load. Check your connection and try again.');
        }
    };

    $wire.on('subscribe-validation-failed', ({ step }) => {
        const section = document.querySelector('[data-step="' + Number(step || 1) + '"]');
        if (section) {
            section.scrollIntoView({ behavior: 'smooth', block: 'center' });
            const focusTarget = section.querySelector('input, button, a, select, textarea');
            if (focusTarget && typeof focusTarget.focus === 'function') {
                window.setTimeout(() => focusTarget.focus({ preventScroll: true }), 180);
            }
        }
    });

    $wire.on('open-subscription-razorpay', ({ payload }) => {
        window.naatiOpenSubscriptionRazorpay(payload);
    });
</script>
@endscript
@endif
