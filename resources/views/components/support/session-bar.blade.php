@props([
    'session',
    'canExtend' => false,
])

@php
    $state = $session['state'];
    $labels = [
        'active' => 'Chat session active',
        'expiring' => 'Session expiring soon',
        'expired' => 'Session expired',
        'ended' => 'Session ended',
    ];
    $running = in_array($state, ['active', 'expiring'], true);
    $remaining = (int) $session['remaining_seconds'];
    $initialClock = $remaining >= 3600
        ? sprintf('%d:%02d:%02d', intdiv($remaining, 3600), intdiv($remaining % 3600, 60), $remaining % 60)
        : sprintf('%02d:%02d', intdiv($remaining, 60), $remaining % 60);
@endphp

@if ($state !== 'none')
    <div
        class="nb-chat-session nb-chat-session--{{ $state }}"
        data-support-session
        data-session-state="{{ $state }}"
        data-expires-at="{{ $session['expires_at_ms'] }}"
        data-server-now="{{ $session['server_now_ms'] }}"
        data-expiring-seconds="{{ $session['expiring_seconds'] }}"
        role="status"
        aria-live="polite"
        data-testid="support-session-bar"
    >
        <span class="nb-chat-session__dot" aria-hidden="true"></span>
        <span class="nb-chat-session__label" data-session-label>{{ $labels[$state] ?? '' }}</span>

        @if ($state !== 'ended')
            <span class="nb-chat-session__time" data-session-countdown @if (! $running) hidden @endif>{{ $initialClock }}</span>
        @endif

        @if ($canExtend && $session['extension_count'] > 0 && $session['last_extended_by'])
            <span class="nb-chat-session__meta" data-testid="support-session-extended-by">
                Extended {{ $session['extension_count'] }}× · last by {{ $session['last_extended_by'] }}
            </span>
        @endif

        @if ($state === 'expired' && ! $canExtend)
            <span class="nb-chat-session__meta" data-testid="support-session-expired-note">
                @if ($session['customer_reply_reopens'])
                    Send a message to reopen this conversation.
                @else
                    Our team can reopen this conversation.
                @endif
            </span>
        @endif

        @if ($canExtend && $state !== 'ended')
            <button
                type="button"
                class="nb-chat-session__extend"
                wire:click="extendSession"
                wire:loading.attr="disabled"
                wire:target="extendSession"
                data-testid="support-session-extend"
            >
                <span wire:loading.remove wire:target="extendSession">Extend session (+{{ $session['extension_minutes'] }} min)</span>
                <span wire:loading wire:target="extendSession">Extending…</span>
            </button>
        @endif
    </div>
@endif
