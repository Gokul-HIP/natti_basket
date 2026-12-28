(function () {
  'use strict';

  var MOBILE_MQ = '(max-width: 640px)';
  var SEARCH_THRESHOLD = 8;
  var instances = new WeakMap();
  var openInstance = null;
  var uidCounter = 0;

  function isMobile() {
    return window.matchMedia && window.matchMedia(MOBILE_MQ).matches;
  }

  function reducedMotion() {
    return window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  }

  function getLabelText(select) {
    if (select.id) {
      var lbl = document.querySelector('label[for="' + select.id + '"]');
      if (lbl) return lbl.textContent.replace(/\s*\*\s*$/, '').trim();
    }
    return select.getAttribute('aria-label') || 'Select an option';
  }

  function getSelectedOption(select) {
    var idx = select.selectedIndex;
    if (idx >= 0 && select.options[idx]) return select.options[idx];
    return select.options[0] || null;
  }

  function closeOpen(returnFocus) {
    if (!openInstance) return;
    openInstance.close(Boolean(returnFocus));
  }

  function enhanceSelect(select) {
    if (!select || instances.has(select) || select.hasAttribute('data-m-select-native')) {
      return;
    }

    uidCounter += 1;
    var listId = 'm-select-listbox-' + uidCounter;
    var triggerId = 'm-select-trigger-' + uidCounter;

    // Hide native select visually while preserving form submission & DOM state
    select.classList.add('m-select-native');
    select.setAttribute('tabindex', '-1');
    select.setAttribute('aria-hidden', 'true');

    var wrap = document.createElement('div');
    wrap.className = 'm-select';
    select.parentNode.insertBefore(wrap, select);
    wrap.appendChild(select);

    var trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.id = triggerId;
    trigger.className = 'm-select__trigger';
    trigger.setAttribute('aria-haspopup', 'listbox');
    trigger.setAttribute('aria-expanded', 'false');
    trigger.setAttribute('aria-controls', listId);
    trigger.setAttribute('data-m-select-trigger', select.name || select.id || String(uidCounter));

    var valueSpan = document.createElement('span');
    valueSpan.className = 'm-select__value';
    var chevron = document.createElement('span');
    chevron.className = 'm-select__chevron';
    chevron.setAttribute('aria-hidden', 'true');
    chevron.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>';

    trigger.appendChild(valueSpan);
    trigger.appendChild(chevron);
    wrap.appendChild(trigger);

    var portal = null;
    var panel = null;
    var listbox = null;
    var searchInput = null;
    var activeIndex = -1;
    var isLoading = false;
    var isOpen = false;
    var typeBuffer = '';
    var typeTimer = null;
    var closeTimer = null;

    function syncTrigger() {
      var opt = getSelectedOption(select);
      var text = isLoading ? 'Loading…' : (opt ? opt.textContent : '');
      var isPlaceholder = !isLoading && (!opt || opt.value === '');
      valueSpan.textContent = text;
      trigger.classList.toggle('is-placeholder', isPlaceholder);
      trigger.classList.toggle('is-loading', isLoading);
      trigger.disabled = Boolean(select.disabled) || isLoading;
      wrap.classList.toggle('is-disabled', trigger.disabled);
    }

    function getVisibleOptions() {
      if (!listbox) return [];
      return Array.prototype.slice.call(listbox.querySelectorAll('[role="option"]:not([hidden])'));
    }

    function setActiveOption(index) {
      var opts = getVisibleOptions();
      if (!opts.length) {
        activeIndex = -1;
        return;
      }
      if (index < 0) index = 0;
      if (index >= opts.length) index = opts.length - 1;
      activeIndex = index;
      opts.forEach(function (el, i) {
        var active = i === activeIndex;
        el.classList.toggle('is-active', active);
        if (active) {
          el.scrollIntoView({ block: 'nearest' });
        }
      });
    }

    function buildOptions(filterText) {
      if (!listbox) return;
      listbox.innerHTML = '';
      var q = String(filterText || '').trim().toLowerCase();
      var options = Array.prototype.slice.call(select.options);
      var selectedValue = select.value;
      var shown = 0;

      options.forEach(function (opt, idx) {
        var label = opt.textContent || '';
        var match = q === '' || label.toLowerCase().indexOf(q) !== -1;
        if (!match) return;

        var li = document.createElement('div');
        li.setAttribute('role', 'option');
        li.setAttribute('data-value', opt.value);
        li.setAttribute('data-index', String(idx));
        var isSel = opt.value === selectedValue && (opt.value !== '' || select.selectedIndex === idx);
        li.setAttribute('aria-selected', isSel ? 'true' : 'false');
        li.className = 'm-select__option' + (isSel ? ' is-selected' : '');
        if (opt.disabled) {
          li.setAttribute('aria-disabled', 'true');
          li.classList.add('is-disabled');
        }

        var textSpan = document.createElement('span');
        textSpan.className = 'm-select__option-label';
        textSpan.textContent = label;
        li.appendChild(textSpan);

        var checkSpan = document.createElement('span');
        checkSpan.className = 'm-select__option-check';
        checkSpan.setAttribute('aria-hidden', 'true');
        checkSpan.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>';
        li.appendChild(checkSpan);

        li.addEventListener('click', function () {
          if (opt.disabled) return;
          chooseValue(opt.value, idx);
        });

        listbox.appendChild(li);
        shown += 1;
      });

      if (shown === 0) {
        var empty = document.createElement('div');
        empty.className = 'm-select__empty';
        empty.textContent = 'No matching options';
        listbox.appendChild(empty);
      }

      var opts = getVisibleOptions();
      var selIdx = opts.findIndex(function (el) {
        return el.getAttribute('aria-selected') === 'true';
      });
      setActiveOption(selIdx >= 0 ? selIdx : 0);
    }

    function chooseValue(value, idx) {
      var changed = select.value !== value || select.selectedIndex !== idx;
      select.selectedIndex = idx;
      select.value = value;
      syncTrigger();
      close(true);
      if (changed) {
        var evt = new Event('change', { bubbles: true });
        select.dispatchEvent(evt);
      }
    }

    function positionDesktopPanel() {
      if (!panel || isMobile()) return;
      var rect = trigger.getBoundingClientRect();
      var vh = window.innerHeight || document.documentElement.clientHeight;
      var vw = window.innerWidth || document.documentElement.clientWidth;
      var gap = 6;
      var maxH = Math.min(320, Math.max(160, vh - 32));
      var spaceBelow = vh - rect.bottom - gap - 12;
      var spaceAbove = rect.top - gap - 12;
      var flipUp = spaceBelow < 200 && spaceAbove > spaceBelow;
      var width = Math.max(rect.width, 180);
      var left = Math.max(8, Math.min(rect.left, vw - width - 8));

      panel.style.left = left + 'px';
      panel.style.width = width + 'px';
      panel.style.maxHeight = Math.min(maxH, flipUp ? spaceAbove : spaceBelow) + 'px';

      if (flipUp) {
        panel.style.top = 'auto';
        panel.style.bottom = (vh - rect.top + gap) + 'px';
        panel.classList.add('is-flipped');
      } else {
        panel.style.bottom = 'auto';
        panel.style.top = (rect.bottom + gap) + 'px';
        panel.classList.remove('is-flipped');
      }
    }

    function onDocKeydown(e) {
      if (!isOpen) return;
      var key = e.key;
      var opts = getVisibleOptions();

      if (key === 'Escape') {
        e.preventDefault();
        close(true);
        return;
      }
      if (key === 'ArrowDown') {
        e.preventDefault();
        setActiveOption(activeIndex + 1);
        return;
      }
      if (key === 'ArrowUp') {
        e.preventDefault();
        setActiveOption(activeIndex - 1);
        return;
      }
      if (key === 'Home') {
        if (document.activeElement !== searchInput) {
          e.preventDefault();
          setActiveOption(0);
        }
        return;
      }
      if (key === 'End') {
        if (document.activeElement !== searchInput) {
          e.preventDefault();
          setActiveOption(opts.length - 1);
        }
        return;
      }
      if (key === 'Enter' || (key === ' ' && document.activeElement !== searchInput)) {
        e.preventDefault();
        if (opts[activeIndex]) {
          opts[activeIndex].click();
        }
        return;
      }
      if (key === 'Tab') {
        close(false);
        return;
      }
      // Type-ahead when not typing in search input
      if (document.activeElement !== searchInput && key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
        typeBuffer += key.toLowerCase();
        window.clearTimeout(typeTimer);
        typeTimer = window.setTimeout(function () { typeBuffer = ''; }, 500);
        var matchIdx = opts.findIndex(function (el) {
          return (el.textContent || '').trim().toLowerCase().indexOf(typeBuffer) === 0;
        });
        if (matchIdx >= 0) setActiveOption(matchIdx);
      }
    }

    function onDocPointerDown(e) {
      if (!isOpen) return;
      if (portal && portal.contains(e.target)) return;
      if (wrap.contains(e.target)) return;
      close(false);
    }

    function onReposition() {
      if (isOpen && !isMobile()) {
        positionDesktopPanel();
      }
    }

    function open() {
      if (trigger.disabled || isOpen) return;
      if (openInstance && openInstance !== api) {
        openInstance.close(false);
      }
      if (closeTimer) {
        window.clearTimeout(closeTimer);
        closeTimer = null;
      }

      isOpen = true;
      openInstance = api;
      trigger.setAttribute('aria-expanded', 'true');
      wrap.classList.add('is-open');

      var mobile = isMobile();
      var useSearch = select.options.length > SEARCH_THRESHOLD;

      portal = document.createElement('div');
      portal.className = mobile ? 'bsheet m-select-sheet' : 'm-select-portal';

      if (mobile) {
        var backdrop = document.createElement('div');
        backdrop.className = 'bsheet__backdrop';
        backdrop.addEventListener('click', function () { close(true); });
        portal.appendChild(backdrop);

        panel = document.createElement('div');
        panel.className = 'bsheet__panel m-select-sheet__panel';
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-modal', 'true');
        panel.setAttribute('aria-label', getLabelText(select));

        var head = document.createElement('div');
        head.className = 'bsheet__head';
        var grab = document.createElement('span');
        grab.className = 'bsheet__grab';
        grab.setAttribute('aria-hidden', 'true');
        var heading = document.createElement('h2');
        heading.textContent = getLabelText(select);
        var closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'bsheet__close';
        closeBtn.setAttribute('aria-label', 'Close');
        closeBtn.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>';
        closeBtn.addEventListener('click', function () { close(true); });
        head.appendChild(grab);
        head.appendChild(heading);
        head.appendChild(closeBtn);
        panel.appendChild(head);
        document.body.style.overflow = 'hidden';
      } else {
        panel = document.createElement('div');
        panel.className = 'm-select__panel';
      }

      if (useSearch) {
        var searchWrap = document.createElement('div');
        searchWrap.className = 'm-select__search';
        searchInput = document.createElement('input');
        searchInput.type = 'text';
        searchInput.placeholder = 'Search…';
        searchInput.setAttribute('aria-label', 'Filter options');
        searchInput.autocomplete = 'off';
        searchInput.addEventListener('input', function () {
          buildOptions(searchInput.value);
        });
        searchWrap.appendChild(searchInput);
        panel.appendChild(searchWrap);
      } else {
        searchInput = null;
      }

      listbox = document.createElement('div');
      listbox.id = listId;
      listbox.className = mobile ? 'bsheet__list m-select__list' : 'm-select__list';
      listbox.setAttribute('role', 'listbox');
      listbox.setAttribute('aria-label', getLabelText(select));
      panel.appendChild(listbox);

      portal.appendChild(panel);
      document.body.appendChild(portal);

      buildOptions('');
      if (!mobile) {
        positionDesktopPanel();
      }

      document.addEventListener('keydown', onDocKeydown);
      document.addEventListener('mousedown', onDocPointerDown, true);
      window.addEventListener('resize', onReposition);
      window.addEventListener('scroll', onReposition, true);

      if (searchInput && !mobile) {
        searchInput.focus();
      } else {
        panel.setAttribute('tabindex', '-1');
        panel.focus({ preventScroll: true });
      }
    }

    function destroyPortal(returnFocus) {
      if (portal && portal.parentNode) {
        portal.parentNode.removeChild(portal);
      }
      portal = null;
      panel = null;
      listbox = null;
      searchInput = null;
      document.body.style.overflow = '';
      if (returnFocus && typeof trigger.focus === 'function') {
        trigger.focus();
      }
    }

    function close(returnFocus) {
      if (!isOpen) return;
      isOpen = false;
      if (openInstance === api) openInstance = null;
      trigger.setAttribute('aria-expanded', 'false');
      wrap.classList.remove('is-open');

      document.removeEventListener('keydown', onDocKeydown);
      document.removeEventListener('mousedown', onDocPointerDown, true);
      window.removeEventListener('resize', onReposition);
      window.removeEventListener('scroll', onReposition, true);

      if (portal && portal.classList.contains('bsheet') && !reducedMotion()) {
        portal.classList.add('is-closing');
        closeTimer = window.setTimeout(function () {
          closeTimer = null;
          destroyPortal(returnFocus);
        }, 250);
      } else {
        destroyPortal(returnFocus);
      }
    }

    trigger.addEventListener('click', function () {
      if (isOpen) {
        close(true);
      } else {
        open();
      }
    });

    trigger.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === 'Enter' || e.key === ' ') {
        if (!isOpen) {
          e.preventDefault();
          open();
        }
      }
    });

    select.addEventListener('change', function () {
      syncTrigger();
      if (isOpen && listbox) {
        buildOptions(searchInput ? searchInput.value : '');
      }
    });

    var observer = new MutationObserver(function () {
      syncTrigger();
      if (isOpen && listbox) {
        buildOptions(searchInput ? searchInput.value : '');
      }
    });
    observer.observe(select, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled', 'selected'] });

    var api = {
      refresh: function () {
        syncTrigger();
        if (isOpen && listbox) {
          buildOptions(searchInput ? searchInput.value : '');
        }
      },
      setLoading: function (loading) {
        isLoading = Boolean(loading);
        syncTrigger();
      },
      close: close
    };

    instances.set(select, api);
    syncTrigger();
  }

  function initAll() {
    document.querySelectorAll('select').forEach(enhanceSelect);
  }

  window.mSelectRefresh = function (selectEl, loading) {
    if (!selectEl) return;
    if (!instances.has(selectEl)) enhanceSelect(selectEl);
    var inst = instances.get(selectEl);
    if (!inst) return;
    if (loading !== undefined) inst.setLoading(loading);
    inst.refresh();
  };

  window.mSelectInit = initAll;

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAll);
  } else {
    initAll();
  }
})();
