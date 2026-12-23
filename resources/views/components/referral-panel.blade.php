@props([
    'summary',
])

<section class="referral-card" aria-labelledby="referral-code-title" data-testid="referral-card">
    <h2 id="referral-code-title" class="eyebrow">Your referral code</h2>

    <div class="referral-code">
        <span class="referral-code__value" data-testid="referral-code">{{ $summary['code'] }}</span>
        <button type="button" class="referral-btn" data-referral-copy="{{ $summary['code'] }}" data-testid="referral-copy-code">Copy code</button>
    </div>

    <p class="referral-link" data-testid="referral-link">{{ $summary['link'] }}</p>

    <div class="referral-actions">
        <button type="button" class="referral-btn" data-referral-copy="{{ $summary['link'] }}" data-testid="referral-copy-link">Copy link</button>
        <a class="referral-btn referral-btn--primary" href="{{ $summary['whatsapp_url'] }}" target="_blank" rel="noopener" data-testid="referral-whatsapp">Share on WhatsApp</a>
    </div>
</section>
