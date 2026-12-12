const MONTHS = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
const MONTHS_LONG = [
  "January", "February", "March", "April", "May", "June",
  "July", "August", "September", "October", "November", "December",
];
const WEEKDAYS = ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"];

export function rupee(amount) {
  return `₹${Number(amount).toLocaleString("en-IN")}`;
}

export function formatWalletAmount(amount) {
  const abs = Math.abs(amount).toLocaleString("en-IN", {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });
  if (amount > 0) return `+₹${abs}`;
  if (amount < 0) return `-₹${abs}`;
  return `₹${abs}`;
}

export function formatWalletBalance(amount) {
  return `₹${Math.max(0, amount).toLocaleString("en-IN", {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  })}`;
}

function parts(date) {
  const [y = "", m = "1", d = "1"] = String(date).split("-");
  return { y, m: Number(m), d };
}

export function formatDate(date) {
  const { y, m, d } = parts(date);
  return `${d} ${MONTHS[m - 1] ?? ""} ${y}`;
}

export function formatDayMonth(date) {
  const { m, d } = parts(date);
  return `${d} ${MONTHS[m - 1] ?? ""}`;
}

export function formatDob(iso) {
  const { y, m, d } = parts(iso);
  if (!MONTHS_LONG[m - 1]) return iso;
  return `${Number(d)} ${MONTHS_LONG[m - 1]} ${y}`;
}

export function formatTime(time) {
  const [hh = "0", mm = "00"] = String(time).split(":");
  const h = Number(hh);
  return `${String(h % 12 === 0 ? 12 : h % 12).padStart(2, "0")}:${mm} ${h < 12 ? "AM" : "PM"}`;
}

export function formatEta(time) {
  return formatTime(time).replace(/^0/, "");
}

export function formatPlaced(order) {
  return `${formatDate(order.placedDate)}, ${formatTime(order.placedTime)}`;
}

export function formatDelivered(order) {
  const delivery = order.delivery;
  if (!delivery.deliveredDate || !delivery.deliveredTime) return "";
  return `${formatDayMonth(delivery.deliveredDate)} • ${formatTime(delivery.deliveredTime)}`;
}

export function startOfDay(date) {
  const next = new Date(date);
  next.setHours(0, 0, 0, 0);
  return next;
}

export function addDays(date, offset) {
  const next = startOfDay(date);
  next.setDate(next.getDate() + offset);
  return next;
}

export function toIsoDate(date) {
  const y = date.getFullYear();
  const m = String(date.getMonth() + 1).padStart(2, "0");
  const d = String(date.getDate()).padStart(2, "0");
  return `${y}-${m}-${d}`;
}

export function weekdayShort(date) {
  return WEEKDAYS[date.getDay()];
}

export function monthShort(date) {
  return MONTHS[date.getMonth()];
}

export function clockNow(date = new Date()) {
  return `${String(date.getHours()).padStart(2, "0")}:${String(date.getMinutes()).padStart(2, "0")}`;
}
