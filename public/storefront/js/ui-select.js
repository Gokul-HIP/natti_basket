(() => {
    if (window.__nbCustomSelectInit) return;
    window.__nbCustomSelectInit = true;

    const MOBILE_BREAKPOINT = 640;
    const SEARCH_THRESHOLD = 8;
    const CHEVRON_SVG = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>';
    const CHECK_SVG = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>';
    const SEARCH_SVG = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>';
    const CLOSE_SVG = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>';

    /*
     * Idempotency lives in JS memory, never in the DOM. Livewire's wire:navigate Back/Forward cache
     * stores page HTML (outerHTML) and later re-creates the nodes from that string: attributes such as
     * data-nb-cselect-bound and the generated wrapper markup survive, event listeners do not. A DOM
     * marker therefore claims "already wired" for a node that has no listeners. WeakSets are keyed by
     * the live node, so a restored node is correctly seen as new and gets wired exactly once.
     */
    const enhancedSelects = new WeakSet();
    const changeBoundSelects = new WeakSet();

    let uidCounter = 0;
    let activeState = null; // { id, select, wrapper, trigger, isMobile }
    let portal = null;
    let observer = null;
    let typeAheadBuffer = '';
    let typeAheadTimer = null;
    let syncQueued = false;

    function isAdminContext(el) {
        if (document.body && document.body.classList.contains('bg-dashboard')) return true;
        if (el && el.closest && el.closest('.nb-admin-shell')) return true;
        const path = window.location.pathname || '';
        return path.startsWith('/admin') || path.startsWith('/agronomist');
    }

    function skinClassFor(el) {
        return isAdminContext(el) ? 'nb-skin-admin' : 'nb-skin-storefront';
    }

    function shouldSkipEnhance(select) {
        if (!(select instanceof HTMLSelectElement)) return true;
        if (select.closest('.nb-cselect-portal') || select.closest('.nb-cselect')) return true;
        if (select.multiple || select.size > 1) return true;
        if (select.hasAttribute('data-native')) return true;
        if (select.classList.contains('sr-only') || select.getAttribute('aria-hidden') === 'true') return true;
        return false;
    }

    function styleNativeException(select) {
        if (!(select instanceof HTMLSelectElement)) return;
        if (select.classList.contains('sr-only') || select.getAttribute('aria-hidden') === 'true') return;
        if (select.multiple || select.size > 1 || select.hasAttribute('data-native')) {
            select.classList.add('nb-select-native-styled', skinClassFor(select));
        }
    }

    function resolveFieldLabel(select) {
        const ariaLabel = select.getAttribute('aria-label');
        if (ariaLabel && ariaLabel.trim()) return ariaLabel.trim();

        const labelledBy = select.getAttribute('aria-labelledby');
        if (labelledBy) {
            const labelEl = document.getElementById(labelledBy);
            if (labelEl && labelEl.textContent.trim()) return labelEl.textContent.trim();
        }

        if (select.id) {
            const labelEl = document.querySelector(`label[for="${CSS.escape(select.id)}"]`);
            if (labelEl && labelEl.textContent.trim()) return labelEl.textContent.trim();
        }

        const parentLabel = select.closest('label');
        if (parentLabel) {
            const span = parentLabel.querySelector('span');
            if (span && span.textContent.trim()) return span.textContent.replace(/:\s*$/, '').trim();
        }

        const firstEmpty = Array.from(select.options).find((o) => o.value === '');
        if (firstEmpty && firstEmpty.textContent.trim()) return firstEmpty.textContent.trim();

        return 'Select option';
    }

    function readSelectedDisplay(select) {
        const selected = select.selectedOptions && select.selectedOptions[0]
            ? select.selectedOptions[0]
            : select.options[select.selectedIndex >= 0 ? select.selectedIndex : 0];

        if (!selected) {
            return { text: 'Select...', isPlaceholder: true, tone: '' };
        }

        const isPlaceholder = selected.value === '' && (
            selected.index === 0 || selected.hasAttribute('data-placeholder')
        );

        return {
            text: selected.textContent.trim() || 'Select...',
            isPlaceholder,
            tone: selected.dataset.tone || '',
        };
    }

    function buildStructure(select) {
        const entries = [];
        let optionCount = 0;

        Array.from(select.children).forEach((child) => {
            if (child.tagName === 'OPTGROUP') {
                const groupItems = [];
                Array.from(child.children).forEach((opt) => {
                    if (opt.tagName !== 'OPTION') return;
                    optionCount += 1;
                    groupItems.push({
                        type: 'option',
                        value: opt.value,
                        label: opt.textContent.trim(),
                        disabled: opt.disabled || child.disabled,
                        selected: opt.selected,
                        tone: opt.dataset.tone || '',
                    });
                });
                if (groupItems.length > 0) {
                    entries.push({ type: 'group', label: child.label || '' });
                    entries.push(...groupItems);
                }
            } else if (child.tagName === 'OPTION') {
                optionCount += 1;
                entries.push({
                    type: 'option',
                    value: child.value,
                    label: child.textContent.trim(),
                    disabled: child.disabled,
                    selected: child.selected,
                    tone: child.dataset.tone || '',
                });
            }
        });

        const searchable = select.hasAttribute('data-searchable') || optionCount > SEARCH_THRESHOLD;
        return { entries, optionCount, searchable };
    }

    function syncTriggerFromSelect(select, wrapper) {
        if (!wrapper) return;
        const trigger = wrapper.querySelector('.nb-cselect__trigger');
        if (!trigger) return;

        const { text, isPlaceholder, tone } = readSelectedDisplay(select);
        const labelSpan = trigger.querySelector('.nb-cselect__value');
        const dotSpan = trigger.querySelector('.nb-cselect__dot');

        if (labelSpan) labelSpan.textContent = text;

        trigger.classList.toggle('is-placeholder', isPlaceholder);
        trigger.classList.toggle('is-disabled', !!select.disabled);
        trigger.disabled = !!select.disabled;

        if (dotSpan) {
            dotSpan.className = 'nb-cselect__dot';
            if (tone) {
                dotSpan.classList.add(`is-${tone}`);
                dotSpan.hidden = false;
            } else {
                dotSpan.hidden = true;
            }
        }

        const hasError = select.classList.contains('border-danger')
            || select.getAttribute('aria-invalid') === 'true';
        trigger.classList.toggle('is-invalid', hasError);
        trigger.setAttribute('aria-label', resolveFieldLabel(select));
    }

    function enhanceSelect(select) {
        if (shouldSkipEnhance(select)) {
            styleNativeException(select);
            return;
        }

        let id = select.dataset.nbCselectId;
        if (
            enhancedSelects.has(select)
            && id
            && select.nextElementSibling
            && select.nextElementSibling.dataset.nbCselectFor === id
        ) {
            syncTriggerFromSelect(select, select.nextElementSibling);
            return;
        }

        // A wrapper that exists without this script having wired it (restored from the Back/Forward
        // HTML snapshot, or orphaned by a morph) is dead markup: drop it and rebuild with listeners.
        if (select.nextElementSibling && select.nextElementSibling.classList && select.nextElementSibling.classList.contains('nb-cselect')) {
            select.nextElementSibling.remove();
        }

        if (!id || !enhancedSelects.has(select)) {
            uidCounter += 1;
            id = `nb-cs-${uidCounter}-${Math.random().toString(36).slice(2, 7)}`;
            select.dataset.nbCselectId = id;
        }
        enhancedSelects.add(select);

        const isFullWidth = select.classList.contains('w-full')
            || !!select.closest('.field')
            || !!select.closest('.relative');
        const hasLeadingIcon = select.classList.contains('pl-9')
            || (select.previousElementSibling && select.previousElementSibling.classList && select.previousElementSibling.classList.contains('material-symbols-outlined'));
        const isCompact = select.classList.contains('text-xs') || select.classList.contains('py-1.5');

        select.classList.add('nb-cselect-native');
        select.setAttribute('tabindex', '-1');

        const wrapper = document.createElement('span');
        wrapper.className = `nb-cselect ${skinClassFor(select)}`;
        if (isFullWidth) wrapper.classList.add('is-block');
        if (hasLeadingIcon) wrapper.classList.add('has-leading-icon');
        if (isCompact) wrapper.classList.add('is-compact');
        wrapper.dataset.nbCselectFor = id;

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'nb-cselect__trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        trigger.setAttribute('aria-controls', 'nb-cselect-listbox');

        trigger.innerHTML = [
            '<span class="nb-cselect__dot" hidden></span>',
            '<span class="nb-cselect__value"></span>',
            `<span class="nb-cselect__chevron">${CHEVRON_SVG}</span>`,
        ].join('');

        select.insertAdjacentElement('afterend', wrapper);
        wrapper.appendChild(trigger);

        syncTriggerFromSelect(select, wrapper);

        if (!changeBoundSelects.has(select)) {
            changeBoundSelects.add(select);
            select.addEventListener('change', () => {
                const w = select.nextElementSibling;
                if (w && w.dataset.nbCselectFor === select.dataset.nbCselectId) {
                    syncTriggerFromSelect(select, w);
                }
            });
            select.addEventListener('invalid', () => {
                const w = select.nextElementSibling;
                if (w && w.dataset.nbCselectFor === select.dataset.nbCselectId) {
                    const t = w.querySelector('.nb-cselect__trigger');
                    if (t) {
                        t.classList.add('is-invalid');
                        t.focus();
                    }
                }
            });
        }

        trigger.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            if (select.disabled) return;
            if (activeState && activeState.id === id) {
                closeActive(true);
            } else {
                openFor(select, wrapper, trigger, id);
            }
        });

        trigger.addEventListener('keydown', (e) => {
            if (select.disabled) return;
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                if (!activeState || activeState.id !== id) {
                    openFor(select, wrapper, trigger, id);
                }
            }
        });
    }

    function ensurePortal() {
        if (portal && document.body.contains(portal)) return portal;
        // Adopt a portal restored from a Back/Forward HTML snapshot instead of creating a duplicate id.
        const restored = document.getElementById('nb-cselect-portal');
        if (restored) {
            portal = restored;
            portal.hidden = true;
            portal.innerHTML = '';
            return portal;
        }
        portal = document.createElement('div');
        portal.id = 'nb-cselect-portal';
        portal.className = 'nb-cselect-portal';
        portal.hidden = true;
        document.body.appendChild(portal);
        return portal;
    }

    function openFor(select, wrapper, trigger, id) {
        if (activeState) {
            closeActive(false);
        }

        const p = ensurePortal();
        const skin = skinClassFor(select);
        const isMobile = window.innerWidth <= MOBILE_BREAKPOINT;

        p.className = `nb-cselect-portal ${skin}${isMobile ? ' is-mobile' : ' is-desktop'}`;
        p.innerHTML = '';

        const { entries, searchable } = buildStructure(select);
        const title = resolveFieldLabel(select);

        let surface;
        if (isMobile) {
            const backdrop = document.createElement('div');
            backdrop.className = 'nb-cselect-backdrop';
            backdrop.addEventListener('click', () => closeActive(true));
            p.appendChild(backdrop);

            surface = document.createElement('div');
            surface.className = 'nb-cselect-sheet';
            surface.setAttribute('role', 'dialog');
            surface.setAttribute('aria-modal', 'true');
            surface.setAttribute('aria-label', title);

            surface.innerHTML = [
                '<div class="nb-cselect-sheet__handle" aria-hidden="true"><span></span></div>',
                `<div class="nb-cselect-sheet__header"><span class="nb-cselect-sheet__title"></span><button type="button" class="nb-cselect-sheet__close" aria-label="Close">${CLOSE_SVG}</button></div>`,
            ].join('');
            surface.querySelector('.nb-cselect-sheet__title').textContent = title;
            surface.querySelector('.nb-cselect-sheet__close').addEventListener('click', () => closeActive(true));
            p.appendChild(surface);
        } else {
            surface = document.createElement('div');
            surface.className = 'nb-cselect-popover';
            p.appendChild(surface);
        }

        let searchInput = null;
        if (searchable) {
            const searchWrap = document.createElement('div');
            searchWrap.className = 'nb-cselect__search-wrap';
            searchWrap.innerHTML = `<span class="nb-cselect__search-icon">${SEARCH_SVG}</span><input type="text" class="nb-cselect__search" placeholder="Search..." aria-label="Filter options" autocomplete="off">`;
            searchInput = searchWrap.querySelector('input');
            surface.appendChild(searchWrap);
        }

        const list = document.createElement('div');
        list.id = 'nb-cselect-listbox';
        list.className = 'nb-cselect__list';
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-label', title);
        surface.appendChild(list);

        const emptyMsg = document.createElement('div');
        emptyMsg.className = 'nb-cselect__empty';
        emptyMsg.textContent = 'No match';
        emptyMsg.hidden = true;
        surface.appendChild(emptyMsg);

        activeState = {
            id,
            select,
            wrapper,
            trigger,
            surface,
            list,
            emptyMsg,
            searchInput,
            isMobile,
            activeIndex: -1,
            optionEls: [],
            lastSignature: '',
            lastQuery: '',
        };

        renderOptions(entries, '');
        p.hidden = false;
        trigger.setAttribute('aria-expanded', 'true');
        wrapper.classList.add('is-open');

        if (isMobile) {
            document.documentElement.classList.add('nb-cselect-scroll-lock');
        } else {
            positionDesktopPopover();
        }

        // Scroll selected option into view
        const selectedOpt = list.querySelector('[aria-selected="true"]');
        if (selectedOpt) {
            selectedOpt.scrollIntoView({ block: 'nearest' });
            const idx = activeState.optionEls.indexOf(selectedOpt);
            if (idx >= 0) setActiveOption(idx);
        } else {
            const firstEnabled = activeState.optionEls.findIndex((el) => el.dataset.disabled !== 'true');
            if (firstEnabled >= 0) setActiveOption(firstEnabled);
        }

        if (searchInput) {
            searchInput.addEventListener('input', () => {
                renderOptions(buildStructure(select).entries, searchInput.value);
                const firstEnabled = activeState.optionEls.findIndex((el) => el.dataset.disabled !== 'true');
                setActiveOption(firstEnabled);
            });
            searchInput.addEventListener('keydown', handleKeyDown);
            if (!isMobile) {
                requestAnimationFrame(() => searchInput.focus({ preventScroll: true }));
            }
        }
    }

    function entriesSignature(entries) {
        return entries.map((e) => (
            e.type === 'group'
                ? `G:${e.label}`
                : `O:${e.value}|${e.label}|${e.disabled ? 1 : 0}|${e.tone}|${e.selected ? 1 : 0}`
        )).join('\n');
    }

    function renderOptions(entries, query) {
        if (!activeState) return;
        const { list, emptyMsg, select } = activeState;
        const needle = (query || '').trim().toLowerCase();
        const currentValue = select.value;

        activeState.lastSignature = entriesSignature(entries);
        activeState.lastQuery = query || '';

        list.innerHTML = '';
        activeState.optionEls = [];
        let visibleCount = 0;
        let pendingGroup = null;
        let optIdx = 0;

        entries.forEach((entry) => {
            if (entry.type === 'group') {
                pendingGroup = entry.label;
                return;
            }

            if (needle && !entry.label.toLowerCase().includes(needle)) {
                return;
            }

            if (pendingGroup !== null) {
                const groupEl = document.createElement('div');
                groupEl.className = 'nb-cselect__group';
                groupEl.setAttribute('role', 'presentation');
                groupEl.textContent = pendingGroup;
                list.appendChild(groupEl);
                pendingGroup = null;
            }

            optIdx += 1;
            visibleCount += 1;

            const isSelected = entry.value === currentValue;
            const optEl = document.createElement('div');
            optEl.id = `nb-cs-opt-${optIdx}`;
            optEl.className = 'nb-cselect__option';
            optEl.setAttribute('role', 'option');
            optEl.setAttribute('aria-selected', isSelected ? 'true' : 'false');
            optEl.dataset.value = entry.value;
            optEl.dataset.disabled = entry.disabled ? 'true' : 'false';
            if (entry.disabled) {
                optEl.setAttribute('aria-disabled', 'true');
                optEl.classList.add('is-disabled');
            }
            if (isSelected) optEl.classList.add('is-selected');

            if (entry.tone) {
                const dot = document.createElement('span');
                dot.className = `nb-cselect__dot is-${entry.tone}`;
                optEl.appendChild(dot);
            }

            const textSpan = document.createElement('span');
            textSpan.className = 'nb-cselect__option-label';
            textSpan.textContent = entry.label;
            optEl.appendChild(textSpan);

            const checkSpan = document.createElement('span');
            checkSpan.className = 'nb-cselect__check';
            checkSpan.innerHTML = CHECK_SVG;
            optEl.appendChild(checkSpan);

            optEl.addEventListener('mouseenter', () => {
                if (optEl.dataset.disabled === 'true') return;
                const idx = activeState ? activeState.optionEls.indexOf(optEl) : -1;
                if (idx >= 0) setActiveOption(idx);
            });

            optEl.addEventListener('mousedown', (e) => {
                if (e.button === 0) {
                    e.preventDefault();
                }
            });

            optEl.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                if (optEl.dataset.disabled === 'true') return;
                commitValue(entry.value);
            });

            list.appendChild(optEl);
            activeState.optionEls.push(optEl);
        });

        emptyMsg.hidden = visibleCount > 0;
        list.hidden = visibleCount === 0;
    }

    function setActiveOption(index) {
        if (!activeState) return;
        activeState.optionEls.forEach((el, i) => {
            el.classList.toggle('is-active', i === index);
        });
        activeState.activeIndex = index;
        if (index >= 0 && activeState.optionEls[index]) {
            const el = activeState.optionEls[index];
            activeState.list.setAttribute('aria-activedescendant', el.id);
            el.scrollIntoView({ block: 'nearest' });
        } else {
            activeState.list.removeAttribute('aria-activedescendant');
        }
    }

    function moveActive(delta) {
        if (!activeState || activeState.optionEls.length === 0) return;
        const els = activeState.optionEls;
        let idx = activeState.activeIndex;
        for (let step = 0; step < els.length; step++) {
            idx = (idx + delta + els.length) % els.length;
            if (els[idx].dataset.disabled !== 'true') {
                setActiveOption(idx);
                return;
            }
        }
    }

    function moveToEdge(fromEnd) {
        if (!activeState || activeState.optionEls.length === 0) return;
        const els = activeState.optionEls;
        const indices = fromEnd
            ? Array.from({ length: els.length }, (_, i) => els.length - 1 - i)
            : Array.from({ length: els.length }, (_, i) => i);
        const found = indices.find((i) => els[i].dataset.disabled !== 'true');
        if (found !== undefined) setActiveOption(found);
    }

    function commitValue(value) {
        if (!activeState) return;
        const { select, wrapper } = activeState;
        const changed = select.value !== value;
        select.value = value;
        Array.from(select.options).forEach((o) => {
            o.selected = o.value === value;
        });

        syncTriggerFromSelect(select, wrapper);
        closeActive(true);

        if (changed) {
            select.dispatchEvent(new Event('input', { bubbles: true }));
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    function positionDesktopPopover() {
        if (!activeState || activeState.isMobile) return;
        const { trigger, surface, list } = activeState;
        if (!document.body.contains(trigger)) {
            closeActive(false);
            return;
        }

        const rect = trigger.getBoundingClientRect();
        const vw = window.innerWidth;
        const vh = window.innerHeight;
        const gap = 8;
        const minW = Math.max(rect.width, 200);
        const maxW = Math.min(Math.max(minW, 360), vw - 16);

        surface.style.minWidth = `${minW}px`;
        surface.style.maxWidth = `${maxW}px`;

        const spaceBelow = vh - rect.bottom - gap - 10;
        const spaceAbove = rect.top - gap - 10;
        const openUpward = spaceBelow < 220 && spaceAbove > spaceBelow;

        const searchOffset = activeState.searchInput ? 54 : 0;
        const maxListHeight = Math.max(120, Math.min(264, (openUpward ? spaceAbove : spaceBelow) - searchOffset));
        list.style.maxHeight = `${maxListHeight}px`;

        const surfaceWidth = Math.min(Math.max(surface.offsetWidth || minW, minW), vw - 16);
        let left = rect.left;
        if (left + surfaceWidth > vw - 8) {
            left = Math.max(8, vw - surfaceWidth - 8);
        }
        left = Math.max(8, left);

        surface.style.left = `${left}px`;
        if (openUpward) {
            surface.style.top = 'auto';
            surface.style.bottom = `${vh - rect.top + gap}px`;
            surface.classList.add('is-flipped');
        } else {
            surface.style.bottom = 'auto';
            surface.style.top = `${rect.bottom + gap}px`;
            surface.classList.remove('is-flipped');
        }
    }

    function closeActive(restoreFocus) {
        if (!activeState) return;
        const { trigger, wrapper } = activeState;
        if (portal) {
            portal.hidden = true;
            portal.innerHTML = '';
        }
        document.documentElement.classList.remove('nb-cselect-scroll-lock');
        if (wrapper) wrapper.classList.remove('is-open');
        if (trigger) {
            trigger.setAttribute('aria-expanded', 'false');
            if (restoreFocus && document.body.contains(trigger)) {
                trigger.focus({ preventScroll: true });
            }
        }
        activeState = null;
    }

    function handleKeyDown(e) {
        if (!activeState) return;
        const inSearch = activeState.searchInput && document.activeElement === activeState.searchInput;

        if (e.key === 'Escape') {
            e.preventDefault();
            e.stopPropagation();
            closeActive(true);
            return;
        }
        if (e.key === 'Tab') {
            closeActive(false);
            return;
        }
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            moveActive(1);
            return;
        }
        if (e.key === 'ArrowUp') {
            e.preventDefault();
            moveActive(-1);
            return;
        }
        if (e.key === 'Home' && !inSearch) {
            e.preventDefault();
            moveToEdge(false);
            return;
        }
        if (e.key === 'End' && !inSearch) {
            e.preventDefault();
            moveToEdge(true);
            return;
        }
        if (e.key === 'Enter' || (e.key === ' ' && !inSearch)) {
            e.preventDefault();
            const el = activeState.optionEls[activeState.activeIndex];
            if (el && el.dataset.disabled !== 'true') {
                commitValue(el.dataset.value);
            }
            return;
        }

        if (!inSearch && e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
            clearTimeout(typeAheadTimer);
            typeAheadBuffer += e.key.toLowerCase();
            typeAheadTimer = setTimeout(() => { typeAheadBuffer = ''; }, 550);

            const els = activeState.optionEls;
            const start = Math.max(0, activeState.activeIndex + 1);
            for (let i = 0; i < els.length; i++) {
                const idx = (start + i) % els.length;
                const el = els[idx];
                if (el.dataset.disabled === 'true') continue;
                const text = (el.querySelector('.nb-cselect__option-label')?.textContent || '').trim().toLowerCase();
                if (text.startsWith(typeAheadBuffer)) {
                    setActiveOption(idx);
                    break;
                }
            }
        }
    }

    function syncAll() {
        syncQueued = false;
        document.querySelectorAll('select').forEach((select) => enhanceSelect(select));

        if (activeState) {
            if (!document.body.contains(activeState.select)) {
                closeActive(false);
            } else {
                const { entries } = buildStructure(activeState.select);
                const query = activeState.searchInput ? activeState.searchInput.value : '';
                const nextSignature = entriesSignature(entries);
                if (nextSignature !== activeState.lastSignature || query !== activeState.lastQuery) {
                    renderOptions(entries, query);
                }
                if (!activeState.isMobile) {
                    positionDesktopPopover();
                }
            }
        }
    }

    function queueSync() {
        if (syncQueued) return;
        syncQueued = true;
        requestAnimationFrame(syncAll);
    }

    function attachObserver() {
        if (observer) {
            observer.disconnect();
            observer = null;
        }
        if (!document.body) return;

        const isSelectNode = (node) => {
            if (!(node instanceof Element)) return false;
            if (node.tagName === 'SELECT' || node.tagName === 'OPTION' || node.tagName === 'OPTGROUP') return true;
            return !!node.querySelector('select');
        };

        observer = new MutationObserver((mutations) => {
            for (const m of mutations) {
                if (portal && portal.contains(m.target)) continue;
                if (m.target instanceof Element && m.target.closest('.nb-cselect')) continue;

                if (m.type === 'attributes') {
                    if (m.target instanceof Element && (m.target.tagName === 'SELECT' || m.target.tagName === 'OPTION' || m.target.tagName === 'OPTGROUP')) {
                        queueSync();
                        break;
                    }
                    continue;
                }

                if (m.type === 'childList') {
                    const targetIsSelect = m.target instanceof Element && (m.target.tagName === 'SELECT' || m.target.tagName === 'OPTGROUP');
                    const touchesSelect = targetIsSelect
                        || Array.from(m.addedNodes).some(isSelectNode)
                        || Array.from(m.removedNodes).some(isSelectNode);
                    if (touchesSelect) {
                        queueSync();
                        break;
                    }
                }
            }
        });
        observer.observe(document.body, {
            childList: true,
            subtree: true,
            attributes: true,
            attributeFilter: ['disabled', 'selected', 'value', 'data-tone', 'label'],
        });
    }

    function init() {
        syncAll();
        attachObserver();

        document.addEventListener('click', (e) => {
            if (!activeState) return;
            if (portal && portal.contains(e.target)) return;
            if (activeState.wrapper && activeState.wrapper.contains(e.target)) return;
            closeActive(false);
        });

        document.addEventListener('keydown', (e) => {
            if (activeState && (!activeState.searchInput || document.activeElement !== activeState.searchInput)) {
                handleKeyDown(e);
            }
        });

        window.addEventListener('scroll', () => {
            if (activeState && !activeState.isMobile) positionDesktopPopover();
        }, true);

        window.addEventListener('resize', () => {
            if (!activeState) return;
            const nowMobile = window.innerWidth <= MOBILE_BREAKPOINT;
            if (nowMobile !== activeState.isMobile) {
                const { select, wrapper, trigger, id } = activeState;
                closeActive(false);
                openFor(select, wrapper, trigger, id);
            } else if (!nowMobile) {
                positionDesktopPopover();
            }
        });

        document.addEventListener('livewire:navigating', () => {
            if (activeState) closeActive(false);
            if (observer) {
                observer.disconnect();
                observer = null;
            }
        });

        document.addEventListener('livewire:navigated', () => {
            attachObserver();
            syncAll();
        });
        if (window.Livewire && typeof window.Livewire.hook === 'function') {
            window.Livewire.hook('morph.updated', () => queueSync());
            window.Livewire.hook('commit', ({ succeed }) => {
                succeed(() => queueSync());
            });
        } else {
            document.addEventListener('livewire:init', () => {
                if (window.Livewire && typeof window.Livewire.hook === 'function') {
                    window.Livewire.hook('morph.updated', () => queueSync());
                    window.Livewire.hook('commit', ({ succeed }) => {
                        succeed(() => queueSync());
                    });
                }
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
