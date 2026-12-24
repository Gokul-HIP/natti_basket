/*
 * Refer & Earn: copy the referral code/link and native share sheet. Shared by the storefront and the /w webview;
 * keep the three copies identical (resources/storefront/js/pages, public/storefront/js/pages, public/webview/js).
 */
(function () {
  function revealNativeShareButtons() {
    if (typeof navigator.share !== "function") {
      return;
    }
    var buttons = document.querySelectorAll("[data-referral-native-share]");
    for (var i = 0; i < buttons.length; i += 1) {
      buttons[i].hidden = false;
    }
  }

  revealNativeShareButtons();

  if (window.__referralCopyBound) {
    return;
  }
  window.__referralCopyBound = true;

  document.addEventListener("DOMContentLoaded", revealNativeShareButtons);
  document.addEventListener("livewire:navigated", revealNativeShareButtons);

  function fallbackCopy(text) {
    var field = document.createElement("textarea");
    field.value = text;
    field.setAttribute("readonly", "");
    field.style.position = "fixed";
    field.style.opacity = "0";
    document.body.appendChild(field);
    field.select();
    var ok = false;
    try {
      ok = document.execCommand("copy");
    } catch (error) {
      ok = false;
    }
    document.body.removeChild(field);
    return ok;
  }

  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(text).then(
        function () {
          return true;
        },
        function () {
          return fallbackCopy(text);
        }
      );
    }
    return Promise.resolve(fallbackCopy(text));
  }

  function announce(button, message) {
    var root = button.closest("[data-testid='referral-card']") || document;
    var live = root.querySelector("[data-referral-live]");
    if (live) {
      live.textContent = "";
      window.setTimeout(function () {
        live.textContent = message;
      }, 10);
    }
  }

  document.addEventListener("click", function (event) {
    var target = event.target instanceof Element ? event.target : null;
    if (!target) {
      return;
    }

    var shareBtn = target.closest("[data-referral-native-share]");
    if (shareBtn) {
      if (typeof navigator.share !== "function") {
        return;
      }
      event.preventDefault();
      navigator
        .share({
          title: shareBtn.getAttribute("data-share-title") || "",
          text: shareBtn.getAttribute("data-share-text") || "",
          url: shareBtn.getAttribute("data-share-url") || "",
        })
        .catch(function () {});
      return;
    }

    var button = target.closest("[data-referral-copy]");
    if (!button) {
      return;
    }
    event.preventDefault();

    var original = button.getAttribute("data-referral-label") || button.textContent;
    button.setAttribute("data-referral-label", original);

    if (button.__copyTimer) {
      window.clearTimeout(button.__copyTimer);
    }

    copyText(button.getAttribute("data-referral-copy") || "").then(function (ok) {
      button.textContent = ok ? "Copied \u2713" : "Press and hold to copy";
      announce(button, ok ? "Copied to clipboard." : "Could not copy automatically.");
      button.__copyTimer = window.setTimeout(function () {
        button.textContent = original;
      }, 1500);
    });
  });
})();
