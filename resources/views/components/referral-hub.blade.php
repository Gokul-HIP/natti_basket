@props([
    'summary',
    'walletUrl',
    'minFirstOrderPaise' => 0,
    'maxRewardsPerReferrer' => 0,
    'isWebview' => false,
])
@php
    $fmt = [\App\Services\ReferralService::class, 'formatRupees'];
    $referrerReward = (int) ($summary['referrer_reward_paise'] ?? 0);
    $friendReward = (int) ($summary['friend_reward_paise'] ?? 0);
    $minFirstOrder = (int) $minFirstOrderPaise;
    $maxRewards = (int) $maxRewardsPerReferrer;
    $brandName = brand()->name();
@endphp

<div class="referral-shell {{ $isWebview ? 'referral-shell--webview' : 'referral-shell--desktop' }}" data-testid="referral-hub">
    <div class="referral-aside">
        {{-- Hero card --}}
        <section class="referral-hero" aria-labelledby="referral-hero-title" data-testid="referral-card">
            <svg class="referral-hero__motif" viewBox="0 0 120 120" fill="none" aria-hidden="true">
                <path d="M98 16C62 18 34 44 26 84c36-6 66-32 72-68Z" fill="currentColor" fill-opacity="0.09" />
                <path d="M26 84C42 64 64 44 92 24" stroke="currentColor" stroke-opacity="0.18" stroke-width="2" stroke-linecap="round" />
                <circle cx="88" cy="84" r="18" stroke="currentColor" stroke-opacity="0.10" stroke-width="2" />
            </svg>

            <div class="referral-hero__badge">
                <svg class="referral-hero__badge-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M20 12v10H4V12" />
                    <path d="M2 7h20v5H2z" />
                    <path d="M12 22V7" />
                    <path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7Z" />
                    <path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7Z" />
                </svg>
                <span>Invite &amp; earn</span>
            </div>

            <h2 id="referral-hero-title" class="referral-hero__title" data-testid="referral-hero-title">
                Give friends fresh produce, earn {{ $fmt($referrerReward) }}
            </h2>
            @if ($friendReward > 0)
                <p class="referral-hero__sub" data-testid="referral-hero-friend-reward">They get {{ $fmt($friendReward) }} too on their first order.</p>
            @endif

            {{-- Ticket-style referral code pill --}}
            <div class="referral-ticket">
                <div class="referral-ticket__meta">
                    <span class="referral-ticket__label">Your code</span>
                    <span class="referral-code__value" data-testid="referral-code">{{ $summary['code'] }}</span>
                </div>
                <button
                    type="button"
                    class="referral-ticket__copy"
                    data-referral-copy="{{ $summary['code'] }}"
                    data-testid="referral-copy-code"
                    aria-label="Copy referral code {{ $summary['code'] }}"
                >Copy code</button>
            </div>

            {{-- Action row --}}
            <div class="referral-actions">
                <a
                    class="referral-btn referral-btn--whatsapp"
                    href="{{ $summary['whatsapp_url'] }}"
                    target="_blank"
                    rel="noopener"
                    data-testid="referral-whatsapp"
                >
                    <svg class="referral-btn__icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M20.52 3.48A11.86 11.86 0 0 0 12.06 0C5.5 0 .16 5.33.16 11.9c0 2.1.55 4.15 1.59 5.95L0 24l6.31-1.65a11.87 11.87 0 0 0 5.75 1.47h.01c6.56 0 11.9-5.33 11.9-11.9 0-3.18-1.24-6.17-3.45-8.44Zm-8.46 18.33h-.01a9.87 9.87 0 0 1-5.03-1.38l-.36-.21-3.74.98 1-3.65-.24-.37a9.85 9.85 0 0 1-1.51-5.28c0-5.45 4.44-9.89 9.9-9.89 2.64 0 5.13 1.03 7 2.9a9.83 9.83 0 0 1 2.9 7c0 5.45-4.44 9.9-9.91 9.9Zm5.43-7.41c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48 0 1.46 1.07 2.88 1.22 3.08.15.2 2.1 3.21 5.08 4.5.71.31 1.26.49 1.69.63.71.23 1.36.2 1.87.12.57-.09 1.76-.72 2.01-1.41.25-.7.25-1.29.17-1.41-.07-.12-.27-.2-.57-.35Z" />
                    </svg>
                    <span>Share on WhatsApp</span>
                </a>

                <button
                    type="button"
                    class="referral-btn referral-btn--ghost-light"
                    data-referral-copy="{{ $summary['link'] }}"
                    data-testid="referral-copy-link"
                >Copy link</button>

                <button
                    type="button"
                    class="referral-btn referral-btn--ghost-light"
                    data-referral-native-share
                    data-share-title="Join {{ $brandName }}"
                    data-share-text="{{ $summary['share_message'] }}"
                    data-share-url="{{ $summary['link'] }}"
                    data-testid="referral-native-share"
                    aria-label="Share referral link using device share sheet"
                    hidden
                >Share…</button>
            </div>

            {{-- Single-line ellipsis share link --}}
            <div class="referral-link-row">
                <span class="referral-link-row__label">Invite link</span>
                <p
                    class="referral-link"
                    title="{{ $summary['link'] }}"
                    aria-label="Referral link: {{ $summary['link'] }}"
                    data-testid="referral-link"
                >{{ $summary['link'] }}</p>
            </div>

            <span class="referral-sr-only" aria-live="polite" data-referral-live></span>
        </section>

        {{-- How it works: 3 numbered step cards --}}
        <section class="referral-card referral-how" aria-labelledby="referral-how-title" data-testid="referral-how">
            <h2 id="referral-how-title" class="referral-section-title">How it works</h2>
            <ol class="referral-steps-grid">
                <li class="referral-step">
                    <div class="referral-step__head">
                        <span class="referral-step__num" aria-hidden="true">1</span>
                        <span class="referral-step__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="18" cy="5" r="3" />
                                <circle cx="6" cy="12" r="3" />
                                <circle cx="18" cy="19" r="3" />
                                <line x1="8.59" y1="13.51" x2="15.42" y2="17.49" />
                                <line x1="15.41" y1="6.51" x2="8.59" y2="10.49" />
                            </svg>
                        </span>
                    </div>
                    <strong class="referral-step__title">Share</strong>
                    <p class="referral-step__desc">Send your code or link to a friend.</p>
                </li>

                <li class="referral-step">
                    <div class="referral-step__head">
                        <span class="referral-step__num" aria-hidden="true">2</span>
                        <span class="referral-step__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z" />
                                <path d="M3 6h18" />
                                <path d="M16 10a4 4 0 0 1-8 0" />
                            </svg>
                        </span>
                    </div>
                    <strong class="referral-step__title">Friend orders</strong>
                    <p class="referral-step__desc">
                        They place their first order with your code{{ $friendReward > 0 ? ' and get '.$fmt($friendReward) : '' }}.
                    </p>
                </li>

                <li class="referral-step">
                    <div class="referral-step__head">
                        <span class="referral-step__num" aria-hidden="true">3</span>
                        <span class="referral-step__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1" />
                                <path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4" />
                            </svg>
                        </span>
                    </div>
                    <strong class="referral-step__title">You earn</strong>
                    <p class="referral-step__desc">Get {{ $fmt($referrerReward) }} in your wallet after delivery.</p>
                </li>
            </ol>
        </section>
    </div>

    <div class="referral-main-col">
        {{-- 3 compact stat cards in ONE row at every width --}}
        <div class="referral-stats" data-testid="referral-stats">
            <div class="referral-stat">
                <span class="referral-stat__label">Friends joined</span>
                <strong class="referral-stat__value" data-testid="referral-stat-joined">{{ $summary['stats']['joined'] }}</strong>
            </div>
            <div class="referral-stat">
                <span class="referral-stat__label">Rewards earned</span>
                <strong class="referral-stat__value" data-testid="referral-stat-earned">{{ $fmt($summary['stats']['earned_paise']) }}</strong>
            </div>
            <div class="referral-stat">
                <span class="referral-stat__label">Pending</span>
                <strong class="referral-stat__value" data-testid="referral-stat-pending">{{ $summary['stats']['pending'] }}</strong>
            </div>
        </div>

        {{-- Your referrals list --}}
        <section class="referral-card referral-list-card" aria-labelledby="referral-list-title" data-testid="referral-list">
            <div class="referral-list-card__head">
                <h2 id="referral-list-title" class="referral-section-title">Your referrals</h2>
            </div>

            @if ($summary['rows']->isEmpty())
                <div class="referral-empty" data-testid="referral-empty">
                    <svg class="referral-empty__icon" viewBox="0 0 48 48" fill="none" aria-hidden="true">
                        <circle cx="24" cy="24" r="22" fill="currentColor" fill-opacity="0.08" />
                        <path d="M17 21a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm14 2a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7ZM10 35c0-3.87 3.13-7 7-7s7 3.13 7 7M26 35c0-2.76 2.24-5 5-5s5 2.24 5 5" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                    </svg>
                    <p class="referral-empty__title">No friends yet — share your code to get started</p>
                </div>
            @else
                <ul class="referral-list">
                    @foreach ($summary['rows'] as $row)
                        @php
                            $status = $row['status'];
                            $statusLabel = match ($status) {
                                \App\Enums\ReferralStatus::Pending => 'Waiting for first delivery',
                                default => $status->label(),
                            };
                            $isReversed = $status === \App\Enums\ReferralStatus::Reversed;
                            $initial = mb_strtoupper(mb_substr((string) $row['name'], 0, 1)) ?: 'F';
                        @endphp
                        <li class="referral-row" data-testid="referral-row">
                            <div class="referral-row__left">
                                <span class="referral-avatar" aria-hidden="true">{{ $initial }}</span>
                                <div class="referral-row__identity">
                                    <b class="referral-row__name">{{ $row['name'] }}</b>
                                    @if ($row['date'] !== null)
                                        <small class="referral-row__date">{{ $row['date']->timezone('Asia/Kolkata')->format('j M Y') }}</small>
                                    @endif
                                </div>
                            </div>
                            <div class="referral-row__right">
                                <span class="referral-badge referral-badge--{{ $status->value }}">{{ $statusLabel }}</span>
                                <strong class="referral-row__amount {{ $isReversed ? 'referral-row__amount--reversed' : '' }}" data-testid="referral-row-amount">{{ $fmt($row['amount_paise']) }}</strong>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- Collapsible fine print / Terms --}}
        <details class="referral-card referral-terms" data-testid="referral-terms">
            <summary class="referral-terms__summary">
                <span>Terms &amp; details</span>
                <svg class="referral-terms__chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="m6 9 6 6 6-6" />
                </svg>
            </summary>
            <div class="referral-terms__body">
                <ul class="referral-terms__list">
                    <li>Your {{ $fmt($referrerReward) }} reward is credited after your friend's first delivered order.</li>
                    @if ($minFirstOrder > 0)
                        <li data-testid="referral-term-min-order">Friend's first order must be at least {{ $fmt($minFirstOrder) }}.</li>
                    @endif
                    @if ($maxRewards > 0)
                        <li data-testid="referral-term-cap">You can earn up to {{ $maxRewards }} {{ $maxRewards === 1 ? 'referral reward' : 'referral rewards' }} per account.</li>
                    @endif
                    <li>One referral reward per friend on their first order only.</li>
                    <li>Rewards go to your {{ $brandName }} wallet and can be applied at checkout.</li>
                </ul>
                <a class="referral-terms__wallet-link" href="{{ $walletUrl }}" data-testid="referral-view-wallet">
                    <span>View my wallet</span>
                    <svg class="referral-terms__wallet-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M5 12h14" />
                        <path d="m12 5 7 7-7 7" />
                    </svg>
                </a>
            </div>
        </details>
    </div>
</div>
