/**
 * Support chat realtime (Reverb) + session countdown.
 *
 * Shared by the storefront (full page loads) and the admin (wire:navigate).
 *
 * Contract:
 *  - A page opts in with an element carrying data-support-realtime-channels="channel.a channel.b"
 *    inside the Livewire component that should refresh.
 *  - Broadcasts are only pointers (ids). On a pointer we call $wire.receiveRealtime() on that
 *    component, which re-renders from the database through the component's own authorisation.
 *    Nothing is ever appended from the websocket payload, so a message cannot be duplicated.
 *  - Subscriptions are owned by this module only (never by Livewire's echo listeners, which are
 *    re-registered on every response). One Map entry per channel; subscribing twice is impossible.
 *  - Lifecycle: reconcile() runs on load, livewire:navigated and pageshow, so Back/Forward,
 *    wire:navigate and bfcache restores all converge on "subscribed to exactly the channels
 *    the current DOM asks for". The socket is released on pagehide so bfcache stays eligible.
 */
(() => {
    if (window.__nbSupportRealtimeInit) {
        return;
    }
    window.__nbSupportRealtimeInit = true;

    const MESSAGE_EVENT = '.SupportMessagePosted';
    const SESSION_EVENT = '.SupportChatSessionChanged';
    const REFRESH_DEBOUNCE_MS = 120;

    /** @type {Map<string, {channel: any, message: Function, session: Function}>} */
    const subscriptions = new Map();
    let retryTimer = null;
    let retryCount = 0;
    let refreshTimer = null;
    let refreshAttempts = 0;
    let connectionBound = false;
    let hasConnectedBefore = false;

    function marker() {
        return document.querySelector('[data-support-realtime-channels]');
    }

    function livewireRootFor(el) {
        return el ? el.closest('[wire\\:id]') : null;
    }

    /**
     * Livewire.find() returns the component's $wire proxy itself (actions are called directly on it,
     * e.g. component.receiveRealtime()); there is no nested .$wire property.
     */
    function componentFor(el) {
        const root = livewireRootFor(el);
        if (!root || !window.Livewire || typeof window.Livewire.find !== 'function') {
            return null;
        }
        return window.Livewire.find(root.getAttribute('wire:id')) || null;
    }

    function desiredChannels() {
        const el = marker();
        if (!el) {
            return [];
        }
        return (el.getAttribute('data-support-realtime-channels') || '')
            .split(/\s+/)
            .filter(Boolean);
    }

    function scheduleRefresh() {
        if (refreshTimer) {
            return;
        }
        refreshTimer = window.setTimeout(() => {
            refreshTimer = null;
            const component = componentFor(marker());
            if (component && typeof component.receiveRealtime === 'function') {
                refreshAttempts = 0;
                component.receiveRealtime();
                return;
            }
            // Livewire not ready yet (very early event): retry a few times.
            if (marker() && refreshAttempts < 10) {
                refreshAttempts += 1;
                scheduleRefresh();
            }
        }, refreshAttempts > 0 ? 500 : REFRESH_DEBOUNCE_MS);
    }

    function onMessage(payload) {
        const messageId = Number(payload && payload.message_id);
        if (messageId && document.querySelector(`[data-message-id="${messageId}"]`)) {
            return;
        }
        scheduleRefresh();
    }

    function onSession() {
        scheduleRefresh();
    }

    function subscribe(name) {
        const channel = window.Echo.private(name);
        channel.listen(MESSAGE_EVENT, onMessage).listen(SESSION_EVENT, onSession);
        subscriptions.set(name, { channel, message: onMessage, session: onSession });
    }

    function unsubscribe(name) {
        const entry = subscriptions.get(name);
        subscriptions.delete(name);
        if (!entry) {
            return;
        }
        try {
            entry.channel.stopListening(MESSAGE_EVENT, entry.message);
            entry.channel.stopListening(SESSION_EVENT, entry.session);
            if (window.Echo && typeof window.Echo.leave === 'function') {
                window.Echo.leave(name);
            }
        } catch (error) {
            if (window.console) {
                console.warn('[support-realtime] unsubscribe failed', error);
            }
        }
    }

    function bindConnectionState() {
        if (connectionBound) {
            return;
        }
        const pusher = window.Echo && window.Echo.connector ? window.Echo.connector.pusher : null;
        if (!pusher || !pusher.connection) {
            return;
        }
        connectionBound = true;
        pusher.connection.bind('state_change', (states) => {
            if (states.current === 'connected') {
                // After a drop/restore, catch up on anything broadcast while we were away.
                if (hasConnectedBefore && marker()) {
                    scheduleRefresh();
                }
                hasConnectedBefore = true;
            }
        });
        if (pusher.connection.state === 'connected') {
            hasConnectedBefore = true;
        }
    }

    function scheduleRetry() {
        if (retryTimer || retryCount >= 80) {
            return;
        }
        retryCount += 1;
        retryTimer = window.setTimeout(() => {
            retryTimer = null;
            reconcile();
        }, 100);
    }

    function reconcile() {
        const wanted = new Set(desiredChannels());

        Array.from(subscriptions.keys()).forEach((name) => {
            if (!wanted.has(name)) {
                unsubscribe(name);
            }
        });

        if (wanted.size === 0) {
            return;
        }

        if (!window.Echo) {
            scheduleRetry();
            return;
        }

        retryCount = 0;
        bindConnectionState();
        wanted.forEach((name) => {
            if (!subscriptions.has(name)) {
                subscribe(name);
            }
        });
    }

    // ---------------------------------------------------------------- session countdown

    /** @type {WeakMap<Element, {serverNow: number, clientAt: number, requestedFor: string, requestedAt: number}>} */
    const clocks = new WeakMap();

    function formatClock(totalSeconds) {
        const s = Math.max(0, Math.floor(totalSeconds));
        const hours = Math.floor(s / 3600);
        const minutes = Math.floor((s % 3600) / 60);
        const seconds = s % 60;
        const pad = (n) => String(n).padStart(2, '0');
        return hours > 0 ? `${hours}:${pad(minutes)}:${pad(seconds)}` : `${pad(minutes)}:${pad(seconds)}`;
    }

    function applyVisualState(el, state) {
        el.dataset.sessionState = state;
        ['active', 'expiring', 'expired', 'ended'].forEach((name) => {
            el.classList.toggle(`nb-chat-session--${name}`, name === state);
        });
        const label = el.querySelector('[data-session-label]');
        if (label) {
            label.textContent = {
                active: 'Chat session active',
                expiring: 'Session expiring soon',
                expired: 'Session expired',
                ended: 'Session ended',
            }[state] || label.textContent;
        }
    }

    function tickSession(el) {
        const state = el.dataset.sessionState;
        if (state !== 'active' && state !== 'expiring') {
            return;
        }

        const expiresAt = Number(el.dataset.expiresAt);
        const serverNow = Number(el.dataset.serverNow);
        if (!expiresAt || !serverNow) {
            return;
        }

        let clock = clocks.get(el);
        if (!clock || clock.serverNow !== serverNow) {
            clock = { serverNow, clientAt: Date.now(), requestedFor: '', requestedAt: 0 };
            clocks.set(el, clock);
        }

        // Display only: the server clock stays authoritative for every decision.
        const estimatedServerNow = clock.serverNow + (Date.now() - clock.clientAt);
        const remainingSeconds = Math.ceil((expiresAt - estimatedServerNow) / 1000);
        const timeEl = el.querySelector('[data-session-countdown]');
        const threshold = Number(el.dataset.expiringSeconds) || 0;

        if (remainingSeconds > 0) {
            if (timeEl) {
                timeEl.hidden = false;
                timeEl.textContent = formatClock(remainingSeconds);
            }
            const next = remainingSeconds <= threshold ? 'expiring' : 'active';
            if (next !== state) {
                applyVisualState(el, next);
            }
            return;
        }

        if (timeEl) {
            timeEl.hidden = true;
        }
        applyVisualState(el, 'expired');

        // Ask the server to confirm and broadcast the expiry (retry if our clock was slightly ahead).
        const key = String(expiresAt);
        if (clock.requestedFor !== key || Date.now() - clock.requestedAt > 3000) {
            clock.requestedFor = key;
            clock.requestedAt = Date.now();
            const root = livewireRootFor(el);
            const component = root && window.Livewire ? window.Livewire.find(root.getAttribute('wire:id')) : null;
            if (component && typeof component.refreshSession === 'function') {
                component.refreshSession();
            }
        }
    }

    function tickAll() {
        document.querySelectorAll('[data-support-session]').forEach(tickSession);
    }

    window.setInterval(tickAll, 1000);

    // ---------------------------------------------------------------- lifecycle

    function connectEcho() {
        const pusher = window.Echo && window.Echo.connector ? window.Echo.connector.pusher : null;
        if (pusher && pusher.connection && pusher.connection.state === 'disconnected') {
            pusher.connect();
        }
    }

    window.addEventListener('pagehide', () => {
        // An open WebSocket makes a page ineligible for the back/forward cache.
        if (window.Echo && typeof window.Echo.disconnect === 'function') {
            try {
                window.Echo.disconnect();
            } catch (error) {
                // ignore: page is going away
            }
        }
    });

    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            connectEcho();
            reconcile();
            tickAll();
            if (marker()) {
                scheduleRefresh();
            }
        }
    });

    document.addEventListener('livewire:navigated', () => {
        reconcile();
        tickAll();
    });
    window.addEventListener('naati-echo-ready', reconcile);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', reconcile);
    } else {
        reconcile();
    }

    window.nbSupportRealtime = { reconcile, subscriptions };
})();
