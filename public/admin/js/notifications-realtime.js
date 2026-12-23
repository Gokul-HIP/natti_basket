(() => {
    if (window.__naatiNotificationsRealtimeInit) return;
    window.__naatiNotificationsRealtimeInit = true;

    const playedSoundIds = new Set();
    const playedDesktopIds = new Set();
    let audioUnlocked = false;
    let audioCtx = null;
    /** @type {AudioBuffer | null} */
    let bellBuffer = null;
    /** @type {Promise<AudioBuffer | null> | null} */
    let bellBufferPromise = null;
    const BELL_SOUND_URL = '/admin/sounds/notification-bell.wav';
    let subscribedUserId = null;
    /** @type {null | ReturnType<typeof createBellState>} */
    let activeBell = null;

    function logAudioError(message, error) {
        if (window.console && typeof console.warn === 'function') {
            console.warn('[naati-notifications]', message, error || '');
        }
    }

    function ensureAudioContext() {
        if (!window.AudioContext && !window.webkitAudioContext) {
            return null;
        }
        if (!audioCtx) {
            try {
                const Ctx = window.AudioContext || window.webkitAudioContext;
                audioCtx = new Ctx();
            } catch (error) {
                logAudioError('Failed to create AudioContext', error);
                return null;
            }
        }
        return audioCtx;
    }

    async function unlockAudio() {
        const ctx = ensureAudioContext();
        if (!ctx) {
            return false;
        }

        try {
            if (ctx.state === 'suspended') {
                await ctx.resume();
            }

            // Silent buffer primes autoplay policies on Chromium-based browsers.
            const buffer = ctx.createBuffer(1, 1, ctx.sampleRate || 44100);
            const source = ctx.createBufferSource();
            source.buffer = buffer;
            source.connect(ctx.destination);
            source.start(0);

            audioUnlocked = ctx.state === 'running';
            if (audioUnlocked) {
                // Prefetch so the first live alert is not delayed by fetch/decode.
                loadBellBuffer();
            }
            return audioUnlocked;
        } catch (error) {
            logAudioError('Failed to unlock AudioContext', error);
            return false;
        }
    }

    /**
     * Load the desk-bell WAV once. Prefer a real sampled chime over pure
     * oscillators — those read as a generic electronic beep.
     *
     * @returns {Promise<AudioBuffer | null>}
     */
    function loadBellBuffer() {
        if (bellBuffer) {
            return Promise.resolve(bellBuffer);
        }

        if (bellBufferPromise) {
            return bellBufferPromise;
        }

        const ctx = ensureAudioContext();
        if (!ctx || typeof window.fetch !== 'function') {
            return Promise.resolve(null);
        }

        bellBufferPromise = window
            .fetch(BELL_SOUND_URL, { credentials: 'same-origin', cache: 'force-cache' })
            .then((response) => {
                if (!response.ok) {
                    throw new Error(`Bell sound HTTP ${response.status}`);
                }
                return response.arrayBuffer();
            })
            .then((data) => ctx.decodeAudioData(data.slice(0)))
            .then((buffer) => {
                bellBuffer = buffer;
                return buffer;
            })
            .catch((error) => {
                logAudioError('Failed to load notification bell sample', error);
                bellBufferPromise = null;
                return null;
            });

        return bellBufferPromise;
    }

    /**
     * Fallback soft metallic bell if the WAV cannot be loaded.
     * Uses inharmonic partials + exponential decay (not a flat sine beep).
     */
    function playSynthesizedBellFallback(ctx) {
        const now = ctx.currentTime;
        const strikes = [
            { fund: 784.0, at: 0, peak: 0.18 },
            { fund: 1046.5, at: 0.18, peak: 0.14 },
        ];
        const partials = [
            [1.0, 1.0, 0.7],
            [2.0, 0.48, 0.48],
            [2.76, 0.36, 0.4],
            [3.71, 0.22, 0.3],
            [4.07, 0.16, 0.26],
            [5.45, 0.1, 0.2],
        ];

        for (const strike of strikes) {
            for (const [ratio, amp, decay] of partials) {
                const oscillator = ctx.createOscillator();
                const gain = ctx.createGain();
                const startAt = now + strike.at;
                const duration = 0.35 + decay;
                const peak = Math.max(strike.peak * amp, 0.0001);

                oscillator.type = 'sine';
                oscillator.frequency.setValueAtTime(strike.fund * ratio, startAt);
                gain.gain.setValueAtTime(0.0001, startAt);
                gain.gain.exponentialRampToValueAtTime(peak, startAt + 0.008);
                gain.gain.exponentialRampToValueAtTime(0.0001, startAt + duration);
                oscillator.connect(gain);
                gain.connect(ctx.destination);
                oscillator.start(startAt);
                oscillator.stop(startAt + duration + 0.05);
            }
        }
    }

    async function playNotificationSound() {
        try {
            if (!audioUnlocked) {
                const unlocked = await unlockAudio();
                if (!unlocked) {
                    return false;
                }
            }

            const ctx = ensureAudioContext();
            if (!ctx) {
                return false;
            }

            if (ctx.state === 'suspended') {
                await ctx.resume();
            }

            if (ctx.state !== 'running') {
                logAudioError('AudioContext is not running', ctx.state);
                return false;
            }

            const buffer = await loadBellBuffer();
            if (buffer) {
                const source = ctx.createBufferSource();
                const gain = ctx.createGain();
                source.buffer = buffer;
                gain.gain.setValueAtTime(0.85, ctx.currentTime);
                source.connect(gain);
                gain.connect(ctx.destination);
                source.start(0);
                return true;
            }

            playSynthesizedBellFallback(ctx);
            return true;
        } catch (error) {
            logAudioError('Failed to play notification sound', error);
            return false;
        }
    }

    function browserNotificationSupport() {
        return typeof window.Notification === 'function';
    }

    function currentBrowserPermission() {
        if (!browserNotificationSupport()) {
            return 'unsupported';
        }
        return window.Notification.permission || 'default';
    }

    /**
     * Must be invoked synchronously from a user gesture (click).
     * Do not await anything before calling Notification.requestPermission().
     *
     * @returns {Promise<string>}
     */
    function requestBrowserPermissionFromGesture() {
        if (!browserNotificationSupport()) {
            return Promise.resolve('unsupported');
        }

        const current = currentBrowserPermission();
        if (current === 'denied' || current === 'granted') {
            return Promise.resolve(current);
        }

        try {
            // Call immediately so Chrome keeps user-activation for the native prompt.
            const result = window.Notification.requestPermission();
            return Promise.resolve(result).then((permission) => permission || currentBrowserPermission());
        } catch (error) {
            logAudioError('Failed to request notification permission', error);
            return Promise.resolve(currentBrowserPermission());
        }
    }

    function showDesktopNotification(payload) {
        const id = String(payload.id || '');
        if (!id || playedDesktopIds.has(id)) {
            return false;
        }

        if (!browserNotificationSupport() || currentBrowserPermission() !== 'granted') {
            return false;
        }

        // Prefer background/unfocused tabs; still allow when focused if UX needs awareness.
        const pageIsBackground = document.hidden || !document.hasFocus();
        if (!pageIsBackground) {
            return false;
        }

        playedDesktopIds.add(id);

        try {
            const title = String(payload.title || 'Operational Alert');
            const body = String(payload.message || '').slice(0, 160);
            const actionUrl = typeof payload.action_url === 'string' ? payload.action_url : null;
            const notification = new window.Notification(title, {
                body,
                tag: `naati-admin-notification-${id}`,
                renotify: false,
                requireInteraction: false,
            });

            notification.onclick = () => {
                try {
                    window.focus();
                    if (actionUrl) {
                        window.location.assign(actionUrl);
                    }
                } catch (error) {
                    logAudioError('Failed to open desktop notification target', error);
                }
                notification.close();
            };

            return true;
        } catch (error) {
            logAudioError('Failed to show desktop notification', error);
            return false;
        }
    }

    document.addEventListener(
        'pointerdown',
        () => {
            unlockAudio();
        },
        { once: true, capture: true },
    );

    function handlePushed(payload) {
        const id = String(payload.id || '');
        if (!id) {
            return;
        }

        const bell = activeBell;
        const knownIds = bell?.knownIds ?? new Set();
        const isNew = !knownIds.has(id);
        knownIds.add(id);

        if (bell) {
            bell.knownIds = knownIds;
            if (isNew) {
                if (typeof bell.unreadOverride !== 'number') {
                    bell.unreadOverride = Number(bell.initialUnread || 0);
                }
                bell.unreadOverride += 1;
            }
        }

        if (isNew && !playedSoundIds.has(id)) {
            playedSoundIds.add(id);
            if (bell?.soundEnabled) {
                playNotificationSound();
            }
            showDesktopNotification(payload);
            window.dispatchEvent(new CustomEvent('naati-admin-bell-toast', { detail: payload }));
        }

        if (window.Livewire) {
            window.Livewire.dispatch('admin-notification-received', { id });
            window.Livewire.dispatch('admin-notifications-updated');
        }
    }

    function ensureSubscription(userId) {
        if (!window.Echo || !userId) {
            return false;
        }

        if (subscribedUserId === userId) {
            return true;
        }

        subscribedUserId = userId;
        window.Echo.private(`App.Models.User.${userId}`).listen('.AdminNotificationPushed', (payload) => {
            handlePushed(payload);
        });

        return true;
    }

    function waitForEcho(userId, attemptsLeft = 80) {
        if (ensureSubscription(userId)) {
            return;
        }

        if (attemptsLeft <= 0) {
            return;
        }

        window.setTimeout(() => waitForEcho(userId, attemptsLeft - 1), 50);
    }

    window.addEventListener('naati-echo-ready', () => {
        if (activeBell?.userId) {
            ensureSubscription(activeBell.userId);
        }
        bindEchoStateChange();
        schedulePoll();
    });

    // Safety-net polling. Alerts arrive instantly over Reverb/Echo, so the bell only re-checks every
    // pollSeconds while Echo is connected and every fallbackPollSeconds while it is not. Nothing is
    // polled while the tab is hidden; one refresh runs when it becomes visible again.
    let pollTimer = null;
    let pollBell = null;
    let echoStateBound = false;

    function echoConnected() {
        const state = window.Echo?.connector?.pusher?.connection?.state;
        return state === 'connected';
    }

    function currentPollMs() {
        const config = pollBell?.pollConfig || {};
        const seconds = echoConnected() ? config.pollSeconds : config.fallbackPollSeconds;
        return Math.max(5, Number(seconds) || 15) * 1000;
    }

    function refreshBellNow() {
        const bell = pollBell;
        if (!bell || (bell.$el && !bell.$el.isConnected)) {
            return;
        }
        if (bell.$wire && typeof bell.$wire.refreshBell === 'function') {
            bell.$wire.refreshBell();
        } else if (window.Livewire) {
            window.Livewire.dispatch('admin-notifications-updated');
        }
    }

    function schedulePoll() {
        window.clearTimeout(pollTimer);
        pollTimer = null;
        if (!pollBell || document.visibilityState === 'hidden') {
            return;
        }
        pollTimer = window.setTimeout(() => {
            refreshBellNow();
            schedulePoll();
        }, currentPollMs());
    }

    function bindEchoStateChange() {
        const connection = window.Echo?.connector?.pusher?.connection;
        if (echoStateBound || !connection || typeof connection.bind !== 'function') {
            return;
        }
        echoStateBound = true;
        connection.bind('state_change', schedulePoll);
    }

    function startPolling(bell) {
        pollBell = bell;
        bindEchoStateChange();
        schedulePoll();
    }

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            refreshBellNow();
        }
        schedulePoll();
    });

    function createBellState(config) {
        return {
            userId: config.userId,
            soundEnabled: !!config.soundEnabled,
            knownIds: new Set((config.knownIds || []).map(String)),
            initialUnread: Number(config.initialUnread || 0),
            pollConfig: {
                pollSeconds: Number(config.pollSeconds || 45),
                fallbackPollSeconds: Number(config.fallbackPollSeconds || 15),
            },
            unreadOverride: null,
            browserPermission: currentBrowserPermission(),
            browserBusy: false,
            boot() {
                if (this.__booted) {
                    return;
                }
                this.__booted = true;
                (config.knownIds || []).forEach((id) => {
                    playedSoundIds.add(String(id));
                    playedDesktopIds.add(String(id));
                });
                activeBell = this;
                this.browserPermission = currentBrowserPermission();
                waitForEcho(this.userId);
                startPolling(this);
                window.addEventListener('admin-notifications-sound-updated', (event) => {
                    this.soundEnabled = !!(event.detail && event.detail.enabled);
                });
            },
            enableBrowserNotifications() {
                // Keep this synchronous until requestPermission() is invoked.
                // Awaiting unlockAudio() first drops Chrome's user-activation and
                // prevents the native permission prompt from appearing.
                if (this.browserBusy) {
                    return;
                }

                const current = currentBrowserPermission();
                this.browserPermission = current;

                if (current === 'granted' || current === 'denied' || current === 'unsupported') {
                    return;
                }

                this.browserBusy = true;
                requestBrowserPermissionFromGesture()
                    .then((permission) => {
                        this.browserPermission = permission;
                    })
                    .catch((error) => {
                        logAudioError('Browser permission request failed', error);
                        this.browserPermission = currentBrowserPermission();
                    })
                    .finally(() => {
                        this.browserBusy = false;
                        // Unlock audio after the permission call — never before.
                        unlockAudio();
                    });
            },
            async previewSound() {
                await unlockAudio();
                return playNotificationSound();
            },
            onPushed(payload) {
                handlePushed(payload);
            },
        };
    }

    window.naatiNotificationRealtime = function naatiNotificationRealtime(config) {
        return createBellState(config);
    };

    // Manual browser-verification helpers (no side effects unless called).
    window.__naatiUnlockNotificationAudio = unlockAudio;
    window.__naatiPlayNotificationSound = playNotificationSound;
    window.__naatiBrowserNotificationPermission = currentBrowserPermission;
    window.__naatiAdminPushNotification = handlePushed;
})();
