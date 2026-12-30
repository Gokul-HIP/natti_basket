/*
 * Stateless /m live search suggestions with debounce, AbortController,
 * keyboard navigation, highlighting, and recent searches in sessionStorage.
 */
(function () {
  var wrap = document.querySelector("[data-m-search-wrap]");
  var input = document.querySelector("[data-m-search-input]");
  var clearBtn = document.querySelector("[data-m-search-clear]");
  var dropdown = document.querySelector("[data-m-search-dropdown]");
  var base = (document.body.getAttribute("data-m-base") || "").replace(/\/$/, "");
  if (!wrap || !input || !dropdown || !base) return;

  var RECENT_KEY = "naati_m_recent_searches_v1";
  var MAX_RECENT = 5;
  var debounceTimer = null;
  var activeController = null;
  var requestSeq = 0;
  var activeIndex = -1;

  function esc(v) {
    return String(v == null ? "" : v)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }

  function highlight(text, term) {
    var safeText = esc(text);
    var t = String(term || "").trim();
    if (!t) return safeText;
    var escaped = t.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
    return safeText.replace(new RegExp("(" + escaped + ")", "ig"), '<mark class="m-search-hl">$1</mark>');
  }

  function getRecent() {
    try {
      var raw = window.sessionStorage.getItem(RECENT_KEY);
      var list = raw ? JSON.parse(raw) : [];
      return Array.isArray(list) ? list.slice(0, MAX_RECENT) : [];
    } catch (_) {
      return [];
    }
  }

  function saveRecent(term) {
    var q = String(term || "").trim();
    if (q.length < 2) return;
    try {
      var list = getRecent().filter(function (x) { return x.toLowerCase() !== q.toLowerCase(); });
      list.unshift(q);
      window.sessionStorage.setItem(RECENT_KEY, JSON.stringify(list.slice(0, MAX_RECENT)));
    } catch (_) {}
  }

  function syncClear() {
    if (clearBtn) clearBtn.hidden = String(input.value || "").trim() === "";
  }

  function openDropdown() {
    dropdown.hidden = false;
    input.setAttribute("aria-expanded", "true");
  }

  function closeDropdown() {
    dropdown.hidden = true;
    input.setAttribute("aria-expanded", "false");
    input.removeAttribute("aria-activedescendant");
    activeIndex = -1;
  }

  function isSearchPage() {
    var path = (window.location.pathname || "").replace(/\/$/, "");
    return /\/search$/i.test(path);
  }

  function hasQueryParam() {
    try {
      return new URLSearchParams(window.location.search || "").has("q");
    } catch (_) {
      return false;
    }
  }

  function cancelPending() {
    window.clearTimeout(debounceTimer);
    if (activeController) {
      activeController.abort();
      activeController = null;
    }
  }

  function goHome() {
    cancelPending();
    closeDropdown();
    window.location.href = base;
  }

  function goToResults(term) {
    var q = String(term || "").trim().slice(0, 64);
    if (!q) {
      goHome();
      return;
    }
    saveRecent(q);
    closeDropdown();
    window.location.href = base + "/search?q=" + encodeURIComponent(q);
  }

  function renderRecent() {
    var list = getRecent();
    if (!list.length) {
      closeDropdown();
      return;
    }
    var html = '<div class="m-search-section">Recent searches</div>';
    html += list.map(function (q, i) {
      return '<a id="m-hs-opt-' + i + '" role="option" aria-selected="false" class="m-search-item m-search-recent" href="' +
        esc(base + "/search?q=" + encodeURIComponent(q)) + '" data-m-hs-term="' + esc(q) + '">' +
        '<span class="m-search-meta"><span class="m-search-name">' + esc(q) + '</span></span></a>';
    }).join("");
    dropdown.innerHTML = html;
    openDropdown();
  }

  function renderLoading(term) {
    dropdown.innerHTML = '<div class="m-search-status" role="status">Searching for “' + esc(term) + '”…</div>';
    openDropdown();
  }

  function renderError(term) {
    dropdown.innerHTML = '<div class="m-search-status">' +
      '<p>Could not load suggestions.</p>' +
      '<button type="button" class="m-search-retry" data-m-hs-retry="' + esc(term) + '">Retry</button>' +
      '</div>';
    openDropdown();
  }

  function renderResults(term, payload) {
    var rows = Array.isArray(payload && payload.data) ? payload.data : [];
    activeIndex = -1;
    input.removeAttribute("aria-activedescendant");

    if (!rows.length) {
      dropdown.innerHTML = '<div class="m-search-empty">' +
        '<p>No products found for ‘' + esc(term) + '’</p>' +
        '<a href="' + esc(base) + '" class="m-search-retry">Browse categories</a>' +
        '</div>';
      openDropdown();
      return;
    }

    var note = payload && payload.fuzzy && payload.suggestion
      ? '<div class="m-search-section">Showing closest matches for “' + esc(payload.suggestion) + '”</div>'
      : '';

    var listHtml = rows.map(function (item, idx) {
      var sub = [item.category, item.pack].filter(Boolean).join(" · ");
      var oos = item.in_stock === false;
      var href = item.url || (base + "/search?q=" + encodeURIComponent(item.name));
      return '<a id="m-hs-opt-' + idx + '" role="option" aria-selected="false" href="' + esc(href) +
        '" class="m-search-item' + (oos ? ' is-oos' : '') + '" data-m-hs-url="' + esc(href) + '">' +
        '<img src="' + esc(item.img || '') + '" alt="" width="40" height="40" loading="lazy" decoding="async">' +
        '<span class="m-search-meta">' +
          '<span class="m-search-name">' + highlight(item.name, term) + '</span>' +
          (sub ? '<span class="m-search-sub">' + esc(sub) + '</span>' : '') +
        '</span>' +
        '<span class="m-search-price">' +
          '<b>₹' + esc(item.price) + '</b>' +
          (oos ? '<span class="m-search-oos">Out of stock</span>' : '') +
        '</span></a>';
    }).join("");

    var footer = '<a class="m-search-footer" href="' + esc(base + "/search?q=" + encodeURIComponent(term)) +
      '" data-m-hs-term="' + esc(term) + '">See all results for ‘' + esc(term) + '’</a>';

    dropdown.innerHTML = note + listHtml + footer;
    openDropdown();
  }

  function fetchSuggestions(rawTerm) {
    var term = String(rawTerm || "").trim().slice(0, 64);
    if (term.length < 2) {
      renderRecent();
      return;
    }

    if (activeController) {
      activeController.abort();
      activeController = null;
    }

    var seq = ++requestSeq;
    activeController = new AbortController();
    renderLoading(term);

    fetch(base + "/api/search?q=" + encodeURIComponent(term), {
      headers: { Accept: "application/json" },
      signal: activeController.signal,
    })
      .then(function (res) {
        if (!res.ok) throw new Error("HTTP " + res.status);
        return res.json();
      })
      .then(function (json) {
        if (seq !== requestSeq) return;
        renderResults(term, json);
      })
      .catch(function (err) {
        if (err && err.name === "AbortError") return;
        if (seq !== requestSeq) return;
        renderError(term);
      });
  }

  function setActive(index) {
    var opts = Array.prototype.slice.call(dropdown.querySelectorAll('[role="option"]'));
    if (!opts.length) {
      activeIndex = -1;
      input.removeAttribute("aria-activedescendant");
      return;
    }
    if (index < -1) index = opts.length - 1;
    if (index >= opts.length) index = 0;
    activeIndex = index;
    opts.forEach(function (el, i) {
      var active = i === activeIndex;
      el.classList.toggle("is-active", active);
      el.setAttribute("aria-selected", active ? "true" : "false");
    });
    if (activeIndex >= 0 && opts[activeIndex]) {
      input.setAttribute("aria-activedescendant", opts[activeIndex].id);
    } else {
      input.removeAttribute("aria-activedescendant");
    }
  }

  input.addEventListener("input", function () {
    syncClear();
    window.clearTimeout(debounceTimer);
    var val = String(input.value || "").trim();
    if (val === "" && (isSearchPage() || hasQueryParam())) {
      if (activeController) {
        activeController.abort();
        activeController = null;
      }
      closeDropdown();
      debounceTimer = window.setTimeout(function () {
        if (String(input.value || "").trim() === "") {
          goHome();
        }
      }, 300);
      return;
    }
    if (val.length < 2) {
      if (activeController) activeController.abort();
      renderRecent();
      return;
    }
    debounceTimer = window.setTimeout(function () {
      fetchSuggestions(val);
    }, 200);
  });

  input.addEventListener("focus", function () {
    var val = String(input.value || "").trim();
    if (val.length >= 2) {
      fetchSuggestions(val);
    } else {
      renderRecent();
    }
  });

  input.addEventListener("keydown", function (e) {
    if (e.key === "ArrowDown") {
      e.preventDefault();
      setActive(activeIndex + 1);
    } else if (e.key === "ArrowUp") {
      e.preventDefault();
      setActive(activeIndex - 1);
    } else if (e.key === "Escape") {
      closeDropdown();
    } else if (e.key === "Enter") {
      e.preventDefault();
      var opts = dropdown.querySelectorAll('[role="option"]');
      if (activeIndex >= 0 && opts[activeIndex]) {
        var href = opts[activeIndex].getAttribute("href");
        if (href) {
          saveRecent(input.value);
          window.location.href = href;
          return;
        }
      }
      goToResults(input.value);
    }
  });

  if (clearBtn) {
    clearBtn.addEventListener("click", function () {
      input.value = "";
      syncClear();
      cancelPending();
      closeDropdown();
      if (isSearchPage() || hasQueryParam()) {
        goHome();
        return;
      }
      input.focus();
      renderRecent();
    });
  }

  dropdown.addEventListener("click", function (e) {
    var retry = e.target.closest("[data-m-hs-retry]");
    if (retry && retry.tagName === "BUTTON") {
      fetchSuggestions(retry.getAttribute("data-m-hs-retry") || input.value);
      return;
    }
    var termEl = e.target.closest("[data-m-hs-term]");
    if (termEl) {
      saveRecent(termEl.getAttribute("data-m-hs-term"));
    }
  });

  document.addEventListener("click", function (e) {
    if (!wrap.contains(e.target)) {
      closeDropdown();
    }
  });

  syncClear();
})();
