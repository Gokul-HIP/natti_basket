(() => {
    if (window.__nbSupportUploaderInit) {
        return;
    }
    window.__nbSupportUploaderInit = true;

    const ALLOWED_EXT = new Set(['jpg', 'jpeg', 'png', 'webp', 'pdf']);
    const ALLOWED_MIME = new Set(['image/jpeg', 'image/png', 'image/webp', 'application/pdf']);
    const states = new WeakMap();

    function formatSize(bytes) {
        if (bytes < 1024) return `${bytes} B`;
        if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
        return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
    }

    function extOf(name) {
        const parts = String(name || '').toLowerCase().split('.');
        return parts.length > 1 ? parts.pop() : '';
    }

    function isImageFile(file) {
        return String(file.type || '').startsWith('image/') || ['jpg', 'jpeg', 'png', 'webp'].includes(extOf(file.name));
    }

    function isPdfFile(file) {
        return file.type === 'application/pdf' || extOf(file.name) === 'pdf';
    }

    function findLivewire(el) {
        if (!window.Livewire) return null;
        const root = el.closest('[wire\\:id]');
        if (!root) return null;
        try {
            return window.Livewire.find(root.getAttribute('wire:id'));
        } catch (_) {
            return null;
        }
    }

    function validateFile(file, maxKb) {
        const ext = extOf(file.name);
        const mimeOk = !file.type || ALLOWED_MIME.has(file.type);
        const extOk = ALLOWED_EXT.has(ext);
        if (!mimeOk && !extOk) {
            return 'Only JPEG, PNG, WebP, or PDF files are allowed.';
        }
        if (!(isImageFile(file) || isPdfFile(file))) {
            return 'Only JPEG, PNG, WebP, or PDF files are allowed.';
        }
        if (file.size > maxKb * 1024) {
            return `Each file must be under ${maxKb / 1024} MB.`;
        }
        return null;
    }

    function announce(root, message) {
        const live = root.querySelector('[data-uploader-live]');
        if (live) live.textContent = message || '';
    }

    function getState(root) {
        let state = states.get(root);
        if (!state) {
            state = {
                items: [],
                nextSlot: 0,
                uploading: 0,
                limitError: '',
                limitErrorTimer: null,
            };
            states.set(root, state);
        }
        return state;
    }

    function updateBusy(root, state) {
        const busy = state.uploading > 0;
        const readyCount = state.items.filter((i) => !i.error && i.tmpFilename).length;
        root.dataset.uploading = busy ? '1' : '0';
        root.dataset.readyCount = String(readyCount);
        root.dispatchEvent(new CustomEvent('support-uploader:busy', { bubbles: true, detail: { busy, readyCount } }));
        root.dispatchEvent(new CustomEvent('support-uploader:changed', { bubbles: true, detail: { busy, readyCount, count: state.items.length } }));
        document.querySelectorAll('[data-support-submit]').forEach((btn) => {
            if (btn.closest('form')?.contains(root)) {
                btn.toggleAttribute('disabled', busy);
            }
        });
    }

    function render(root) {
        const state = getState(root);
        const maxFiles = Number(root.dataset.maxFiles || 3);
        const isCompact = root.dataset.uploaderMode === 'compact';
        const thumbSize = isCompact ? 64 : (root.dataset.skin === 'admin' ? 80 : 96);
        const countEl = root.querySelector('[data-count]');
        const grid = root.querySelector('[data-preview-grid]');
        const strip = root.querySelector('[data-preview-strip]');
        const limitErrEl = root.querySelector('[data-limit-error]');

        if (countEl) {
            countEl.textContent = isCompact
                ? `${state.items.length} of ${maxFiles}`
                : `${state.items.length} of ${maxFiles} files`;
        }
        if (limitErrEl) {
            limitErrEl.textContent = state.limitError || '';
            limitErrEl.hidden = !state.limitError;
        }
        if (strip) {
            strip.hidden = state.items.length === 0 && !state.limitError;
        }
        if (!grid) return;

        if (state.items.length === 0) {
            grid.hidden = true;
            grid.innerHTML = '';
            return;
        }

        grid.hidden = false;
        grid.innerHTML = state.items.map((item) => {
            const preview = item.previewUrl
                ? `<img src="${item.previewUrl}" alt="${escapeHtml(item.name)}" style="width:${thumbSize}px;height:${thumbSize}px" />`
                : `<div class="nb-support-uploader__pdf" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/></svg></div>`;
            const progress = item.error
                ? `<p class="nb-support-uploader__error">${escapeHtml(item.error)}</p>`
                : `<div class="nb-support-uploader__progress" aria-hidden="true"><span style="width:${item.progress || 0}%"></span></div>`;
            if (isCompact) {
                const isPdf = !item.previewUrl;
                return `<div class="nb-support-strip__item${isPdf ? ' is-pdf' : ''}${item.error ? ' is-error' : ''}" role="listitem" data-slot="${item.slot}">
                    ${isPdf
                        ? `<div class="nb-support-strip__pdf-chip">
                               ${preview}
                               <div class="nb-support-strip__pdf-meta">
                                   <span class="nb-support-strip__name" title="${escapeHtml(item.name)}">${escapeHtml(item.name)}</span>
                                   <span class="nb-support-strip__size">${escapeHtml(item.sizeLabel)}</span>
                               </div>
                           </div>`
                        : `<div class="nb-support-strip__thumb">${preview}</div>`
                    }
                    ${item.error ? `<p class="nb-support-strip__item-err">${escapeHtml(item.error)}</p>` : progress}
                    <button type="button" class="nb-support-strip__remove" data-remove-slot="${item.slot}" aria-label="Remove ${escapeHtml(item.name)}">×</button>
                </div>`;
            }
            return `<div class="nb-support-uploader__item${item.error ? ' is-error' : ''}" role="listitem" data-slot="${item.slot}">
                <div class="nb-support-uploader__thumb">${preview}</div>
                <div class="nb-support-uploader__meta">
                    <p class="nb-support-uploader__name" title="${escapeHtml(item.name)}">${escapeHtml(item.name)}</p>
                    <p class="nb-support-uploader__size">${escapeHtml(item.sizeLabel)}</p>
                    ${progress}
                </div>
                <button type="button" class="nb-support-uploader__remove" data-remove-slot="${item.slot}" aria-label="Remove ${escapeHtml(item.name)}">×</button>
            </div>`;
        }).join('');
    }

    function escapeHtml(value) {
        return String(value)
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#39;');
    }

    function revokeItem(item) {
        if (item.previewUrl) {
            URL.revokeObjectURL(item.previewUrl);
            item.previewUrl = null;
        }
    }

    function clearAll(root) {
        const state = getState(root);
        state.items.forEach(revokeItem);
        state.items = [];
        state.nextSlot = 0;
        state.uploading = 0;
        state.limitError = '';
        if (state.limitErrorTimer) {
            clearTimeout(state.limitErrorTimer);
            state.limitErrorTimer = null;
        }
        render(root);
        updateBusy(root, state);
    }

    function removeSlot(root, slot) {
        const state = getState(root);
        const index = state.items.findIndex((item) => item.slot === slot);
        if (index < 0) return;
        const item = state.items[index];
        const component = findLivewire(root);
        const property = root.dataset.wireProperty || 'attachments';

        if (component && item.tmpFilename) {
            try {
                component.removeUpload(property, item.tmpFilename);
            } catch (_) {
                // Fall through to local removal.
            }
        }
        if (component && typeof component.call === 'function') {
            try {
                component.call('removeAttachment', item.slot);
            } catch (_) {
                // Optional Livewire hook.
            }
        }

        revokeItem(item);
        state.items.splice(index, 1);
        render(root);
        updateBusy(root, state);
        announce(root, `${item.name} removed`);
    }

    function uploadFile(root, file) {
        const state = getState(root);
        const maxFiles = Number(root.dataset.maxFiles || 3);
        const maxKb = Number(root.dataset.maxKb || 2048);
        const property = root.dataset.wireProperty || 'attachments';

        if (state.items.length >= maxFiles) {
            const msg = `You can attach up to ${maxFiles} files.`;
            state.limitError = msg;
            if (state.limitErrorTimer) clearTimeout(state.limitErrorTimer);
            state.limitErrorTimer = setTimeout(() => {
                state.limitError = '';
                render(root);
            }, 3200);
            render(root);
            announce(root, msg);
            return;
        }

        const error = validateFile(file, maxKb);
        const slot = state.nextSlot++;
        const item = {
            slot,
            name: file.name,
            sizeLabel: formatSize(file.size),
            previewUrl: isImageFile(file) ? URL.createObjectURL(file) : null,
            progress: error ? 0 : 5,
            error,
            tmpFilename: null,
            file,
        };
        state.items.push(item);
        render(root);

        if (error) {
            announce(root, error);
            // Keep error visible briefly, then drop invalid file from bag.
            setTimeout(() => {
                const still = state.items.find((entry) => entry.slot === slot);
                if (still && still.error) {
                    revokeItem(still);
                    state.items = state.items.filter((entry) => entry.slot !== slot);
                    render(root);
                    updateBusy(root, state);
                }
            }, 3200);
            return;
        }

        const component = findLivewire(root);
        if (!component || typeof component.upload !== 'function') {
            item.error = 'Uploader unavailable. Refresh and try again.';
            render(root);
            return;
        }

        state.uploading += 1;
        updateBusy(root, state);

        component.upload(
            `${property}.${slot}`,
            file,
            (uploadedFilename) => {
                item.tmpFilename = uploadedFilename || item.tmpFilename;
                item.progress = 100;
                state.uploading = Math.max(0, state.uploading - 1);
                updateBusy(root, state);
                render(root);
                announce(root, `${item.name} uploaded`);
            },
            () => {
                item.error = 'Upload failed. Remove and retry.';
                state.uploading = Math.max(0, state.uploading - 1);
                updateBusy(root, state);
                render(root);
                announce(root, `${item.name} failed to upload`);
            },
            (event) => {
                const progress = Number(event?.detail?.progress ?? event?.progress ?? 0);
                item.progress = Math.max(item.progress || 0, progress);
                render(root);
            },
        );
    }

    function addFiles(root, fileList) {
        Array.from(fileList || []).forEach((file) => uploadFile(root, file));
        const input = root.querySelector('[data-file-input]');
        if (input) input.value = '';
    }

    function onDropzoneActivate(root) {
        const input = root.querySelector('[data-file-input]');
        input?.click();
    }

    // JS-memory idempotency: a restored Back/Forward snapshot keeps data-* attributes but loses listeners.
    const boundRoots = new WeakSet();

    function bindRoot(root) {
        if (boundRoots.has(root)) return;
        boundRoots.add(root);
        getState(root);
        render(root);

        const dropzone = root.querySelector('[data-dropzone]');
        const input = root.querySelector('[data-file-input]');

        dropzone?.addEventListener('click', (event) => {
            if (event.target.closest('[data-remove-slot]')) return;
            onDropzoneActivate(root);
        });

        dropzone?.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                onDropzoneActivate(root);
            }
        });

        ['dragenter', 'dragover'].forEach((type) => {
            dropzone?.addEventListener(type, (event) => {
                event.preventDefault();
                dropzone.classList.add('is-dragover');
            });
        });
        ['dragleave', 'drop'].forEach((type) => {
            dropzone?.addEventListener(type, (event) => {
                event.preventDefault();
                dropzone.classList.remove('is-dragover');
            });
        });
        dropzone?.addEventListener('drop', (event) => {
            addFiles(root, event.dataTransfer?.files);
        });

        input?.addEventListener('change', () => addFiles(root, input.files));

        dropzone?.addEventListener('paste', (event) => {
            const items = event.clipboardData?.files;
            if (items && items.length) {
                event.preventDefault();
                addFiles(root, items);
            }
        });

        root.addEventListener('click', (event) => {
            const btn = event.target.closest('[data-remove-slot]');
            if (!btn || !root.contains(btn)) return;
            event.preventDefault();
            removeSlot(root, Number(btn.getAttribute('data-remove-slot')));
        });
    }

    function scan() {
        document.querySelectorAll('[data-support-uploader]').forEach((root) => bindRoot(root));
    }

    function onNavigating() {
        document.querySelectorAll('[data-support-uploader]').forEach((root) => {
            const state = states.get(root);
            if (!state) return;
            state.items.forEach(revokeItem);
        });
    }

    document.addEventListener('DOMContentLoaded', scan);
    document.addEventListener('livewire:navigated', scan);
    document.addEventListener('livewire:navigating', onNavigating);
    document.addEventListener('livewire:init', () => {
        if (!window.Livewire) return;
        window.Livewire.hook('commit', ({ succeed }) => {
            succeed(() => {
                queueMicrotask(scan);
            });
        });
        window.Livewire.on('support-uploader-reset', () => {
            document.querySelectorAll('[data-support-uploader]').forEach((root) => clearAll(root));
        });
    });

    window.nbSupportUploader = {
        scan,
        clearAll,
        addFiles,
        getStats(root) {
            const state = getState(root);
            return {
                count: state.items.length,
                readyCount: state.items.filter((i) => !i.error && i.tmpFilename).length,
                uploading: state.uploading,
            };
        },
    };
})();
