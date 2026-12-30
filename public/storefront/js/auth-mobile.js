/*
 * Client-side Indian 10-digit mobile number guard for Login, Reset Password, OTP, and Register.
 * - Strict mobile inputs ([data-auth-mobile]): digits only, strips +91/91/0 prefix on paste, max 10 digits.
 * - Hybrid identifier inputs ([data-auth-identifier]): leaves email typing unrestricted; when input starts
 *   with a digit or "+" and contains no "@", applies the same mobile sanitisation.
 */
(function () {
  if (window.__naatiAuthMobileBound) return;
  window.__naatiAuthMobileBound = true;

  var ERR_MSG = "Enter a 10-digit mobile number";

  function cleanMobile(raw, fromPaste) {
    var s = String(raw || "").trim();
    var digits = s.replace(/\D+/g, "");
    if (fromPaste || digits.length > 10 || s.indexOf("+") === 0) {
      if (digits.length > 12 && digits.indexOf("091") === 0) {
        digits = digits.slice(3);
      } else if (digits.length > 11 && digits.indexOf("91") === 0) {
        digits = digits.slice(2);
      } else if (digits.length === 11 && digits.indexOf("0") === 0) {
        digits = digits.slice(1);
      }
      if (fromPaste && digits.length > 10) {
        digits = digits.slice(-10);
      }
    }
    return digits.slice(0, 10);
  }

  function looksLikeMobile(value) {
    var trimmed = String(value || "").trim();
    if (!trimmed) return false;
    if (trimmed.indexOf("@") !== -1) return false;
    if (/[a-zA-Z]/.test(trimmed)) return false;
    return /^[+0-9]/.test(trimmed);
  }

  function showError(input, message) {
    var field = input.closest(".field");
    if (!field) return;
    var el = field.querySelector("[data-auth-mobile-err]");
    if (!message) {
      if (el) el.remove();
      if (input.getAttribute("data-js-invalid") === "1") {
        input.removeAttribute("aria-invalid");
        input.removeAttribute("data-js-invalid");
      }
      return;
    }
    if (!el) {
      el = document.createElement("p");
      el.className = "field-error";
      el.setAttribute("role", "alert");
      el.setAttribute("data-auth-mobile-err", "1");
      field.appendChild(el);
    }
    el.textContent = message;
    input.setAttribute("aria-invalid", "true");
    input.setAttribute("data-js-invalid", "1");
  }

  function applyClean(input, strict, fromPaste, pastedText) {
    var raw = fromPaste ? pastedText : input.value;
    if (!strict && !looksLikeMobile(raw)) {
      showError(input, "");
      return;
    }
    var cleaned = cleanMobile(raw, fromPaste);
    if (input.value !== cleaned || fromPaste) {
      input.value = cleaned;
      input.dispatchEvent(new Event("input", { bubbles: true }));
    }
    if (cleaned.length === 10 && /^[6-9]\d{9}$/.test(cleaned)) {
      showError(input, "");
    }
  }

  document.addEventListener("input", function (e) {
    var input = e.target;
    if (!(input instanceof HTMLInputElement)) return;
    var strict = input.hasAttribute("data-auth-mobile");
    var hybrid = input.hasAttribute("data-auth-identifier");
    if (!strict && !hybrid) return;
    applyClean(input, strict, false, "");
  }, true);

  document.addEventListener("paste", function (e) {
    var input = e.target;
    if (!(input instanceof HTMLInputElement)) return;
    var strict = input.hasAttribute("data-auth-mobile");
    var hybrid = input.hasAttribute("data-auth-identifier");
    if (!strict && !hybrid) return;
    var text = (e.clipboardData || window.clipboardData)?.getData("text") || "";
    if (!strict && !looksLikeMobile(text)) return;
    e.preventDefault();
    applyClean(input, strict, true, text);
  }, true);

  document.addEventListener("blur", function (e) {
    var input = e.target;
    if (!(input instanceof HTMLInputElement)) return;
    var strict = input.hasAttribute("data-auth-mobile");
    var hybrid = input.hasAttribute("data-auth-identifier");
    if (!strict && !hybrid) return;
    var val = String(input.value || "").trim();
    if (!val) {
      showError(input, "");
      return;
    }
    if (!strict && !looksLikeMobile(val)) {
      showError(input, "");
      return;
    }
    var valid = /^[6-9]\d{9}$/.test(val);
    showError(input, valid ? "" : ERR_MSG);
  }, true);
})();
