(() => {
    if (window.__naatiNotificationBellInit) return;
    window.__naatiNotificationBellInit = true;

    const STORAGE_PREFIX = 'naati.admin.bell_toast_enabled.';
    const TOAST_DURATION_MS = 5000;
    const LEAVE_HIDE_MS = 1800;

    function storageKey(userId) {
        return `${STORAGE_PREFIX}${userId}`;
    }

    function readBellToastEnabled(userId) {
        if (!userId || typeof window.localStorage === 'undefined') {
            return true;
        }
        try {
            const raw = window.localStorage.getItem(storageKey(userId));
            return raw === null ? true : raw !== '0';
        } catch {
            return true;
        }
    }

    function writeBellToastEnabled(userId, enabled) {
        if (!userId || typeof window.localStorage === 'undefined') {
            return;
        }
        try {
            window.localStorage.setItem(storageKey(userId), enabled ? '1' : '0');
        } catch {
            // Ignore storage quota / privacy mode errors.
        }
        window.dispatchEvent(new CustomEvent('naati-admin-bell-toast-setting-changed', {
            detail: { userId: Number(userId), enabled: !!enabled },
        }));
    }

    function classifyType(type) {
        const value = String(type || '').toLowerCase();
        if (value.includes('payment')) return 'payment';
        if (value.includes('refund') || value.includes('low_stock') || value.includes('stock')) return 'amber';
        if (value.includes('delivery')) return 'delivery';
        if (value.includes('order')) return 'order';
        return 'neutral';
    }

    function prefersReducedMotion() {
        return typeof window.matchMedia === 'function'
            && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    }

    window.naatiNotificationBellUI = function naatiNotificationBellUI(config) {
        return {
            userId: Number(config.userId || 0),
            open: false,
            ringing: false,
            badgePopping: false,
            highlightedId: null,
            highlightTimer: null,
            __bellUiInitialized: false,

            initBellUI() {
                if (this.__bellUiInitialized) {
                    return;
                }
                this.__bellUiInitialized = true;

                window.addEventListener('naati-admin-bell-toast', (event) => {
                    this.onIncomingNotification(event.detail || {});
                });

                window.addEventListener('naati-admin-open-dropdown', () => {
                    this.openDropdown();
                });
            },

            toggleDropdown() {
                if (this.open) {
                    this.closeDropdown(true);
                } else {
                    this.openDropdown();
                }
            },

            openDropdown() {
                this.open = true;
                window.dispatchEvent(new CustomEvent('naati-admin-dropdown-toggled', { detail: { open: true } }));
            },

            closeDropdown(restoreFocus = false) {
                if (!this.open) {
                    return;
                }
                this.open = false;
                window.dispatchEvent(new CustomEvent('naati-admin-dropdown-toggled', { detail: { open: false } }));
                if (restoreFocus) {
                    this.$nextTick(() => {
                        this.$refs.bellButton?.focus();
                    });
                }
            },

            onEscape() {
                if (this.open) {
                    this.closeDropdown(true);
                } else {
                    window.dispatchEvent(new CustomEvent('naati-admin-dismiss-toast'));
                }
            },

            triggerBellAnimation() {
                if (prefersReducedMotion()) {
                    return;
                }
                this.ringing = false;
                this.badgePopping = false;
                requestAnimationFrame(() => {
                    this.ringing = true;
                    this.badgePopping = true;
                    window.setTimeout(() => {
                        this.ringing = false;
                        this.badgePopping = false;
                    }, 700);
                });
            },

            onIncomingNotification(payload) {
                this.triggerBellAnimation();

                const id = String(payload.id || '');
                if (this.open && id) {
                    this.highlightedId = id;
                    if (this.highlightTimer) {
                        window.clearTimeout(this.highlightTimer);
                    }
                    this.highlightTimer = window.setTimeout(() => {
                        this.highlightedId = null;
                    }, 2400);
                }
            },
        };
    };

    window.naatiNotificationBellToast = function naatiNotificationBellToast(config) {
        return {
            userId: Number(config.userId || 0),
            dropdownOpen: false,
            toastEnabled: readBellToastEnabled(config.userId),
            toast: null,
            toastTimer: null,
            toastRemainingMs: TOAST_DURATION_MS,
            toastStartedAt: 0,
            toastHovered: false,
            toastProgressPct: 100,

            __toastInitialized: false,

            initToast() {
                if (this.__toastInitialized) {
                    return;
                }
                this.__toastInitialized = true;
                this.toastEnabled = readBellToastEnabled(this.userId);

                window.addEventListener('naati-admin-dropdown-toggled', (event) => {
                    this.dropdownOpen = !!(event.detail && event.detail.open);
                    if (this.dropdownOpen) {
                        this.dismissToast();
                    }
                });

                window.addEventListener('naati-admin-dismiss-toast', () => {
                    this.dismissToast();
                });

                window.addEventListener('naati-admin-bell-toast', (event) => {
                    if (this.dropdownOpen || !this.toastEnabled) {
                        return;
                    }
                    this.showToast(event.detail || {});
                });

                window.addEventListener('naati-admin-bell-toast-setting-changed', (event) => {
                    const detail = event.detail || {};
                    if (!detail.userId || Number(detail.userId) === this.userId) {
                        this.toastEnabled = !!detail.enabled;
                        if (!this.toastEnabled) {
                            this.dismissToast();
                        }
                    }
                });
            },

            showToast(payload) {
                this.clearToastTimer();
                const tone = classifyType(payload.type);
                this.toast = {
                    id: String(payload.id || ''),
                    title: String(payload.title || 'New Notification'),
                    message: String(payload.message || ''),
                    actionUrl: typeof payload.action_url === 'string' && payload.action_url !== ''
                        ? payload.action_url
                        : '/admin/notifications',
                    tone,
                };
                this.toastHovered = false;
                this.toastRemainingMs = TOAST_DURATION_MS;
                this.toastProgressPct = 100;

                this.$nextTick(() => {
                    this.startToastTimer(TOAST_DURATION_MS);
                });
            },

            startToastTimer(durationMs) {
                this.clearToastTimer();
                this.toastRemainingMs = durationMs;
                this.toastStartedAt = Date.now();
                requestAnimationFrame(() => {
                    this.toastProgressPct = 0;
                });
                this.toastTimer = window.setTimeout(() => {
                    this.dismissToast();
                }, durationMs);
            },

            pauseToast() {
                if (!this.toast || this.toastHovered) {
                    return;
                }
                this.toastHovered = true;
                const elapsed = Date.now() - this.toastStartedAt;
                this.toastRemainingMs = Math.max(0, this.toastRemainingMs - elapsed);
                this.toastProgressPct = (this.toastRemainingMs / TOAST_DURATION_MS) * 100;
                this.clearToastTimer();
            },

            resumeToast() {
                if (!this.toast || !this.toastHovered) {
                    return;
                }
                this.toastHovered = false;
                this.startToastTimer(LEAVE_HIDE_MS);
            },

            clearToastTimer() {
                if (this.toastTimer) {
                    window.clearTimeout(this.toastTimer);
                    this.toastTimer = null;
                }
            },

            dismissToast() {
                this.clearToastTimer();
                this.toast = null;
                this.toastHovered = false;
            },

            clickToast() {
                this.dismissToast();
                window.dispatchEvent(new CustomEvent('naati-admin-open-dropdown'));
            },
        };
    };

    window.naatiAdminBellSetting = {
        read: readBellToastEnabled,
        write: writeBellToastEnabled,
    };
})();
