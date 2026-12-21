/** Small dialog, sheet, and toast UI helpers. Stateless; Livewire owns application data. */

export function toast(message) {
  if (!message) return;
  let root = document.querySelector(".toast-root");
  if (!root) {
    root = document.createElement("div");
    root.className = "toast-root";
    root.setAttribute("aria-live", "polite");
    document.body.append(root);
  }
  const item = document.createElement("p");
  item.className = "toast";
  item.textContent = String(message);
  root.append(item);
  window.setTimeout(() => item.remove(), 3200);
}

export function bindLayer(root, signal) {
  if (!root) return { open() {}, close() {} };
  const panel = root.querySelector("[role='dialog'], [role='alertdialog']");
  const close = () => {
    root.hidden = true;
    document.body.classList.remove("modal-open");
  };
  const open = () => {
    root.hidden = false;
    document.body.classList.add("modal-open");
    const focusable = panel?.querySelector("button, [href], input, textarea, select");
    focusable?.focus();
  };
  const opts = signal ? { signal } : undefined;
  root.addEventListener(
    "click",
    (event) => {
      if (event.target.closest("[data-close]")) close();
    },
    opts,
  );
  root.addEventListener(
    "keydown",
    (event) => {
      if (event.key === "Escape") close();
    },
    opts,
  );
  return { open, close };
}
