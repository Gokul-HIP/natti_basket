/*
 * Refer & Earn: copy the referral code or share link. Shared by the storefront and the /w webview; keep the three
 * copies identical (resources/storefront/js/pages, public/storefront/js/pages, public/webview/js).
 * Buttons carry data-referral-copy="<text>"; the page is server-rendered, so nothing else is needed here.
 */
(function () {
  if (window.__referralCopyBound) {
    return;
  }
  window.__referralCopyBound = true;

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

  document.addEventListener("click", function (event) {
    var button = event.target instanceof Element ? event.target.closest("[data-referral-copy]") : null;
    if (!button) {
      return;
    }
    event.preventDefault();

    var original = button.getAttribute("data-referral-label") || button.textContent;
    button.setAttribute("data-referral-label", original);

    copyText(button.getAttribute("data-referral-copy") || "").then(function (ok) {
      button.textContent = ok ? "Copied!" : "Press and hold to copy";
      window.setTimeout(function () {
        button.textContent = original;
      }, 2000);
    });
  });
})();
