/**
 * Auth pages: mount footer chrome and Lucide icon placeholders.
 * Forms are owned by Livewire — this module does not handle submit.
 * Icons repainted after Livewire morphs are handled by the shared observer in icons.js.
 */
import { fillIcons } from "../icons.js";
import { mountChrome } from "../layout.js";

function paint() {
  mountChrome({ home: false });
  fillIcons(document);
}

paint();

document.addEventListener("livewire:navigated", paint);
