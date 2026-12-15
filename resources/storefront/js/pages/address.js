/**
 * Address page chrome only. Livewire owns the address book, form, and mutations.
 * Address-page icons are Blade SVGs (x-storefront.icon); no post-morph fillIcons repair.
 */
import { mountChrome } from "../layout.js";

function init() {
  mountChrome({ home: false });
}

init();
