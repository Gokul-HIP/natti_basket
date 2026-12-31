@props([
    'giftPanel' => [],
    'subtotalPaise' => 0,
    'mode' => 'livewire',
])
@php
    $gifts = $giftPanel['gifts'] ?? [];
    $giftCount = count($gifts);
    $isLivewire = $mode === 'livewire';
    $nextThresholdPaise = $giftPanel['next_threshold_paise'] ?? null;
    $maxThresholdPaise = max(1, (int) collect($gifts)->max('threshold_paise'));
    $fillPct = min(100, max(0, ((int) $subtotalPaise / $maxThresholdPaise) * 100));
@endphp
<section class="gift-panel" data-testid="free-gifts-panel">
    <div class="gift-head">
        <div class="gift-head__copy">
            <h2>
                <x-storefront.icon name="gift" class="icon-5" />
                Free Gifts for You
                <span>Spend &amp; Unlock</span>
            </h2>
            <p class="gift-head__lede">Add fresh native veggies to your basket and unlock authentic farm rewards!</p>
        </div>
        <p class="gift-msg{{ $nextThresholdPaise === null && $gifts !== [] ? ' is-complete' : '' }}" data-testid="free-gifts-message">
            <x-storefront.icon name="check" class="icon-3" />
            <span>{{ $giftPanel['message'] ?? '' }}</span>
        </p>
    </div>

    @if ($gifts === [])
        <p class="muted" data-testid="free-gifts-empty">No free gift milestones are configured yet.</p>
    @else
        <div class="gift-track" style="--fill: {{ number_format($fillPct, 2, '.', '') }}%" data-testid="free-gifts-track">
            <div class="gift-track__rail" aria-hidden="true"></div>
            <div class="gift-track__fill" aria-hidden="true"></div>
            <span class="gift-track__start" aria-hidden="true"></span>
            <div class="gift-node__label is-start" style="--pos: 0%">
                <b>₹0</b>
            </div>
            @foreach ($gifts as $index => $gift)
                @php
                    $done = in_array($gift['state'] ?? '', ['unlocked', 'claimed', 'ineligible', 'unavailable'], true) && (bool) ($gift['unlocked'] ?? false);
                    $current = ! $done && $nextThresholdPaise === ($gift['threshold_paise'] ?? null);
                    $isLast = $index === $giftCount - 1;
                    $posPct = min(100, max(0, ((int) ($gift['threshold_paise'] ?? 0) / $maxThresholdPaise) * 100));
                    $remainingRupees = max(0, (int) ceil(((int) ($gift['remaining_paise'] ?? 0)) / 100));
                    $thresholdRupees = (float) ($gift['threshold_rupees'] ?? (((int) ($gift['threshold_paise'] ?? 0)) / 100));
                @endphp
                <span
                    class="gift-node {{ $done ? 'is-done' : ($current ? 'is-current' : 'is-locked') }}"
                    style="--pos: {{ number_format($posPct, 2, '.', '') }}%"
                    aria-hidden="true"
                >
                    @if ($done)
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12" /></svg>
                    @else
                        <x-storefront.icon name="lock" class="icon-3" />
                    @endif
                </span>
                <div
                    class="gift-node__label {{ $isLast ? 'is-end' : '' }}"
                    style="--pos: {{ number_format($posPct, 2, '.', '') }}%"
                >
                    <b>₹{{ number_format($thresholdRupees, 0) }}</b>
                    <span class="gift-node__status {{ $done ? 'is-done' : ($current ? 'is-current' : '') }}">
                        @if ($done)
                            Unlocked
                        @elseif ($current)
                            Add ₹{{ number_format($remainingRupees, 0) }} more
                        @else
                            Locked
                        @endif
                    </span>
                </div>
            @endforeach
        </div>

        <div class="gift-grid">
            @foreach ($gifts as $gift)
                @php
                    $ruleId = (int) ($gift['rule_id'] ?? 0);
                    $state = (string) ($gift['state'] ?? 'locked');
                    $isUnlocked = (bool) ($gift['unlocked'] ?? false);
                    $canClaim = (bool) ($gift['can_claim'] ?? false);
                    $thresholdRupees = (float) ($gift['threshold_rupees'] ?? (((int) ($gift['threshold_paise'] ?? 0)) / 100));
                    $remainingRupees = max(0, (int) ceil(((int) ($gift['remaining_paise'] ?? 0)) / 100));
                    $strikePaise = ! empty($gift['mrp_paise']) ? (int) $gift['mrp_paise'] : (! empty($gift['selling_price_paise']) ? (int) $gift['selling_price_paise'] : 0);
                @endphp
                <article
                    class="gift-card{{ $isUnlocked ? ' is-open' : '' }}"
                    @if ($isLivewire) wire:key="gift-{{ $ruleId }}" @endif
                    data-testid="gift-card-{{ $ruleId }}"
                    data-gift-state="{{ $state }}"
                >
                    <div class="gift-card__media">
                        <img
                            src="{{ $gift['image_url'] ?? '/storefront/assets/images/hero-basket.jpg' }}"
                            alt="{{ $gift['name'] ?? 'Free gift' }}"
                            class="{{ $isUnlocked ? '' : 'is-muted' }}"
                        >
                        @if (! $isUnlocked && $state !== 'unavailable')
                            <div class="gift-card__lock-overlay" aria-hidden="true">
                                <x-storefront.icon name="lock" class="icon-4" />
                                <span>Spend ₹{{ number_format($remainingRupees, 0) }} more</span>
                            </div>
                        @endif
                        <span class="gift-card__badge">
                            @if ($state === 'claimed')
                                Claimed
                            @elseif ($state === 'ineligible')
                                Add ₹{{ number_format(((int) ($gift['remaining_paise'] ?? 0)) / 100, 0) }} more to keep
                            @elseif ($state === 'unlocked')
                                Unlocked
                            @elseif ($state === 'unavailable')
                                Gift Unavailable
                            @else
                                Locked
                            @endif
                        </span>
                    </div>
                    <h3>{{ $gift['name'] ?? 'Free gift' }}</h3>
                    @if (! empty($gift['description']))
                        <p class="muted">{{ $gift['description'] }}</p>
                    @else
                        <p class="muted"></p>
                    @endif
                    <p>
                        @if ($strikePaise > 0)
                            <s class="muted">₹{{ number_format($strikePaise / 100, 0) }}</s>
                        @endif
                        <b class="{{ $isUnlocked ? 'text-primary' : '' }}">
                            @if (in_array($state, ['claimed', 'unlocked', 'ineligible'], true))
                                FREE (₹0)
                            @else
                                FREE at ₹{{ number_format($thresholdRupees, 0) }}
                            @endif
                        </b>
                    </p>
                    @if ($state === 'claimed')
                        <button type="button" disabled data-testid="gift-claimed-{{ $ruleId }}">
                            <x-storefront.icon name="check" class="icon-3" />
                            Added to Basket
                        </button>
                    @elseif ($state === 'ineligible')
                        <button type="button" disabled data-testid="gift-ineligible-{{ $ruleId }}">
                            Restore eligibility
                        </button>
                    @elseif ($canClaim)
                        <button
                            type="button"
                            @if ($isLivewire)
                                wire:click="claimGift({{ $ruleId }})"
                            @else
                                data-m-claim-gift
                                data-rule-id="{{ $ruleId }}"
                            @endif
                            data-testid="gift-claim-{{ $ruleId }}"
                        >
                            Claim Gift
                            <x-storefront.icon name="plus" class="icon-3" />
                        </button>
                    @else
                        <button type="button" disabled>
                            Unlock at ₹{{ number_format($thresholdRupees, 0) }}
                        </button>
                    @endif
                </article>
            @endforeach
        </div>
    @endif
</section>
