@props([
    'subscription' => null,
    'deliveredCount' => 0,
    'effectiveStatus' => null,
    'nextScheduledDelivery' => null,
    'activePause' => null,
    'upcomingPauses' => null,
    'extraDays' => 0,
    'available' => false,
    'fromPricePaise' => null,
    'autoRenewUrl' => '',
    'vacationAddUrl' => '',
    'vacationCancelBaseUrl' => '',
    'slotChangeUrl' => '',
    'slotOptions' => null,
    'csrfToken' => '',
    'earliestVacationDate' => '',
    'noticeCutoffLabel' => '8:00 PM',
    'maxPauseDays' => null,
    'isWebview' => false,
])
@php
    $pauses = $upcomingPauses ?? collect();
    $slotsList = $slotOptions ?? collect();
    $todayIst = \Carbon\CarbonImmutable::now('Asia/Kolkata')->startOfDay();
    $earliestStr = $earliestVacationDate !== '' ? $earliestVacationDate : $todayIst->addDay()->toDateString();
    $uid = 'subcard-'.($subscription?->id ?? 'empty');
@endphp

@if ($subscription !== null && $effectiveStatus === \App\Enums\SubscriptionStatus::PendingPayment)
    <section class="sub-member-card" id="my-subscription" data-testid="profile-my-subscription">
        <div class="sub-member-card__top">
            <p class="sub-member-card__eyebrow">
                <x-storefront.icon name="calendar-check" class="icon-4" />
                <span>Daily Subscription</span>
            </p>
            <span class="sub-member-chip sub-member-chip--pending" data-testid="subscription-status-chip">Payment pending</span>
        </div>
        <h2 class="sub-member-card__title">Naati Daily Basket</h2>
        <p class="sub-member-card__sub">
            {{ $subscription->members }} {{ $subscription->members === 1 ? 'member' : 'members' }}
            @if ($subscription->slot)
                · {{ $subscription->slot->name }} delivery {{ $subscription->slot->displayWindow() }}
            @endif
        </p>
        <p class="sub-member-progress__note" style="margin-top:12px;">Complete your payment to activate your daily basket schedule.</p>
        <a href="{{ route('storefront.subscribe') }}" class="sub-member-cta" data-testid="subscription-complete-payment">Complete payment</a>
    </section>
