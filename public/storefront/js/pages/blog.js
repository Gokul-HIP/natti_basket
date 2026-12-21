/**
 * Blog pages (/blog and /blog/{slug}): chrome only. Articles are rendered server-side.
 */
import { fillIcons } from "../icons.js";
import { mountChrome } from "../layout.js";

function init() {
  mountChrome({ home: false, nav: true, activeNav: "Latest Blog" });
  fillIcons(document);
}

init();
