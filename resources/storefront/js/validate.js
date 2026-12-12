/** Shared field checks copied from the React profile, address, and checkout helpers. */

export function squash(value) {
  return String(value ?? "").trim().replace(/\s+/g, " ");
}

export function normalizeMobile(raw) {
  const digits = String(raw ?? "").replace(/\D/g, "");
  const local = digits.length > 10 && digits.startsWith("91") ? digits.slice(2) : digits;
  return local.length === 10 ? `+91 ${local.slice(0, 5)} ${local.slice(5)}` : String(raw ?? "").trim();
}

export function isValidIndianMobile(raw) {
  const digits = String(raw ?? "").replace(/\D/g, "");
  const ten =
    digits.length === 12 && digits.startsWith("91")
      ? digits.slice(2)
      : digits.length === 11 && digits.startsWith("0")
        ? digits.slice(1)
        : digits;
  return /^[6-9]\d{9}$/.test(ten);
}

export function isValidMobile(raw) {
  return /^\+91 [6-9]\d{4} \d{5}$/.test(normalizeMobile(raw));
}

export function isValidIndianPin(raw) {
  return /^[1-9]\d{5}$/.test(String(raw ?? "").trim());
}

export function isValidEmail(raw) {
  return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(String(raw ?? "").trim());
}

export function formatIndianMobile(raw) {
  const digits = String(raw ?? "").replace(/\D/g, "");
  const local =
    digits.length === 12 && digits.startsWith("91")
      ? digits.slice(2)
      : digits.length === 11 && digits.startsWith("0")
        ? digits.slice(1)
        : digits;
  return local.length === 10 ? `+91 ${local.slice(0, 5)} ${local.slice(5)}` : normalizeMobile(raw);
}

export function mobileDigits(mobile) {
  const digits = String(mobile ?? "").replace(/\D/g, "");
  return digits.length > 10 && digits.startsWith("91") ? digits.slice(2) : digits.slice(0, 10);
}

export function hasErrors(errors) {
  return Object.keys(errors).length > 0;
}
