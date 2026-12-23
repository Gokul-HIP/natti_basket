@props([
    'state',
    'message' => '',
])

@if ($state['state'] === 'entry')
    <div class="referral-box" data-testid="referral-entry">
        <p><b>Have a referral code?</b> <span>Optional</span></p>
        <div class="referral-box__row">
            <input type="text" wire:model="referralCodeInput" wire:keydown.enter.prevent="applyReferralCode" autocomplete="off" autocapitalize="characters" placeholder="NB-REF-XXXXXX" aria-label="Referral code" data-testid="referral-input">
            <button type="button" class="referral-btn" wire:click="applyReferralCode" wire:loading.attr="disabled" wire:target="applyReferralCode" data-testid="referral-apply">Apply</button>
        </div>
        @if ($message !== '')
            <p class="referral-box__error" role="alert" data-testid="referral-error">{{ $message }}</p>
        @endif
    </div>
@elseif ($state['state'] === 'applied')
    <div class="referral-box" data-testid="referral-applied">
        <p><b>Referral applied</b>@if ($state['friend_reward_paise'] > 0) — you'll get {{ \App\Services\ReferralService::formatRupees($state['friend_reward_paise']) }} in your wallet after your first delivery.@endif</p>
    </div>
@endif
