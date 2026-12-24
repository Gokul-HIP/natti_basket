const queue = [];
let activeOverlay = null;
let previousOverflow = "";

function iconSvg(tone) {
  if (tone === "error") {
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5"/><path d="M12 16h.01"/></svg>';
  }
  if (tone === "info") {
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg>';
  }
  return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 11-1 9"/><path d="m19 11-4-7"/><path d="M2 11h20"/><path d="m3.5 11 1.6 7.4a2 2 0 0 0 2 1.6h9.8a2 2 0 0 0 2-1.6l1.7-7.4"/><path d="M4.5 15.5h15"/><path d="m5 11 4-7"/><path d="m9 11 1 9"/></svg>';
}

function showNext() {
  if (activeOverlay || queue.length === 0) return;

  const { options, resolve } = queue.shift();
  const title = options?.title || "Notice";
  const message = options?.message || "";
  const tone = options?.tone || "warning";
  const confirmText = options?.confirmText || "Got it";
  const returnFocusTo = document.activeElement instanceof HTMLElement ? document.activeElement : null;

  if (document.body) {
    previousOverflow = document.body.style.overflow;
    document.body.style.overflow = "hidden";
  }

  const overlay = document.createElement("div");
  overlay.className = "naati-alert-backdrop";
  overlay.setAttribute("data-testid", "naati-ui-alert");

  const dialog = document.createElement("div");
  dialog.className = "naati-alert-dialog";
  dialog.setAttribute("role", "alertdialog");
  dialog.setAttribute("aria-modal", "true");
  dialog.setAttribute("aria-labelledby", "naati-alert-title");
  dialog.setAttribute("aria-describedby", "naati-alert-message");

  const badge = document.createElement("div");
  badge.className = `naati-alert-icon is-${tone}`;
  badge.innerHTML = iconSvg(tone);

  const heading = document.createElement("h2");
  heading.id = "naati-alert-title";
  heading.className = "naati-alert-title";
  heading.textContent = title;

  const body = document.createElement("p");
  body.id = "naati-alert-message";
  body.className = "naati-alert-message";
  body.textContent = message;

  const btn = document.createElement("button");
  btn.type = "button";
  btn.className = "btn btn-primary naati-alert-btn";
  btn.setAttribute("data-testid", "naati-ui-alert-confirm");
  btn.textContent = confirmText;

  dialog.append(badge, heading, body, btn);
  overlay.appendChild(dialog);
  document.body.appendChild(overlay);
  activeOverlay = overlay;

  let closed = false;
  const close = () => {
    if (closed) return;
    closed = true;
    document.removeEventListener("keydown", onKeyDown);
    overlay.remove();
    activeOverlay = null;
    if (queue.length === 0 && document.body) {
      document.body.style.overflow = previousOverflow;
    }
    if (returnFocusTo && typeof returnFocusTo.focus === "function" && document.contains(returnFocusTo)) {
      returnFocusTo.focus();
    }
    resolve();
    showNext();
  };

  const onKeyDown = (event) => {
    if (event.key === "Escape") {
      event.preventDefault();
      close();
    }
  };

  btn.addEventListener("click", close);
  overlay.addEventListener("click", (event) => {
    if (event.target === overlay) close();
  });
  document.addEventListener("keydown", onKeyDown);

  requestAnimationFrame(() => btn.focus());
}

export function alertDialog(options = {}) {
  const normalized = typeof options === "string" ? { message: options } : options || {};
  return new Promise((resolve) => {
    queue.push({ options: normalized, resolve });
    showNext();
  });
}

let toastContainer = null;

export function showToast(options = {}) {
  const normalized = typeof options === "string" ? { message: options } : options || {};
  const message = String(normalized.message || "").trim();
  if (!message || typeof document === "undefined" || !document.body) return;

  if (!toastContainer || !document.body.contains(toastContainer)) {
    toastContainer = document.createElement("div");
    toastContainer.className = "naati-toast-stack";
    toastContainer.setAttribute("aria-live", "polite");
    toastContainer.setAttribute("aria-atomic", "true");
    document.body.appendChild(toastContainer);
  }

  const tone = normalized.tone || "info";
  const toast = document.createElement("div");
  toast.className = `naati-toast is-${tone}`;
  toast.setAttribute("role", "status");
  toast.textContent = message;
  toastContainer.appendChild(toast);

  const duration = Math.max(1500, Number(normalized.duration || 2800));
  window.setTimeout(() => {
    toast.classList.add("is-leaving");
    window.setTimeout(() => toast.remove(), 200);
  }, duration);
}

export const NaatiUI = {
  alert: alertDialog,
  toast: showToast,
};

if (typeof window !== "undefined") {
  window.NaatiUI = NaatiUI;
}