@elseif ($subscription !== null)
    @php
        $statusEnum = $effectiveStatus ?? $subscription->status;
        $subChipModifier = match ($statusEnum) {
            \App\Enums\SubscriptionStatus::Active => 'active',
            \App\Enums\SubscriptionStatus::Upcoming => 'upcoming',
            \App\Enums\SubscriptionStatus::Paused => 'paused',
            \App\Enums\SubscriptionStatus::Completed => 'completed',
            \App\Enums\SubscriptionStatus::Cancelled => 'cancelled',
            default => 'pending',
        };
        $subPct = $subscription->plan_days > 0 ? min(100, (int) round(($deliveredCount / $subscription->plan_days) * 100)) : 0;
        $subDaysLeft = max(0, (int) $subscription->plan_days - $deliveredCount);
        $subNextLabel = null;
        if ($nextScheduledDelivery !== null) {
            $nd = $nextScheduledDelivery->delivery_date->setTimezone('Asia/Kolkata')->startOfDay();
            $prefix = $nd->equalTo($todayIst) ? 'Today, ' : ($nd->equalTo($todayIst->addDay()) ? 'Tomorrow, ' : '');
            $subNextLabel = $prefix.$nd->format('D j M').($nextScheduledDelivery->slot ? ' · '.$nextScheduledDelivery->slot->name : '');
        }
        $canPause = in_array($statusEnum, [\App\Enums\SubscriptionStatus::Upcoming, \App\Enums\SubscriptionStatus::Active, \App\Enums\SubscriptionStatus::Paused], true);
        $nextPackItemsLabel = 'Your basket is being prepared by our team.';
        if ($nextScheduledDelivery !== null && $nextScheduledDelivery->order_id !== null) {
            $nextOrder = $nextScheduledDelivery->relationLoaded('order')
                ? $nextScheduledDelivery->order
                : \App\Models\Order::query()->with('items')->find($nextScheduledDelivery->order_id);
            if ($nextOrder !== null && $nextOrder->items->isNotEmpty()) {
                $nextPackItemsLabel = $nextOrder->items
                    ->map(fn ($it) => trim($it->product_name_snapshot.' '.($it->package_label_snapshot ? '('.$it->package_label_snapshot.')' : '').' × '.rtrim(rtrim(number_format((float) $it->quantity, 2, '.', ''), '0'), '.')))
                    ->implode(', ');
            }
        }
    @endphp
    <section
        class="sub-member-card"
        id="my-subscription"
        data-testid="profile-my-subscription"
        data-sub-card="{{ $uid }}"
        data-subscription-id="{{ $subscription->id }}"
        data-auto-renew-url="{{ $autoRenewUrl }}"
        data-vac-add-url="{{ $vacationAddUrl }}"
        data-vac-cancel-base="{{ $vacationCancelBaseUrl }}"
        data-slot-change-url="{{ $slotChangeUrl }}"
        data-csrf="{{ $csrfToken }}"
    >
        <div class="sub-member-card__top">
            <p class="sub-member-card__eyebrow">
                <x-storefront.icon name="calendar-check" class="icon-4" />
                <span>Daily Subscription</span>
            </p>
            <span class="sub-member-chip sub-member-chip--{{ $subChipModifier }}" data-testid="subscription-status-chip">{{ $statusEnum->label() }}</span>
        </div>

        <h2 class="sub-member-card__title">Naati Daily Basket</h2>
        <p class="sub-member-card__sub">
            {{ $subscription->members }} {{ $subscription->members === 1 ? 'member' : 'members' }}
            @if ($subscription->slot)
                · {{ $subscription->slot->name }} delivery {{ $subscription->slot->displayWindow() }}
            @endif
        </p>

        <div class="sub-member-progress">
            <div class="sub-member-progress__head">
                <span class="sub-member-progress__num">{{ $deliveredCount }} of {{ $subscription->plan_days }}</span>
                <span class="sub-member-progress__label">deliveries completed</span>
            </div>
            <div
                class="sub-member-progress__track"
                role="progressbar"
                aria-label="Subscription deliveries progress"
                aria-valuemin="0"
                aria-valuemax="{{ $subscription->plan_days }}"
                aria-valuenow="{{ $deliveredCount }}"
            >
                <div class="sub-member-progress__fill" style="width: {{ $subPct }}%"></div>
            </div>
            <p class="sub-member-progress__note">
                @if ($statusEnum === \App\Enums\SubscriptionStatus::Upcoming)
                    Starts {{ $subscription->start_date->format('D j M') }}
                @elseif ($statusEnum === \App\Enums\SubscriptionStatus::Completed)
                    Completed · {{ $subscription->plan_days }} of {{ $subscription->plan_days }} delivered
                @else
                    {{ $subDaysLeft }} {{ $subDaysLeft === 1 ? 'day' : 'days' }} left
                @endif
                @if ($subscription->end_date)
                    · Ends {{ $subscription->end_date->format('D j M Y') }}@if ($extraDays > 0) (+{{ $extraDays }} {{ $extraDays === 1 ? 'day' : 'days' }} for vacation)@endif
                @endif
            </p>
        </div>

        <dl class="sub-member-grid">
            <div>
                <dt><x-storefront.icon name="calendar" class="icon-3" /> Start date</dt>
                <dd>{{ $subscription->start_date->format('D j M Y') }}</dd>
            </div>
            <div>
                <dt><x-storefront.icon name="calendar-check" class="icon-3" /> End date</dt>
                <dd>{{ $subscription->end_date?->format('D j M Y') ?? '—' }}</dd>
            </div>
            <div>
                <dt><x-storefront.icon name="clock" class="icon-3" /> Delivery slot</dt>
                <dd>{{ $subscription->slot?->name ?? '—' }}</dd>
            </div>
            <div>
                <dt><x-storefront.icon name="wallet" class="icon-3" /> Total paid</dt>
                <dd>₹{{ number_format($subscription->total_amount_paise / 100, 2) }}</dd>
            </div>
        </dl>

        @if (is_array($subscription->address_snapshot) && ! empty($subscription->address_snapshot['address_line_1']))
            <div class="sub-member-line">
                <x-storefront.icon name="map-pin" class="icon-4" />
                <span class="sub-member-line__text">
                    Delivering to {{ $subscription->address_snapshot['address_line_1'] }}@if(! empty($subscription->address_snapshot['area'])), {{ $subscription->address_snapshot['area'] }}@endif, {{ $subscription->address_snapshot['city'] ?? '' }} {{ $subscription->address_snapshot['pincode'] ?? '' }}
                </span>
            </div>
        @endif

        @if ($statusEnum === \App\Enums\SubscriptionStatus::Paused && $activePause !== null)
            <div class="sub-member-next" data-testid="subscription-paused-note">
                <x-storefront.icon name="clock" class="icon-4" />
                <span>Paused until {{ $activePause->to_date->format('D j M') }} · deliveries resume {{ $activePause->to_date->addDay()->format('D j M') }}</span>
            </div>
        @elseif ($subNextLabel !== null && in_array($statusEnum, [\App\Enums\SubscriptionStatus::Active, \App\Enums\SubscriptionStatus::Upcoming], true))
            <div class="sub-member-next" data-testid="subscription-next-delivery" style="flex-direction:column;align-items:flex-start;gap:4px;">
                <div style="display:flex;align-items:center;gap:8px;">
                    <x-storefront.icon name="truck" class="icon-4" />
                    <span>Next delivery: {{ $subNextLabel }}</span>
                </div>
                @if ($nextPackItemsLabel !== null)
                    <div style="font-size:0.8rem;font-weight:500;color:#dcfce7;padding-left:24px;" data-testid="subscription-next-pack-items">{{ $nextPackItemsLabel }}</div>
                @endif
            </div>
        @endif

        @if ($pauses->isNotEmpty())
            <div style="margin-top:12px;display:grid;gap:8px;" data-testid="subscription-vacations-list">
                @foreach ($pauses as $vp)
                    @php
                        $cancellable = $vp->to_date->toDateString() >= $earliestStr;
                        $closedLabel = $vp->from_date->equalTo($vp->to_date)
                            ? $vp->from_date->format('j M')
                            : $vp->from_date->format('j M').' – '.$vp->to_date->format('j M');
                    @endphp
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:9px 12px;border-radius:12px;background:rgba(255,255,255,0.1);font-size:0.84rem;">
                        <span>Vacation: <strong>{{ $vp->from_date->format('j M') }} – {{ $vp->to_date->format('j M') }}</strong> ({{ $vp->days }}d)</span>
                        @if ($cancellable && $vacationCancelBaseUrl !== '')
                            <button
                                type="button"
                                data-sub-cancel-vacation="{{ $vp->id }}"
                                style="background:rgba(255,255,255,0.18);color:#fff;border:none;border-radius:999px;padding:4px 10px;font-size:0.76rem;font-weight:600;cursor:pointer;"
                            >Cancel</button>
                        @elseif (! $cancellable)
                            <span style="font-size:0.74rem;color:#dcfce7;opacity:0.9;">Changes closed for {{ $closedLabel }}</span>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif

        @if ($canPause)
            <div style="margin-top:14px;display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
                @if ($vacationAddUrl !== '')
                    <button
                        type="button"
                        data-sub-open-modal="{{ $uid }}-vac"
                        data-testid="subscription-vacation-open"
                        style="background:rgba(255,255,255,0.16);color:#fff;border:1px solid rgba(255,255,255,0.32);border-radius:999px;padding:8px 16px;font-size:0.85rem;font-weight:600;cursor:pointer;"
                    >Going on vacation?</button>
                @endif
                @if ($slotChangeUrl !== '' && $slotsList->isNotEmpty())
                    <button
                        type="button"
                        data-sub-open-modal="{{ $uid }}-slot"
                        data-testid="subscription-slot-open"
                        style="background:transparent;color:#dcfce7;border:none;padding:8px 10px;font-size:0.85rem;font-weight:600;text-decoration:underline;cursor:pointer;"
                    >Change delivery slot</button>
                @endif
            </div>
        @endif

        <div class="sub-member-footer">
            <div>
                <strong>Auto-renew when plan ends</strong>
                <p>We’ll charge your wallet if it has enough balance, otherwise send a payment link.</p>
                <p data-sub-renew-error style="color:#fecaca;font-size:0.8rem;margin-top:4px;" hidden></p>
            </div>
            <button
                type="button"
                role="switch"
                class="sub-member-toggle{{ $subscription->auto_renew ? ' is-on' : '' }}"
                aria-checked="{{ $subscription->auto_renew ? 'true' : 'false' }}"
                data-sub-renew-toggle
                data-testid="profile-subscription-autorenew-toggle"
                aria-label="Toggle auto-renew"
            >
                <span class="sub-member-toggle__thumb"></span>
            </button>
        </div>

        {{-- Vacation Modal (teleported to <body> via vanilla JS so overflow:hidden never clips it) --}}
        @if ($canPause && $vacationAddUrl !== '')
            <div id="{{ $uid }}-vac" class="sub-modal-overlay" hidden role="dialog" aria-modal="true" aria-label="Schedule a vacation" data-testid="subscription-vacation-modal" data-sub-teleport="1">
                <div class="sub-modal-sheet">
                    <div class="sub-modal-handle" aria-hidden="true"></div>
                    <div class="sub-modal-head">
                        <h3>Schedule a vacation</h3>
                        <button type="button" class="sub-modal-close" data-sub-close-modal aria-label="Close">×</button>
                    </div>
                    <p style="margin:0 0 12px;font-size:0.84rem;color:#475569;">
                        Changes must be informed before {{ $noticeCutoffLabel }} the day before. Skipped days are added at the end of your plan.
                        @if ($maxPauseDays !== null) Max {{ $maxPauseDays }} days per pause. @endif
                    </p>
                    <div style="display:grid;gap:12px;">
                        <div class="sub-modal-dates">
                            <label class="sub-modal-field">
                                <span>From</span>
                                <input type="date" class="sub-modal-input" data-vac-from value="{{ $earliestStr }}" min="{{ $earliestStr }}" />
                            </label>
                            <label class="sub-modal-field">
                                <span>To</span>
                                <input type="date" class="sub-modal-input" data-vac-to value="{{ $earliestStr }}" min="{{ $earliestStr }}" />
                            </label>
                        </div>
                        <label class="sub-modal-field">
                            <span>Note (optional)</span>
                            <input type="text" class="sub-modal-input" data-vac-note maxlength="255" placeholder="e.g. Travelling" />
                        </label>
                        <p data-vac-preview style="margin:0;padding:9px 12px;border-radius:10px;background:#ecfdf5;color:#065f46;font-size:0.84rem;">
                            1 delivery will be skipped and added at the end of your plan.
                        </p>
                        <p data-vac-error style="margin:0;color:#b91c1c;font-size:0.84rem;" hidden></p>
                        <button type="button" class="sub-modal-submit" data-vac-submit data-testid="subscription-vacation-submit">Confirm vacation</button>
                    </div>
                </div>
            </div>
        @endif

        {{-- Change Delivery Slot Modal (teleported to <body>) --}}
        @if ($canPause && $slotChangeUrl !== '' && $slotsList->isNotEmpty())
            <div id="{{ $uid }}-slot" class="sub-modal-overlay" hidden role="dialog" aria-modal="true" aria-label="Change delivery slot" data-testid="subscription-slot-modal" data-sub-teleport="1">
                <div class="sub-modal-sheet">
                    <div class="sub-modal-handle" aria-hidden="true"></div>
                    <div class="sub-modal-head">
                        <h3>Change delivery slot</h3>
                        <button type="button" class="sub-modal-close" data-sub-close-modal aria-label="Close">×</button>
                    </div>
                    <div style="display:grid;gap:12px;">
                        <label class="sub-modal-field">
                            <span>Select slot</span>
                            <select class="sub-modal-input" data-slot-select>
                                @foreach ($slotsList as $s)
                                    <option value="{{ $s->id }}" @selected((int) $subscription->delivery_slot_id === (int) $s->id)>{{ $s->name }} ({{ $s->displayWindow() }})</option>
                                @endforeach
                            </select>
                        </label>
                        <p style="margin:0;padding:9px 12px;border-radius:10px;background:#ecfdf5;color:#065f46;font-size:0.84rem;">
                            Price stays unchanged. The new slot applies from the next available delivery day.
                        </p>
                        <p data-slot-error style="margin:0;color:#b91c1c;font-size:0.84rem;" hidden></p>
                        <button type="button" class="sub-modal-submit" data-slot-submit>Save delivery slot</button>
                    </div>
                </div>
            </div>
        @endif
    </section>

    <script>
        (function () {
            const card = document.querySelector('[data-sub-card="{{ $uid }}"]');
            if (!card || card.dataset.subInit === '1') return;
            card.dataset.subInit = '1';

            const subId = Number(card.dataset.subscriptionId);
            const headers = () => {
                const h = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
                const tok = document.querySelector('meta[name=csrf-token]')?.content || card.dataset.csrf;
                if (tok) h['X-CSRF-TOKEN'] = tok;
                return h;
            };

            // Teleport modals directly to <body> so no ancestor transform/overflow traps fixed positioning.
            const modals = Array.from(card.querySelectorAll('[data-sub-teleport="1"]'));
            modals.forEach((m) => {
                document.body.appendChild(m);
            });

            let lastTrigger = null;
            const openModal = (id, trigger) => {
                const el = document.getElementById(id);
                if (!el) return;
                lastTrigger = trigger || document.activeElement;
                el.hidden = false;
                document.body.style.overflow = 'hidden';
                const closeBtn = el.querySelector('[data-sub-close-modal]');
                if (closeBtn) closeBtn.focus();
            };
            const closeAll = () => {
                modals.forEach((m) => { m.hidden = true; });
                document.body.style.overflow = '';
                if (lastTrigger && typeof lastTrigger.focus === 'function') lastTrigger.focus();
            };

            card.querySelectorAll('[data-sub-open-modal]').forEach((btn) => {
                btn.addEventListener('click', () => openModal(btn.dataset.subOpenModal, btn));
            });
            modals.forEach((m) => {
                m.addEventListener('click', (e) => { if (e.target === m) closeAll(); });
                m.querySelectorAll('[data-sub-close-modal]').forEach((b) => b.addEventListener('click', closeAll));
            });
            document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeAll(); });

            // Auto-renew toggle
            const renewBtn = card.querySelector('[data-sub-renew-toggle]');
            const renewErr = card.querySelector('[data-sub-renew-error]');
            if (renewBtn) {
                renewBtn.addEventListener('click', async () => {
                    const prev = renewBtn.getAttribute('aria-checked') === 'true';
                    const next = !prev;
                    renewBtn.setAttribute('aria-checked', String(next));
                    renewBtn.classList.toggle('is-on', next);
                    if (renewErr) renewErr.hidden = true;
                    try {
                        const res = await fetch(card.dataset.autoRenewUrl, {
                            method: 'POST',
                            headers: headers(),
                            body: JSON.stringify({ subscription_id: subId, auto_renew: next }),
                        });
                        if (!res.ok) throw new Error('failed');
                    } catch (e) {
                        renewBtn.setAttribute('aria-checked', String(prev));
                        renewBtn.classList.toggle('is-on', prev);
                        if (renewErr) { renewErr.textContent = 'Could not update auto-renew. Please try again.'; renewErr.hidden = false; }
                    }
                });
            }

            // Cancel vacation buttons
            card.querySelectorAll('[data-sub-cancel-vacation]').forEach((btn) => {
                btn.addEventListener('click', async () => {
                    btn.disabled = true;
                    try {
                        const res = await fetch(card.dataset.vacCancelBase + '/' + btn.dataset.subCancelVacation, {
                            method: 'DELETE',
                            headers: headers(),
                        });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok) { alert(data.message || 'Could not cancel vacation.'); btn.disabled = false; return; }
                        window.location.reload();
                    } catch (e) {
                        alert('Could not cancel vacation. Please try again.');
                        btn.disabled = false;
                    }
                });
            });

            // Vacation modal submit + preview
            const vacModal = document.getElementById('{{ $uid }}-vac');
            if (vacModal) {
                const fromEl = vacModal.querySelector('[data-vac-from]');
                const toEl = vacModal.querySelector('[data-vac-to]');
                const noteEl = vacModal.querySelector('[data-vac-note]');
                const prevEl = vacModal.querySelector('[data-vac-preview]');
                const errEl = vacModal.querySelector('[data-vac-error]');
                const subBtn = vacModal.querySelector('[data-vac-submit]');
                const updatePreview = () => {
                    const a = new Date(fromEl.value + 'T00:00:00');
                    const b = new Date(toEl.value + 'T00:00:00');
                    const days = Math.round((b - a) / 86400000) + 1;
                    if (days > 0) {
                        prevEl.textContent = days + (days === 1 ? ' delivery' : ' deliveries') + ' will be skipped and added at the end of your plan.';
                        subBtn.disabled = false;
                    } else {
                        prevEl.textContent = 'Select a valid date range.';
                        subBtn.disabled = true;
                    }
                };
                fromEl.addEventListener('change', () => { if (toEl.value < fromEl.value) toEl.value = fromEl.value; toEl.min = fromEl.value; updatePreview(); });
                toEl.addEventListener('change', updatePreview);
                subBtn.addEventListener('click', async () => {
                    subBtn.disabled = true;
                    errEl.hidden = true;
                    try {
                        const res = await fetch(card.dataset.vacAddUrl, {
                            method: 'POST',
                            headers: headers(),
                            body: JSON.stringify({ subscription_id: subId, from_date: fromEl.value, to_date: toEl.value, note: noteEl.value }),
                        });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok) { errEl.textContent = data.message || 'Could not schedule vacation.'; errEl.hidden = false; subBtn.disabled = false; return; }
                        window.location.reload();
                    } catch (e) {
                        errEl.textContent = 'Could not schedule vacation. Please try again.';
                        errEl.hidden = false;
                        subBtn.disabled = false;
                    }
                });
            }

            // Change slot modal submit
            const slotModal = document.getElementById('{{ $uid }}-slot');
            if (slotModal) {
                const sel = slotModal.querySelector('[data-slot-select]');
                const errEl = slotModal.querySelector('[data-slot-error]');
                const subBtn = slotModal.querySelector('[data-slot-submit]');
                subBtn.addEventListener('click', async () => {
                    subBtn.disabled = true;
                    errEl.hidden = true;
                    try {
                        const res = await fetch(card.dataset.slotChangeUrl, {
                            method: 'POST',
                            headers: headers(),
                            body: JSON.stringify({ subscription_id: subId, slot_id: Number(sel.value) }),
                        });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok) { errEl.textContent = data.message || 'Could not change delivery slot.'; errEl.hidden = false; subBtn.disabled = false; return; }
                        window.location.reload();
                    } catch (e) {
                        errEl.textContent = 'Could not change delivery slot. Please try again.';
                        errEl.hidden = false;
                        subBtn.disabled = false;
                    }
                });
            }
        })();
    </script>
@elseif ($available)
    <section class="sub-member-card" id="my-subscription" data-testid="profile-subscription-empty">
        <div class="sub-member-card__top">
            <p class="sub-member-card__eyebrow">
                <x-storefront.icon name="calendar-check" class="icon-4" />
                <span>Daily Subscription</span>
            </p>
        </div>
        <h2 class="sub-member-card__title">Fresh vegetables at your door every day</h2>
        <p class="sub-member-card__sub">
            @if ($fromPricePaise !== null)
                From ₹{{ number_format($fromPricePaise / 100, 0) }} per month · direct from partner farms.
            @else
                Handpicked seasonal produce delivered every morning.
            @endif
        </p>
        <a href="{{ route('storefront.subscribe') }}" class="sub-member-cta" data-testid="profile-start-subscription">{{ $isWebview ? 'Subscribe' : 'Start subscription' }}</a>
    </section>
@endif
