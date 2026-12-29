import { getDefaultAddress } from "./addresses.js";
import { cartCount, maybeMergeGuestCart, refreshAuthCartStatus } from "./cart.js";
import { headerSearchMarkup, headerSearchMobileTriggerMarkup, mountHeaderSearch } from "./header-search.js";
import { HOME_NAV, categoryFromHash, categoryFromSectionId } from "./home-nav.js";
import { icon } from "./icons.js";
import { subscribeStore } from "./store.js";
import { wishlistCount } from "./wishlist.js";

function escapeHtml(value) {
  return String(value)
    .replaceAll("&", "&amp;")
    .replaceAll("<", "&lt;")
    .replaceAll(">", "&gt;")
    .replaceAll('"', "&quot;");
}

function serverDefaultAddress() {
  const node = document.querySelector("[data-delivery-address-livewire]");
  if (!node) {
    return undefined;
  }
  if (node.dataset.hasDefault !== "1") {
    return null;
  }
  return {
    area: node.dataset.area || "",
    pin: node.dataset.pin || "",
  };
}

function deliverInner(address) {
  if (!address) {
    return {
      label: "Add delivery address",
      html: `<b class="truncate">Add delivery address</b>`,
    };
  }
  const place = `${address.area}, ${address.pin}`;
  return {
    label: `Deliver to ${place}. Manage addresses`,
    html: `<span class="truncate">Deliver to: <b>${escapeHtml(place)}</b></span>`,
  };
}

function deliverLink(className, address) {
  const state = deliverInner(address);
  return `<a class="deliver-to ${className}" href="/address" data-deliver-link aria-label="${escapeHtml(state.label)}">${icon("map-pin", "icon-3")}<span data-deliver-label>${state.html}</span></a>`;
}

function accountActionHtml() {
  const template = document.getElementById("site-header-account-action");
  if (template) {
    return template.innerHTML.trim();
  }

  const header = document.getElementById("site-header");
  const authenticated = header?.dataset.authenticated === "1";
  if (authenticated) {
    return `<a class="avatar-link" href="/profile" aria-label="My profile" data-testid="header-profile">A</a>`;
  }

  return `<a class="btn btn-primary btn-sm header-signin" href="/login" data-testid="header-signin">Sign In</a>`;
}

function brandInfo() {
  const b = (typeof window !== "undefined" && window.NAATI_BRAND) || {};
  return { name: b.name || "Naati Fresh", logoUrl: b.logoUrl || null };
}

/** Nav items tied to a feature (e.g. blog) render only when the server flag says the feature is on. */
function featureEnabledFor(item) {
  if (!item.feature) return true;
  const features = (typeof window !== "undefined" && window.NAATI_FEATURES) || {};
  return features[item.feature] === true;
}

