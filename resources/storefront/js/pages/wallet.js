/**
 * Wallet page chrome only. Livewire owns wallet balance, pending/cancelled cashback, filters, and ledger rows.
 */
import { fillIcons } from "../icons.js";
import { mountChrome } from "../layout.js";

function hydrateChrome(root = document) {
  mountChrome({ home: false });
  fillIcons(root);
}

function init() {
  hydrateChrome(document);

  document.addEventListener("livewire:navigated", () => {
    hydrateChrome(document);
  });

  document.addEventListener("livewire:morph.updated", (event) => {
    fillIcons(event.detail?.el || document);
  });

  document.addEventListener("livewire:init", () => {
    if (window.Livewire?.hook) {
      window.Livewire.hook("morph.updated", ({ el }) => {
        fillIcons(el || document);
      });
    }
  });
}

init();
