@extends('whatsapp-m.layout')

@section('content')
    <div class="wrap" style="padding-block:16px 32px;">
        <a href="{{ mUrl('', $mToken) }}" style="display:inline-flex;align-items:center;gap:6px;margin-bottom:14px;font-weight:600;color:var(--primary,#133a22);text-decoration:none;">
            ← Back to shop
        </a>

        <x-subscription-membership-card
            :subscription="$mySubscription"
            :delivered-count="$deliveredCount"
            :effective-status="$effectiveStatus"
            :next-scheduled-delivery="$nextScheduledDelivery"
            :active-pause="$activePause"
            :upcoming-pauses="$upcomingPauses"
            :extra-days="$extraDays"
            :available="$available"
            :from-price-paise="$fromPricePaise"
            :auto-renew-url="mUrl('api/subscription/auto-renew', $mToken)"
            :vacation-add-url="mUrl('api/subscription/vacations', $mToken)"
            :vacation-cancel-base-url="mUrl('api/subscription/vacations', $mToken)"
            :slot-change-url="mUrl('api/subscription/slot', $mToken)"
            :slot-options="$slotOptions ?? collect()"
            :earliest-vacation-date="$earliestVacationDate"
            :notice-cutoff-label="$noticeCutoffLabel"
            :max-pause-days="$maxPauseDays"
            :is-webview="true"
        />
    </div>
@endsection
