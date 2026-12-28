import { icon } from "./icons.js";

const cache = new Map();
let activeController = null;
let debounceTimer = null;

function esc(value) {
  return String(value ?? "")
    .replaceAll("&", "&amp;")
    .replaceAll("<", "&lt;")
    .replaceAll(">", "&gt;")
    .replaceAll('"', "&quot;")
    .replaceAll("'", "&#39;");
}

export function headerSearchMarkup(initialQuery = "") {
  const safeVal = esc(initialQuery);
  const clearHidden = initialQuery ? "" : " hidden";
  return `<div class="header-search" data-header-search>
    <div class="search header-search__box">
      ${icon("search", "icon-4")}
      <input
        type="text"
        inputmode="search"
        enterkeyhint="search"
        autocomplete="off"
        id="header-search-input"
        data-header-search-input
        placeholder="Search for fresh vegetables..."
        aria-label="Search for fresh vegetables"
        role="combobox"
        aria-autocomplete="list"
        aria-expanded="false"
        aria-controls="header-search-listbox"
        value="${safeVal}"
      >
      <button type="button" class="header-search__clear" data-header-search-clear aria-label="Clear search"${clearHidden}>×</button>
      <button type="button" class="header-search__close" data-header-search-close aria-label="Close search">Close</button>
    </div>
    <div
      id="header-search-listbox"
      class="header-search__dropdown"
      role="listbox"
      aria-label="Search suggestions"
      data-header-search-dropdown
      hidden
    ></div>
  </div>`;
}

export function headerSearchMobileTriggerMarkup() {
  return `<button type="button" class="icon-link header-search__mobile-btn" data-header-search-open aria-label="Search products">${icon("search", "icon-5")}</button>`;
}

