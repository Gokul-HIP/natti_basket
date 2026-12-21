import { escapeHtml } from "../data/products.js";
import { fillIcons, icon } from "../icons.js";
import { mountChrome } from "../layout.js";

const unavailable = {
  invoices: "Farm Invoices & Ledger",
  privacy: "Privacy & Produce Terms",
  certificate: "The hub inspection certificate",
  map: "The harvest traceability map",
};

function renderNotice(feature) {
  const container = document.getElementById("profile-notice");
  if (!container) return;

  const brandName = window.NAATI_BRAND?.name || "Naati Fresh";
  const title = `${feature} isn't available yet.`;
  const body = `This part of ${brandName} is still being built, so there's nothing to open here.`;

  container.innerHTML = `<div class="status-banner status-banner--info" role="status" aria-live="polite">
    ${icon("info", "icon-5 text-primary")}
    <p><b>${escapeHtml(title)}</b> <span class="muted">${escapeHtml(body)}</span></p>
    <button type="button" data-dismiss aria-label="Dismiss message">${icon("x", "icon-4")}</button>
  </div>`;
  fillIcons(container);
  container.scrollIntoView({ behavior: "smooth", block: "center" });
}

function hydrateIcons(root = document.querySelector(".profile-shell")) {
  if (!root) return;
  fillIcons(root);
}

function init() {
  mountChrome({ home: false });
  // Icons repainted after Livewire morphs are handled by the shared observer in icons.js.
  hydrateIcons();

  if (window.__naatiProfileClickBound) {
    return;
  }
  window.__naatiProfileClickBound = true;

  const shell = document.querySelector(".profile-shell");
  if (!shell) return;

  shell.addEventListener("click", (event) => {
    if (event.target.closest("[data-dismiss]")) {
      const container = document.getElementById("profile-notice");
      if (container) container.innerHTML = "";
      return;
    }

    const nav = event.target.closest("[data-nav='profile']");
    if (nav) {
      document.getElementById("personal")?.scrollIntoView({ behavior: "smooth" });
      return;
    }

    const navLink = event.target.closest("[data-href]");
    if (navLink && navLink.dataset.href) {
      window.location.href = navLink.dataset.href;
      return;
    }

    const soon = event.target.closest("[data-soon]");
    if (soon) {
      const label = unavailable[soon.dataset.soon];
      if (label) renderNotice(label);
    }
  });
}

init();
