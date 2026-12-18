(() => {
    if (window.__nbUiLightboxInit) {
        return;
    }
    window.__nbUiLightboxInit = true;

    let dialog = null;
    let items = [];
    let index = 0;
    let zoomed = false;
    let lastFocus = null;
    let touchStartX = 0;

    function ensureDialog() {
        if (dialog) return dialog;
        dialog = document.createElement('div');
        dialog.className = 'nb-lightbox';
        dialog.hidden = true;
        dialog.innerHTML = `
            <div class="nb-lightbox__backdrop" data-lightbox-close tabindex="-1"></div>
            <div class="nb-lightbox__dialog" role="dialog" aria-modal="true" aria-label="Image viewer" data-lightbox-panel>
                <button type="button" class="nb-lightbox__close" data-lightbox-close aria-label="Close image viewer">×</button>
                <button type="button" class="nb-lightbox__nav nb-lightbox__nav--prev" data-lightbox-prev aria-label="Previous image">‹</button>
                <button type="button" class="nb-lightbox__nav nb-lightbox__nav--next" data-lightbox-next aria-label="Next image">›</button>
                <div class="nb-lightbox__stage">
                    <div class="nb-lightbox__spinner" data-lightbox-spinner hidden>Loading…</div>
                    <p class="nb-lightbox__error" data-lightbox-error hidden>Could not load image</p>
                    <img class="nb-lightbox__image" data-lightbox-image alt="" />
                </div>
                <div class="nb-lightbox__caption">
                    <div class="nb-lightbox__caption-text">
                        <strong data-lightbox-name></strong>
                        <span data-lightbox-meta></span>
                    </div>
                    <div class="nb-lightbox__actions">
                        <a class="nb-lightbox__btn" data-lightbox-download download>Download</a>
                        <a class="nb-lightbox__btn" data-lightbox-open target="_blank" rel="noopener">Open original</a>
                    </div>
                </div>
            </div>
        `;
        document.body.appendChild(dialog);

        dialog.addEventListener('click', (event) => {
            if (event.target.closest('[data-lightbox-close]')) {
                close();
            } else if (event.target.closest('[data-lightbox-prev]')) {
                move(-1);
            } else if (event.target.closest('[data-lightbox-next]')) {
                move(1);
            } else if (event.target.matches('[data-lightbox-image]')) {
                toggleZoom();
            }
        });

        dialog.addEventListener('touchstart', (event) => {
            touchStartX = event.changedTouches?.[0]?.clientX || 0;
        }, { passive: true });

        dialog.addEventListener('touchend', (event) => {
            const endX = event.changedTouches?.[0]?.clientX || 0;
            const delta = endX - touchStartX;
            if (Math.abs(delta) < 48) return;
            move(delta < 0 ? 1 : -1);
        }, { passive: true });

        return dialog;
    }

    function collectGroup(group, preferred) {
        const nodes = Array.from(document.querySelectorAll(`[data-lightbox="${CSS.escape(group)}"]`));
        items = nodes.map((node) => ({
            full: node.getAttribute('data-full') || '',
            download: node.getAttribute('data-download') || node.getAttribute('data-full') || '',
            name: node.getAttribute('data-name') || 'Image',
            size: node.getAttribute('data-size') || '',
            node,
        })).filter((item) => item.full);
        index = Math.max(0, items.findIndex((item) => item.node === preferred));
        if (index < 0) index = 0;
    }

    function render() {
        const current = items[index];
        if (!current || !dialog) return;
        const img = dialog.querySelector('[data-lightbox-image]');
        const spinner = dialog.querySelector('[data-lightbox-spinner]');
        const error = dialog.querySelector('[data-lightbox-error]');
        const name = dialog.querySelector('[data-lightbox-name]');
        const meta = dialog.querySelector('[data-lightbox-meta]');
        const download = dialog.querySelector('[data-lightbox-download]');
        const open = dialog.querySelector('[data-lightbox-open]');
        const prev = dialog.querySelector('[data-lightbox-prev]');
        const next = dialog.querySelector('[data-lightbox-next]');

        zoomed = false;
        img.classList.remove('is-zoomed');
        img.removeAttribute('src');
        error.hidden = true;
        spinner.hidden = false;
        name.textContent = current.name;
        meta.textContent = `${current.size}${current.size ? ' · ' : ''}${index + 1} / ${items.length}`;
        download.href = current.download;
        open.href = current.full;
        prev.hidden = items.length < 2;
        next.hidden = items.length < 2;

        img.onload = () => {
            spinner.hidden = true;
            error.hidden = true;
        };
        img.onerror = () => {
            spinner.hidden = true;
            error.hidden = false;
        };
        img.alt = current.name;
        img.src = current.full;
    }

    function openFrom(trigger) {
        const group = trigger.getAttribute('data-lightbox');
        if (!group) return;
        ensureDialog();
        collectGroup(group, trigger);
        if (!items.length) return;
        lastFocus = trigger;
        dialog.hidden = false;
        document.body.classList.add('nb-lightbox-open');
        requestAnimationFrame(() => dialog.classList.add('is-open'));
        render();
        dialog.querySelector('[data-lightbox-close]')?.focus();
    }

    function close() {
        if (!dialog || dialog.hidden) return;
        dialog.classList.remove('is-open');
        document.body.classList.remove('nb-lightbox-open');
        const finish = () => {
            dialog.hidden = true;
            const img = dialog.querySelector('[data-lightbox-image]');
            if (img) img.removeAttribute('src');
            if (lastFocus && typeof lastFocus.focus === 'function') {
                lastFocus.focus();
            }
            lastFocus = null;
            items = [];
        };
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            finish();
        } else {
            setTimeout(finish, 160);
        }
    }

    function move(delta) {
        if (items.length < 2) return;
        index = (index + delta + items.length) % items.length;
        render();
    }

    function toggleZoom() {
        const img = dialog?.querySelector('[data-lightbox-image]');
        if (!img) return;
        zoomed = !zoomed;
        img.classList.toggle('is-zoomed', zoomed);
    }

    function onKeydown(event) {
        if (!dialog || dialog.hidden) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        } else if (event.key === 'ArrowLeft') {
            event.preventDefault();
            move(-1);
        } else if (event.key === 'ArrowRight') {
            event.preventDefault();
            move(1);
        }
    }

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-lightbox][data-full]');
        if (!trigger) return;
        if (trigger.tagName === 'A' && !String(trigger.getAttribute('data-full') || '').match(/\.(jpe?g|png|webp)(\?|$)/i) && !trigger.getAttribute('data-full').includes('/inline')) {
            return;
        }
        event.preventDefault();
        openFrom(trigger);
    });

    document.addEventListener('keydown', onKeydown);
    document.addEventListener('livewire:navigating', close);

    window.nbLightbox = { openFrom, close };
})();