function headerHtml(home, address, { nav: showNav = false, activeNav = null } = {}) {
  const initialQ = typeof window !== "undefined" ? (new URLSearchParams(window.location.search).get("q") || "") : "";
  const search = headerSearchMarkup(initialQ);
  const mobileSearchBtn = headerSearchMobileTriggerMarkup();
  const nav = home || showNav
    ? `<nav class="site-header__inner category-nav" aria-label="Product categories" data-testid="header-category-nav">${HOME_NAV.filter(featureEnabledFor).map(
        (item) => {
          // Link-type items (e.g. Latest Blog) open their own page and never scroll a home section.
          const href = item.href || (item.hash ? `/#${item.hash}` : "/");
          const sectionAttrs = item.href
            ? ""
            : ` data-section="${escapeHtml(item.sectionId)}" data-hash="${escapeHtml(item.hash)}"`;
          const current = !home && activeNav === item.name ? ' aria-current="page"' : "";
          return `<a href="${href}" data-nav="${escapeHtml(item.name)}"${sectionAttrs}${current} data-testid="nav-category-${escapeHtml(item.name)}">${escapeHtml(item.name)}</a>`;
        },
      ).join("")}</nav>`
    : "";

  const brand = brandInfo();
  const logoInner = brand.logoUrl
    ? `<img src="${escapeHtml(brand.logoUrl)}" alt="${escapeHtml(brand.name)}" class="logo__img" width="92" height="46" fetchpriority="high">`
    : `${icon("leaf", "icon-5")} ${escapeHtml(brand.name.toUpperCase())}`;

  return `<div class="site-header__inner site-header__bar">
      <a class="logo" href="/" data-brand-logo-target>${logoInner}</a>
      ${deliverLink("deliver-to--desktop", address)}
      ${search}
      <div class="header-actions">
        ${mobileSearchBtn}
        <span data-wishlist-indicator-host></span>
        <a class="icon-link" href="/wishlist" aria-label="My wishlist" data-testid="wishlist-count" data-count-link="wishlist" data-wishlist-fallback="1">${icon("heart", "icon-5")}</a>
        <a class="icon-link" href="/cart" aria-label="Open basket" data-testid="cart-count" data-count-link="cart">${icon("shopping-basket", "icon-5")}</a>
        ${accountActionHtml()}
      </div>
    </div>
    <div class="site-header__inner site-header__mobile-deliver">${deliverLink("", address)}</div>
    ${nav}`;
}

function footerHtml() {
  const brand = brandInfo();
  const links = ["About Us", "Contact", "FAQs", "Privacy Policy", "Terms"]
    .map((label) => `<li>${label}</li>`)
    .join("");
  return `<div class="wrap site-footer__grid">
      <div>
        <p class="site-footer__brand">${escapeHtml(brand.name.toUpperCase())}</p>
        <p class="site-footer__blurb">Farm-fresh, authentic, and traceable Indian produce harvested daily and delivered with care to your kitchen.</p>
      </div>
      <div>
        <h2>Quick Links</h2>
        <ul class="site-footer__links">${links}</ul>
      </div>
      <div>
        <h2>Connect With Us</h2>
        <div class="site-footer__social">${icon("share-2", "icon-5")}${icon("mail", "icon-5")}</div>
        <p class="site-footer__copy">© 2025 ${escapeHtml(brand.name.toUpperCase())}. All rights reserved.</p>
      </div>
    </div>`;
}

function setCount(link, count) {
  if (!link) return;
  let badge = link.querySelector(".icon-count");
  if (count > 0) {
    if (!badge) {
      badge = document.createElement("span");
      badge.className = "icon-count";
      link.append(badge);
    }
    badge.textContent = String(count);
    badge.hidden = false;
  } else if (badge) {
    badge.textContent = "0";
    badge.hidden = true;
  }
}

function paintDeliver(address) {
  const state = deliverInner(address);
  document.querySelectorAll("[data-deliver-link]").forEach((link) => {
    link.setAttribute("aria-label", state.label);
    const slot = link.querySelector("[data-deliver-label]");
    if (slot) slot.innerHTML = state.html;
  });
}

export function mountWishlistIndicator() {
  const header = document.getElementById("site-header");
  if (!header) {
    return;
  }

  // Already relocated into the chrome actions row.
  if (header.querySelector("[data-wishlist-livewire]")) {
    document.querySelectorAll("[data-wishlist-fallback]").forEach((node) => node.remove());
    header.querySelector("[data-wishlist-indicator-host]")?.remove();
    return;
  }

  const host = header.querySelector("[data-wishlist-indicator-host]");
  if (!host) {
    return;
  }

  const source = document.getElementById("wishlist-indicator-source");
  const live =
    document.querySelector("#wishlist-indicator-source [data-wishlist-livewire]") ||
    source?.querySelector("[wire\\:id]");

  if (live) {
    const fallback = header.querySelector("[data-wishlist-fallback]");
    if (fallback) {
      fallback.replaceWith(live);
      host.remove();
    } else {
      host.replaceWith(live);
    }
    source?.remove();
    document.querySelectorAll("[data-wishlist-fallback]").forEach((node) => node.remove());
    return;
  }

  // Guests / missing Livewire mount: keep the fallback heart link.
  const fallback = header.querySelector("[data-wishlist-fallback]");
  if (fallback) {
    host.replaceWith(fallback);
  } else {
    host.remove();
  }
}

function resolveDeliverAddress() {
  const server = serverDefaultAddress();
  // `undefined` means no Livewire indicator (guest); fall back to legacy localStorage for guests only.
  if (server !== undefined) {
    return server;
  }
  return getDefaultAddress();
}

function paintCounts() {
  const wishLink = document.querySelector('[data-count-link="wishlist"]');
  // Livewire owns authenticated wishlist badges; do not overwrite them from JS cache.
  if (wishLink && !wishLink.matches("[data-wishlist-livewire]") && !wishLink.closest("[wire\\:id]")) {
    setCount(wishLink, wishlistCount());
  }
  setCount(document.querySelector('[data-count-link="cart"]'), cartCount());
  paintDeliver(resolveDeliverAddress());
}

function setActiveCategory(name) {
  document.querySelectorAll("[data-nav]").forEach((link) => {
    if (link.dataset.nav === name) link.setAttribute("aria-current", "page");
    else link.removeAttribute("aria-current");
  });
}

function bindCategoryNav() {
  const nav = document.querySelector("[data-testid='header-category-nav']");
  if (!nav) return;
  setActiveCategory(categoryFromHash(window.location.hash));
  nav.addEventListener("click", (event) => {
    const link = event.target.closest("[data-nav]");
    if (!link) return;
    const section = document.getElementById(link.dataset.section || "");
    if (!section) return;
    event.preventDefault();
    setActiveCategory(link.dataset.nav);
    section.scrollIntoView({ behavior: "smooth", block: "start" });
    const hash = link.dataset.hash || "";
    const next = `${window.location.pathname}${window.location.search}${hash ? `#${hash}` : ""}`;
    window.history.replaceState(null, "", next);
    window.dispatchEvent(new CustomEvent("naati:hash"));
  });
}

function bindScrollSpy() {
  if (typeof IntersectionObserver === "undefined") return;
  const ids = [...new Set(HOME_NAV.map((item) => item.sectionId).filter(Boolean))];
  const elements = ids.map((id) => document.getElementById(id)).filter(Boolean);
  if (elements.length === 0) return;
  const visible = new Map();
  const observer = new IntersectionObserver(
    (entries) => {
      for (const entry of entries) {
        if (entry.isIntersecting) visible.set(entry.target.id, entry.intersectionRatio);
        else visible.delete(entry.target.id);
      }
      let bestId = null;
      let bestRatio = 0;
      for (const [id, ratio] of visible) {
        if (ratio >= bestRatio) {
          bestRatio = ratio;
          bestId = id;
        }
      }
      if (!bestId) return;
      setActiveCategory(categoryFromSectionId(bestId, window.location.hash));
    },
    { rootMargin: "-25% 0px -55% 0px", threshold: [0.1, 0.25, 0.5, 0.75] },
  );
  elements.forEach((el) => observer.observe(el));
}

/**
 * Fill #site-header and #site-footer.
 * home: true adds the search field, category chips, and scroll-spy.
 * nav: true shows the category chips on a non-home page; activeNav marks the current chip.
 */
export function mountChrome({ home = false, nav = false, activeNav = null } = {}) {
  const header = document.getElementById("site-header");
  const footer = document.getElementById("site-footer");
  const address = resolveDeliverAddress();
  if (header) {
    header.classList.add("site-header");
    if (home) header.classList.add("site-header--home");
    const isSsr = header.dataset.ssr === "1" && header.querySelector(".site-header__bar");
    if (!isSsr) {
      header.innerHTML = headerHtml(home, address, { nav, activeNav });
    } else if ((home || nav) && !header.querySelector(".category-nav")) {
      const navHtml = HOME_NAV.filter(featureEnabledFor).map((item) => {
        const href = item.href || (item.hash ? `/#${item.hash}` : "/");
        const sectionAttrs = item.href
          ? ""
          : ` data-section="${escapeHtml(item.sectionId)}" data-hash="${escapeHtml(item.hash)}"`;
        const current = !home && activeNav === item.name ? ' aria-current="page"' : "";
        return `<a href="${href}" data-nav="${escapeHtml(item.name)}"${sectionAttrs}${current} data-testid="nav-category-${escapeHtml(item.name)}">${escapeHtml(item.name)}</a>`;
      }).join("");
      header.insertAdjacentHTML("beforeend", `<nav class="site-header__inner category-nav" aria-label="Product categories" data-testid="header-category-nav">${navHtml}</nav>`);
    }
    mountWishlistIndicator();
    if (home) {
      bindCategoryNav();
      bindScrollSpy();
    }
    window.dispatchEvent(new CustomEvent("naati:header-mounted"));
    mountHeaderSearch({ home });
  }
  if (footer) {
    footer.classList.add("site-footer");
    footer.innerHTML = footerHtml();
  }
  paintCounts();
  subscribeStore(paintCounts);
  maybeMergeGuestCart()
    .then((merged) => (merged ? merged : refreshAuthCartStatus()))
    .catch(() => {})
    .finally(() => paintCounts());

  if (!window.__naatiWishlistChromeBound) {
    window.__naatiWishlistChromeBound = true;
    const onMorphUpdated = () => {
      mountWishlistIndicator();
      paintCounts();
    };
    document.addEventListener("livewire:morph.updated", onMorphUpdated);
    const bindMorphHook = () => {
      if (window.__naatiChromeMorphHooked || !window.Livewire?.hook) {
        return;
      }
      window.__naatiChromeMorphHooked = true;
      window.Livewire.hook("morph.updated", onMorphUpdated);
    };
    document.addEventListener("livewire:init", bindMorphHook);
    bindMorphHook();
    const bindDeliveryPaint = () => {
      if (window.__naatiDeliveryPaintBound || !window.Livewire?.on) {
        return;
      }
      window.__naatiDeliveryPaintBound = true;
      window.Livewire.on("delivery-address-updated", (...args) => {
        const payload = args.length === 1 ? args[0] : Object.assign({}, ...args.filter((arg) => arg && typeof arg === "object"));
        const detail = Array.isArray(payload) ? payload[0] || {} : payload || {};
        if (Object.prototype.hasOwnProperty.call(detail, "hasDefault") || Object.prototype.hasOwnProperty.call(detail, "has_default")) {
          const hasDefault = Boolean(detail.hasDefault ?? detail.has_default);
          paintDeliver(hasDefault ? { area: detail.area || "", pin: detail.pin || "" } : null);
          return;
        }
        setTimeout(() => paintCounts(), 0);
      });
    };
    document.addEventListener("livewire:init", bindDeliveryPaint);
    bindDeliveryPaint();
  }
}
