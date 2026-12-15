/**
 * Orders page chrome only. Livewire owns order history and detail.
 */
import { mountChrome } from "../layout.js";

function init() {
  mountChrome({ home: false });
}

init();
