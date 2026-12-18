(() => {
    if (window.__nbSupportChatInit) {
        return;
    }
    window.__nbSupportChatInit = true;

    const NEAR_BOTTOM_PX = 120;
    const isCoarsePointer = () => typeof window.matchMedia === 'function' && window.matchMedia('(pointer: coarse)').matches;

    // Binding state is kept in JS memory, not in data-* attributes: Livewire's Back/Forward cache
    // restores page HTML (attributes included) but not listeners, so a DOM flag would lie.
    const boundThreads = new WeakSet();
    const boundTextareas = new WeakSet();

    let activeWorkspace = null;
    let savedScrollTop = null;
    let wasNearBottom = true;
    let prevMessageCount = 0;
    let justSentReply = false;
    let hasNewMessages = false;
    let dragDepth = 0;

    function lockBodyScroll(lock) {
        const html = document.documentElement;
        const body = document.body;
        if (!html || !body) return;
        html.classList.toggle('nb-support-chat-locked', !!lock);
        body.classList.toggle('nb-support-chat-locked', !!lock);
    }

    function updateWorkspaceHeight() {
        const ws = document.querySelector('[data-support-chat-workspace]');
        if (!ws) {
            lockBodyScroll(false);
            return;
        }
        lockBodyScroll(true);

        const vv = window.visualViewport;
        const vh = vv ? vv.height : window.innerHeight;
        const offsetTop = vv ? vv.offsetTop : 0;
        const rect = ws.getBoundingClientRect();
        const top = Math.max(0, rect.top - offsetTop);
        const isDesktop = window.innerWidth >= 1024;
        const bottomPad = isDesktop && ws.classList.contains('nb-chat-shell--admin') ? 16 : (isDesktop ? 12 : 0);
        const height = Math.max(300, Math.floor(vh - top - bottomPad));
        ws.style.setProperty('--nb-chat-height', `${height}px`);
    }

    function getThread(ws) {
        return ws ? ws.querySelector('[data-support-thread]') : null;
    }

    function getMessagesCount(thread) {
        return thread ? thread.querySelectorAll('[data-support-message]').length : 0;
    }

    function isNearBottom(thread) {
        if (!thread) return true;
        return thread.scrollHeight - thread.scrollTop - thread.clientHeight <= NEAR_BOTTOM_PX;
    }

    function updateNewMessagesButton(ws) {
        const btn = ws ? ws.querySelector('[data-new-messages-btn]') : null;
        if (!btn) return;
        const thread = getThread(ws);
        if (!thread || isNearBottom(thread)) {
            hasNewMessages = false;
            btn.hidden = true;
            return;
        }
        btn.hidden = !hasNewMessages;
    }

    function scrollThreadToBottom(thread, smooth) {
        if (!thread) return;
        if (smooth) {
            thread.scrollTo({ top: thread.scrollHeight, behavior: 'smooth' });
        } else {
            thread.scrollTop = thread.scrollHeight;
        }
        hasNewMessages = false;
        wasNearBottom = true;
        const ws = thread.closest('[data-support-chat-workspace]');
        updateNewMessagesButton(ws);
    }

    function autoSizeTextarea(ta) {
        if (!ta) return;
        const cs = window.getComputedStyle(ta);
        const lineHeight = parseFloat(cs.lineHeight) || 22;
        const padTop = parseFloat(cs.paddingTop) || 0;
        const padBottom = parseFloat(cs.paddingBottom) || 0;
        const maxHeight = Math.round(lineHeight * 5 + padTop + padBottom);
        ta.style.height = 'auto';
        const next = Math.min(ta.scrollHeight, maxHeight);
        ta.style.height = `${Math.max(next, Math.round(lineHeight + padTop + padBottom))}px`;
        ta.style.overflowY = ta.scrollHeight > maxHeight ? 'auto' : 'hidden';
    }

    function syncSubmitButton(form) {
        if (!form) return;
        const ta = form.querySelector('[data-chat-textarea]');
        const uploader = form.querySelector('[data-support-uploader]');
        const submit = form.querySelector('[data-support-submit]');
        if (!submit) return;

        const hasText = ta ? ta.value.trim().length > 0 : false;
        const stats = uploader && window.nbSupportUploader ? window.nbSupportUploader.getStats(uploader) : { readyCount: 0, uploading: 0 };
        const busy = stats.uploading > 0 || form.dataset.submitting === '1';
        const sessionBlocked = form.dataset.sessionBlocked === '1';
        const disabled = busy || sessionBlocked || (!hasText && stats.readyCount === 0);
        submit.disabled = disabled;
    }

    function setDropOverlay(ws, visible) {
        const overlay = ws ? ws.querySelector('[data-chat-drop-overlay]') : null;
        if (overlay) {
            overlay.hidden = !visible;
        }
    }

    function openSheet(name) {
        const sheet = document.querySelector(`[data-support-sheet="${CSS.escape(name)}"]`);
        if (!sheet) return;
        sheet.hidden = false;
        sheet.setAttribute('aria-hidden', 'false');
    }

    function closeSheets() {
        document.querySelectorAll('[data-support-sheet]').forEach((sheet) => {
            sheet.hidden = true;
            sheet.setAttribute('aria-hidden', 'true');
        });
    }

    function bindWorkspace(ws) {
        if (!ws) return;
        activeWorkspace = ws;
        updateWorkspaceHeight();

        const thread = getThread(ws);
        if (thread && !boundThreads.has(thread)) {
            boundThreads.add(thread);
            prevMessageCount = getMessagesCount(thread);
            requestAnimationFrame(() => {
                scrollThreadToBottom(thread, false);
            });
            thread.addEventListener('scroll', () => {
                wasNearBottom = isNearBottom(thread);
                if (wasNearBottom) {
                    hasNewMessages = false;
                }
                updateNewMessagesButton(ws);
            }, { passive: true });
        }

        const form = ws.querySelector('[data-chat-composer]');
        const ta = ws.querySelector('[data-chat-textarea]');
        if (ta) {
            autoSizeTextarea(ta);
            if (!boundTextareas.has(ta)) {
                boundTextareas.add(ta);
                ta.addEventListener('input', () => {
                    autoSizeTextarea(ta);
                    syncSubmitButton(form);
                });
            }
        }
        syncSubmitButton(form);
    }

    function scan() {
        const ws = document.querySelector('[data-support-chat-workspace]');
        if (!ws) {
            activeWorkspace = null;
            lockBodyScroll(false);
            return;
        }
        bindWorkspace(ws);
    }

    // Delegated document listeners (bound once, navigation-safe)
    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        if (!target) return;

        const attachBtn = target.closest('[data-attach-trigger]');
        if (attachBtn) {
            const form = attachBtn.closest('[data-chat-composer]');
            const input = form?.querySelector('[data-support-uploader] [data-file-input]');
            if (input) {
                event.preventDefault();
                input.click();
            }
            return;
        }

        const newMsgBtn = target.closest('[data-new-messages-btn]');
        if (newMsgBtn) {
            const ws = newMsgBtn.closest('[data-support-chat-workspace]');
            const thread = getThread(ws);
            scrollThreadToBottom(thread, true);
            return;
        }

        const openBtn = target.closest('[data-sheet-open]');
        if (openBtn) {
            event.preventDefault();
            openSheet(openBtn.getAttribute('data-sheet-open') || '');
            return;
        }

        const closeBtn = target.closest('[data-sheet-close]');
        if (closeBtn) {
            event.preventDefault();
            closeSheets();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeSheets();
            return;
        }

        const ta = event.target instanceof HTMLTextAreaElement && event.target.matches('[data-chat-textarea]')
            ? event.target
            : null;
        if (!ta) return;

        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing && !isCoarsePointer()) {
            const form = ta.closest('[data-chat-composer]');
            const submit = form?.querySelector('[data-support-submit]');
            if (form && submit && !submit.disabled) {
                event.preventDefault();
                justSentReply = true;
                form.requestSubmit();
            }
        }
    });

    document.addEventListener('submit', (event) => {
        const form = event.target instanceof HTMLFormElement && event.target.matches('[data-chat-composer]')
            ? event.target
            : null;
        if (!form) return;
        justSentReply = true;
        form.dataset.submitting = '1';
        syncSubmitButton(form);
    });

    document.addEventListener('paste', (event) => {
        const ta = event.target instanceof HTMLTextAreaElement && event.target.matches('[data-chat-textarea]')
            ? event.target
            : null;
        if (!ta) return;
        const files = event.clipboardData?.files;
        if (!files || files.length === 0) return;

        const form = ta.closest('[data-chat-composer]');
        const uploader = form?.querySelector('[data-support-uploader]');
        if (uploader && window.nbSupportUploader) {
            event.preventDefault();
            window.nbSupportUploader.addFiles(uploader, files);
        }
    });

    document.addEventListener('support-uploader:changed', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const form = target?.closest('[data-chat-composer]');
        if (form) {
            syncSubmitButton(form);
            updateWorkspaceHeight();
        }
    });

    // Drag and drop over conversation
    ['dragenter', 'dragover'].forEach((type) => {
        document.addEventListener(type, (event) => {
            const target = event.target instanceof Element ? event.target : null;
            const dropTarget = target?.closest('[data-chat-drop-target]');
            if (!dropTarget) return;
            const hasFiles = Array.from(event.dataTransfer?.types || []).includes('Files');
            if (!hasFiles) return;
            event.preventDefault();
            if (type === 'dragenter') dragDepth += 1;
            const ws = dropTarget.closest('[data-support-chat-workspace]');
            setDropOverlay(ws, true);
        });
    });

    document.addEventListener('dragleave', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const dropTarget = target?.closest('[data-chat-drop-target]');
        if (!dropTarget) return;
        dragDepth = Math.max(0, dragDepth - 1);
        if (dragDepth === 0) {
            const ws = dropTarget.closest('[data-support-chat-workspace]');
            setDropOverlay(ws, false);
        }
    });

    document.addEventListener('drop', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const dropTarget = target?.closest('[data-chat-drop-target]');
        dragDepth = 0;
        const ws = dropTarget?.closest('[data-support-chat-workspace]') || activeWorkspace;
        setDropOverlay(ws, false);
        if (!dropTarget) return;

        const files = event.dataTransfer?.files;
        if (!files || files.length === 0) return;
        event.preventDefault();
        const uploader = ws?.querySelector('[data-support-uploader]');
        if (uploader && window.nbSupportUploader) {
            window.nbSupportUploader.addFiles(uploader, files);
        }
    });

    window.addEventListener('resize', updateWorkspaceHeight, { passive: true });
    if (window.visualViewport) {
        window.visualViewport.addEventListener('resize', updateWorkspaceHeight, { passive: true });
        window.visualViewport.addEventListener('scroll', updateWorkspaceHeight, { passive: true });
    }

    document.addEventListener('DOMContentLoaded', scan);
    document.addEventListener('livewire:navigating', () => {
        closeSheets();
        lockBodyScroll(false);
        activeWorkspace = null;
        savedScrollTop = null;
        hasNewMessages = false;
        justSentReply = false;
    });
    window.addEventListener('pagehide', () => lockBodyScroll(false));
    document.addEventListener('livewire:navigated', scan);

    function hookLivewire() {
        if (!window.Livewire) return;

        window.Livewire.hook('commit', ({ component, respond, succeed }) => {
            const ws = document.querySelector('[data-support-chat-workspace]');
            const thread = getThread(ws);
            if (ws && thread) {
                savedScrollTop = thread.scrollTop;
                wasNearBottom = isNearBottom(thread);
                prevMessageCount = getMessagesCount(thread);
            }

            respond(() => {
                const form = document.querySelector('[data-chat-composer]');
                if (form) {
                    delete form.dataset.submitting;
                }
            });

            succeed(() => {
                requestAnimationFrame(() => {
                    const currentWs = document.querySelector('[data-support-chat-workspace]');
                    if (!currentWs) {
                        lockBodyScroll(false);
                        return;
                    }
                    bindWorkspace(currentWs);
                    const currentThread = getThread(currentWs);
                    if (!currentThread) return;

                    const nextCount = getMessagesCount(currentThread);
                    const added = nextCount > prevMessageCount;

                    if (justSentReply || (added && wasNearBottom)) {
                        scrollThreadToBottom(currentThread, true);
                    } else {
                        if (savedScrollTop !== null) {
                            currentThread.scrollTop = savedScrollTop;
                        }
                        if (added && !wasNearBottom) {
                            hasNewMessages = true;
                            updateNewMessagesButton(currentWs);
                        }
                    }

                    justSentReply = false;
                    prevMessageCount = nextCount;
                    const form = currentWs.querySelector('[data-chat-composer]');
                    if (form) {
                        delete form.dataset.submitting;
                        syncSubmitButton(form);
                    }
                });
            });
        });

        window.Livewire.on('support-scroll-latest', () => {
            requestAnimationFrame(() => {
                const ws = document.querySelector('[data-support-chat-workspace]');
                const thread = getThread(ws);
                scrollThreadToBottom(thread, true);
            });
        });
    }

    if (window.Livewire) {
        hookLivewire();
    } else {
        document.addEventListener('livewire:init', hookLivewire);
    }

    window.nbSupportChat = {
        scan,
        updateWorkspaceHeight,
    };
})();