export function mountHeaderSearch({ home = false } = {}) {
  const root = document.querySelector("[data-header-search]");
  const input = document.querySelector("[data-header-search-input]");
  const clearBtn = document.querySelector("[data-header-search-clear]");
  const closeBtn = document.querySelector("[data-header-search-close]");
  const openBtn = document.querySelector("[data-header-search-open]");
  const dropdown = document.querySelector("[data-header-search-dropdown]");
  const header = document.getElementById("site-header");
  if (!root || !input || !dropdown) return;

  let items = [];
  let activeIndex = -1;

  function syncClear() {
    if (clearBtn) clearBtn.hidden = String(input.value || "").trim() === "";
  }

  function closeDropdown() {
    dropdown.hidden = true;
    input.setAttribute("aria-expanded", "false");
    input.removeAttribute("aria-activedescendant");
    activeIndex = -1;
  }

  function openDropdown() {
    dropdown.hidden = false;
    input.setAttribute("aria-expanded", "true");
  }

  function setActive(index) {
    const opts = Array.from(dropdown.querySelectorAll('[role="option"][data-hs-url]'));
    if (!opts.length) {
      activeIndex = -1;
      input.removeAttribute("aria-activedescendant");
      return;
    }
    if (index < -1) index = opts.length - 1;
    if (index >= opts.length) index = 0;
    activeIndex = index;
    opts.forEach((el, i) => {
      const active = i === activeIndex;
      el.classList.toggle("is-active", active);
      el.setAttribute("aria-selected", active ? "true" : "false");
    });
    if (activeIndex >= 0 && opts[activeIndex]) {
      input.setAttribute("aria-activedescendant", opts[activeIndex].id);
    } else {
      input.removeAttribute("aria-activedescendant");
    }
  }

  function applyAllResults(term) {
    const q = String(term || "").trim();
    closeDropdown();
    if (header) header.classList.remove("is-search-open");
    if (home) {
      window.dispatchEvent(new CustomEvent("naati:search", { detail: { q } }));
      return;
    }
    const target = q ? `/?q=${encodeURIComponent(q)}#products` : "/#products";
    window.location.href = target;
  }

  function renderLoading(term) {
    dropdown.innerHTML = `<div class="header-search__status" role="status">Searching for “${esc(term)}”…</div>`;
    openDropdown();
  }

  function renderResults(term, rows) {
    items = Array.isArray(rows) ? rows : [];
    activeIndex = -1;
    input.removeAttribute("aria-activedescendant");

    if (!items.length) {
      dropdown.innerHTML = `<div class="header-search__empty">
        <p>No products found for ‘${esc(term)}’</p>
        <button type="button" class="header-search__reset" data-hs-clear-all>Clear search</button>
      </div>`;
      openDropdown();
      return;
    }

    const listHtml = items.map((item, idx) => {
      const sub = [item.category, item.pack].filter(Boolean).join(" · ");
      const oos = item.in_stock === false;
      const url = item.url || `/product?id=${encodeURIComponent(item.slug || item.id)}`;
      return `<a
        id="hs-opt-${idx}"
        role="option"
        aria-selected="false"
        href="${esc(url)}"
        class="header-search__item${oos ? " is-oos" : ""}"
        data-hs-url="${esc(url)}"
      >
        <img src="${esc(item.img || "")}" alt="" width="40" height="40" loading="lazy" decoding="async">
        <span class="header-search__meta">
          <span class="header-search__name">${esc(item.name)}</span>
          ${sub ? `<span class="header-search__sub">${esc(sub)}</span>` : ""}
        </span>
        <span class="header-search__price-col">
          <b>₹${esc(item.price)}</b>
          ${oos ? `<span class="header-search__oos">Out of stock</span>` : ""}
        </span>
      </a>`;
    }).join("");

    const fuzzyBanner = (window.__lastSuggestFuzzy && window.__lastSuggestSuggestion)
      ? `<div class="header-search__fuzzy">Showing results for ‘${esc(window.__lastSuggestSuggestion)}’</div>`
      : "";

    dropdown.innerHTML = `${fuzzyBanner}${listHtml}
      <button type="button" class="header-search__footer" data-hs-see-all>
        See all results for ‘${esc(term)}’
      </button>`;
    openDropdown();
  }

  function runSuggest(raw) {
    const term = String(raw || "").trim();
    if (term.length < 2) {
      closeDropdown();
      return;
    }

    const key = term.toLowerCase();
    if (cache.has(key)) {
      const cached = cache.get(key);
      window.__lastSuggestFuzzy = Boolean(cached.fuzzy);
      window.__lastSuggestSuggestion = cached.suggestion || "";
      renderResults(term, cached.data);
      return;
    }

    if (activeController) activeController.abort();
    activeController = typeof AbortController === "function" ? new AbortController() : null;
    renderLoading(term);

    fetch(`/api/storefront/search/suggest?q=${encodeURIComponent(term)}`, {
      headers: { Accept: "application/json" },
      signal: activeController ? activeController.signal : undefined,
    })
      .then((res) => {
        if (!res.ok) throw new Error("Suggest failed");
        return res.json();
      })
      .then((json) => {
        const rows = Array.isArray(json.data) ? json.data : [];
        const entry = {
          data: rows,
          fuzzy: Boolean(json.fuzzy),
          suggestion: json.suggestion || "",
        };
        cache.set(key, entry);
        if (String(input.value || "").trim().toLowerCase() === key) {
          window.__lastSuggestFuzzy = entry.fuzzy;
          window.__lastSuggestSuggestion = entry.suggestion;
          renderResults(term, rows);
        }
      })
      .catch((err) => {
        if (err && err.name === "AbortError") return;
        closeDropdown();
      });
  }

  syncClear();

  input.addEventListener("input", () => {
    syncClear();
    if (debounceTimer) window.clearTimeout(debounceTimer);
    const val = input.value;
    debounceTimer = window.setTimeout(() => runSuggest(val), 200);
  });

  input.addEventListener("keydown", (event) => {
    if (event.key === "Escape") {
      event.preventDefault();
      closeDropdown();
      if (header) header.classList.remove("is-search-open");
      return;
    }
    if (event.key === "ArrowDown") {
      if (dropdown.hidden && input.value.trim().length >= 2) {
        runSuggest(input.value);
      }
      event.preventDefault();
      setActive(activeIndex + 1);
      return;
    }
    if (event.key === "ArrowUp") {
      event.preventDefault();
      setActive(activeIndex - 1);
      return;
    }
    if (event.key === "Enter") {
      event.preventDefault();
      const opts = Array.from(dropdown.querySelectorAll('[role="option"][data-hs-url]'));
      if (!dropdown.hidden && activeIndex >= 0 && opts[activeIndex]) {
        window.location.href = opts[activeIndex].getAttribute("data-hs-url");
        return;
      }
      applyAllResults(input.value);
    }
  });

  clearBtn?.addEventListener("click", () => {
    input.value = "";
    syncClear();
    closeDropdown();
    input.focus();
    if (home) {
      window.dispatchEvent(new CustomEvent("naati:search", { detail: { q: "" } }));
    }
  });

  openBtn?.addEventListener("click", () => {
    if (header) header.classList.add("is-search-open");
    input.focus();
  });

  closeBtn?.addEventListener("click", () => {
    closeDropdown();
    if (header) header.classList.remove("is-search-open");
  });

  dropdown.addEventListener("click", (event) => {
    if (event.target.closest("[data-hs-see-all]")) {
      event.preventDefault();
      applyAllResults(input.value);
      return;
    }
    if (event.target.closest("[data-hs-clear-all]")) {
      event.preventDefault();
      input.value = "";
      syncClear();
      closeDropdown();
      input.focus();
      if (home) {
        window.dispatchEvent(new CustomEvent("naati:search", { detail: { q: "" } }));
      }
    }
  });

  document.addEventListener("click", (event) => {
    if (!root.contains(event.target) && !openBtn?.contains(event.target)) {
      closeDropdown();
    }
  });

  window.addEventListener("naati:search-sync", (event) => {
    const nextQ = String(event.detail?.q || "");
    if (document.activeElement !== input && input.value !== nextQ) {
      input.value = nextQ;
      syncClear();
    }
  });
}
