/** Small dialog, sheet, and toast helpers. No component library. */

export function toast(message) {
  let root = document.querySelector(".toast-root");
  if (!root) {
    root = document.createElement("div");
    root.className = "toast-root";
    root.setAttribute("aria-live", "polite");
    document.body.append(root);
  }
  const item = document.createElement("p");
  item.className = "toast";
  item.textContent = message;
  root.append(item);
  window.setTimeout(() => item.remove(), 3200);
}

export function bindLayer(root) {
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
  root.addEventListener("click", (event) => {
    if (event.target.closest("[data-close]")) close();
  });
  root.addEventListener("keydown", (event) => {
    if (event.key === "Escape") close();
  });
  return { open, close };
}

export async function copyText(text) {
  if (navigator.clipboard?.writeText) {
    try {
      await navigator.clipboard.writeText(text);
      return true;
    } catch {
      /* Fall through to the older selection path. */
    }
  }
  try {
    const field = document.createElement("textarea");
    field.value = text;
    field.setAttribute("readonly", "");
    field.style.position = "fixed";
    field.style.left = "-9999px";
    document.body.append(field);
    field.select();
    const ok = document.execCommand("copy");
    field.remove();
    return ok;
  } catch {
    return false;
  }
}
