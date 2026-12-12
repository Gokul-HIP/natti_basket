/**
 * Auth pages: mount footer chrome and Lucide icon placeholders.
 * Forms are owned by Livewire — this module does not handle submit.
 */
import { fillIcons } from "../icons.js";
import { mountChrome } from "../layout.js";

function paint() {
  mountChrome({ home: false });
  fillIcons(document);
}

paint();

document.addEventListener("livewire:navigated", paint);

if (window.Livewire) {
  Livewire.hook("morph.updated", ({ el }) => {
    fillIcons(el);
  });
} else {
  document.addEventListener("livewire:init", () => {
    Livewire.hook("morph.updated", ({ el }) => {
      fillIcons(el);
    });
  });
}
