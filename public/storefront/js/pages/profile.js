import { addressLines, addressTypeLabel, getAddresses, getDefaultAddress } from "../addresses.js";
import { escapeHtml } from "../data/products.js";
import { formatDob } from "../format.js";
import { icon } from "../icons.js";
import { fillIcons } from "../icons.js";
import { mountChrome } from "../layout.js";
import { countByFilter, staticDemoOrders } from "../orders.js";
import {
  deliveryWindows,
  demoAccountStats,
  getProfile,
  languages,
  notificationOptions,
  resetProfile,
  saveGateInstruction,
  saveInfo,
  setNotification,
  validatePersonalInfo,
  windowShortName,
  initialsOf,
} from "../profile.js";
import { wishlistCount } from "../wishlist.js";

let editing = false;
let editingSlot = false;
let confirmSignOut = false;
let notice = null;
let noticeTick = 0;
let draft = null;

const HUB = "Ramanagara";

const unavailable = {
  invoices: "Farm Invoices & Ledger",
  contact: "Contact Us",
  privacy: "Privacy & Produce Terms",
  certificate: "The hub inspection certificate",
  map: "The harvest traceability map",
};

const notifyIcons = {
  whatsapp: "message-square",
  rareDrops: "star",
  customization: "shopping-bag",
  pickup: "recycle",
};

const typeIcons = { home: "house", work: "building-2", other: "map-pin" };

function show(next) {
  notice = next;
  noticeTick += 1;
  render();
  if (noticeTick > 1) document.getElementById("profile-notice")?.scrollIntoView({ behavior: "smooth", block: "center" });
}

function comingSoon(feature) {
  show({
    tone: "info",
    title: `${feature} isn't available yet.`,
    body: "This part of Naati Basket is still being built, so there's nothing to open here.",
  });
}

function banner(note) {
  const glyph = note.tone === "info" ? "info" : "check-circle-2";
  return `<div class="status-banner status-banner--${note.tone}" role="status" aria-live="polite">
    ${icon(glyph, "icon-5 text-primary")}
    <p><b>${escapeHtml(note.title)}</b> <span class="muted">${escapeHtml(note.body)}</span></p>
    <button type="button" data-dismiss aria-label="Dismiss message">${icon("x", "icon-4")}</button>
  </div>`;
}

function summaryCard(profile) {
  return `<section class="plain-card profile-summary">
    <div class="profile-summary__top">
      <div class="profile-summary__avatar">
        <span class="avatar-lg">${escapeHtml(initialsOf(profile.info.fullName))}</span>
        ${icon("badge-check", "icon-5 icon-fill profile-summary__badge")}
      </div>
      <div class="min-0">
        <h2>${escapeHtml(profile.info.fullName)}</h2>
        <p class="muted">${escapeHtml(profile.info.mobile)}</p>
        <span class="count-chip profile-summary__patron">${icon("shield-check", "icon-3")} Verified Farm Patron</span>
      </div>
    </div>
    <dl class="profile-summary__stats">
      <div>
        <dd>₹${demoAccountStats.localFarmSpent.toLocaleString("en-IN")}</dd>
        <dt>Local Farm Spent</dt>
      </div>
      <div>
        <dd>${demoAccountStats.nativeProduceKg} kg</dd>
        <dt>Native Produce</dt>
      </div>
    </dl>
  </section>`;
}

function navItem(id, glyph, label, meta = "", pill = false) {
  const active = id === "profile";
  return `<li>
    <button type="button" data-nav="${id}" ${active ? 'aria-current="page"' : ""}>
      ${icon(glyph, "icon-4")}
      <span>${label}</span>
      ${meta ? `<small class="${pill ? "pill" : "meta"}">${meta}</small>` : ""}
      ${active ? `<span class="nav-rail" aria-hidden="true"></span>` : ""}
    </button>
  </li>`;
}

function accountNav(activeOrders, addressCount, saved) {
  return `<nav class="plain-card account-nav" aria-label="Account">
    <ul>
      ${navItem("profile", "user", "My Profile")}
      ${navItem("orders", "truck", "My Orders", `${activeOrders} Active`, true)}
      ${navItem("addresses", "map-pin", "Saved Addresses", `${addressCount} ${addressCount === 1 ? "Location" : "Locations"}`)}
      ${navItem("wishlist", "heart", "My Wishlist", saved > 0 ? `${saved} ${saved === 1 ? "Item" : "Items"}` : "", saved > 0)}
      ${navItem("wallet", "wallet", "My Wallet")}
      ${navItem("referral", "user-plus", "Invite a Friend")}
      ${navItem("invoices", "file-text", "Farm Invoices & Ledger")}
      ${navItem("contact", "phone", "Contact Us")}
      ${navItem("privacy", "shield-check", "Privacy & Produce Terms")}
    </ul>
    <div class="account-nav__foot">
      <button type="button" class="account-nav__signout" data-signout>${icon("log-out", "icon-4")} Sign Out from All Devices</button>
    </div>
  </nav>`;
}

function purityCard() {
  return `<section class="purity-card">
    <p class="purity-card__eyebrow">${icon("shield-check", "icon-4")} Farm Purity Commitment</p>
    <p>Every basket delivered to your door undergoes rigorous dawn sorting at our ${HUB} collection hub. Zero cold-storage preservatives.</p>
    <button type="button" class="text-link" data-soon="certificate">View Hub Inspection Cert ${icon("arrow-right", "icon-3")}</button>
  </section>`;
}

function personalSection(profile, errors) {
  const values = editing ? draft : profile.info;
  const verifiedMobile = values.mobile === profile.verified.mobile;
  const verifiedEmail = values.email === profile.verified.email;
  const actions = editing
    ? `<div class="profile-edit-actions">
        <button type="button" class="btn btn-ghost" data-edit>Cancel</button>
        <button type="submit" form="profile-form" class="btn btn-primary btn-sm">Save Changes</button>
      </div>`
    : `<button type="button" class="btn btn-secondary btn-sm" data-edit>${icon("pencil", "icon-4")} Edit Information</button>`;

  const field = (name, label, opts = {}) => {
    const verified = opts.verified
      ? `<span class="field-verified">${icon("check-circle-2", "icon-3")} Verified</span>`
      : "";
    const error = errors[name] ? `<p class="field-error" role="alert">${escapeHtml(errors[name])}</p>` : "";
    let control;
    if (opts.select) {
      control = `<select id="pf-${name}" name="${name}" ${editing ? "" : "disabled"}>${opts.select}</select>`;
    } else if (opts.readDisplay) {
      control = `<input id="pf-${name}" type="text" readonly value="${escapeHtml(opts.readDisplay)}">`;
    } else {
      control = `<input id="pf-${name}" name="${name}" type="${opts.type || "text"}" ${editing ? "" : "readonly"} value="${escapeHtml(values[name] || "")}" ${opts.attrs || ""}>`;
    }
    return `<div class="field"><div class="field-label"><label for="pf-${name}">${label}</label>${verified}</div>${control}${error}</div>`;
  };

  const windowOptions = deliveryWindows
    .map((item) => `<option value="${item.value}" ${values.deliveryWindow === item.value ? "selected" : ""}>${item.label}</option>`)
    .join("");
  const langOptions = languages
    .map((item) => `<option value="${item.value}" ${values.language === item.value ? "selected" : ""}>${item.label}</option>`)
    .join("");

  return `<section class="plain-card profile-section" id="personal">
    <div class="card-head">
      <div>
        <h2>Personal Information</h2>
        <p class="muted">Manage your identity and farm contact points</p>
      </div>
      ${actions}
    </div>
    <form id="profile-form" class="profile-form" novalidate>
      ${field("fullName", "Full Name")}
      ${field("mobile", "Registered Mobile", { type: "tel", verified: verifiedMobile })}
      ${field("email", "Email Address", { type: "email", verified: verifiedEmail })}
      ${
        editing
          ? field("dob", "Date of Birth", { type: "date", attrs: `max="${new Date().toISOString().slice(0, 10)}"` })
          : field("dob", "Date of Birth", { readDisplay: formatDob(values.dob) })
      }
      ${field("deliveryWindow", "Preferred Harvest Delivery Window", { select: windowOptions })}
      ${field("language", "Produce Label & Communication Language", { select: langOptions })}
    </form>
  </section>`;
}

function addressSection(profile, address) {
  const typeIcon = address ? typeIcons[address.type] || "map-pin" : "map-pin";
  let body;
  if (address) {
    body = `<div data-testid="profile-address">
      <div class="address-title-row">
        <h3>${escapeHtml(addressTypeLabel(address.type))}</h3>
        <span class="mini-tag mini-tag--solid">Default</span>
      </div>
      <p class="address-person">${escapeHtml(address.fullName)} • ${escapeHtml(address.mobile)}</p>
      <div class="muted">${addressLines(address).map((line) => `<p>${escapeHtml(line)}</p>`).join("")}
        ${address.landmark ? `<p>Landmark: ${escapeHtml(address.landmark)}</p>` : ""}
      </div>
      ${address.instructions ? `<p class="muted address-drop">Drop-off note: ${escapeHtml(address.instructions)}</p>` : ""}
    </div>`;
  } else {
    body = `<div>
      <h3>No delivery address yet</h3>
      <a class="btn btn-primary btn-sm" href="/address?mode=new">Add Address</a>
    </div>`;
  }
  return `<section class="plain-card profile-section" id="delivery">
    <div class="card-head">
      <div>
        <h2>Primary Morning Dispatch Address</h2>
        <p class="muted">Baskets are delivered directly to this door slot</p>
      </div>
      <a class="text-link" href="/address">Manage Addresses ${icon("arrow-right", "icon-4")}</a>
    </div>
    <div class="address-panel">
      <span class="address-panel__icon">${icon(typeIcon, "icon-5")}</span>
      <div class="address-panel__body min-0">
        ${body}
        ${
          profile.gateInstruction
            ? `<p class="gate-note">${icon("bell-ring", "icon-sm text-primary")} Gate instruction: ${escapeHtml(profile.gateInstruction)}</p>`
            : ""
        }
      </div>
      <div class="address-panel__aside">
        <span class="route-chip"><span class="route-dot" aria-hidden="true"></span> ${escapeHtml(windowShortName[profile.info.deliveryWindow])} Route Active</span>
        <button type="button" class="text-link" data-slot>Edit Slot Details</button>
      </div>
    </div>
  </section>`;
}

function notificationsSection(profile) {
  return `<section class="plain-card profile-section" id="notifications">
    <div class="card-head">
      <div>
        <h2>Harvest Notifications &amp; Basket Alerts</h2>
        <p class="muted">Stay informed about seasonal yield, dawn sorting alerts, and dispatch updates</p>
      </div>
    </div>
    <div class="notify-grid">
      ${notificationOptions
        .map((item) => {
          const on = profile.notifications[item.key] === true;
          return `<label class="notify-card${on ? " is-on" : ""}" for="notif-${item.key}">
            <input id="notif-${item.key}" type="checkbox" data-notify="${item.key}" ${on ? "checked" : ""}>
            <span>
              <span class="notify-card__title">${icon(notifyIcons[item.key] || "bell-ring", "icon-4 text-primary")} ${escapeHtml(item.title)}</span>
              <span class="muted">${escapeHtml(item.desc)}</span>
            </span>
          </label>`;
        })
        .join("")}
    </div>
  </section>`;
}

function supportCard() {
  return `<section class="support-banner">
    <span class="support-banner__icon">${icon("tractor", "icon-5")}</span>
    <div class="min-0">
      <h2>Your Direct Farmer Support</h2>
      <p class="muted">100% fair price paid to 4 verified family growers across Kolar &amp; Ramanagara</p>
    </div>
    <button type="button" class="btn btn-outline btn-sm" data-soon="map">View Harvest Traceability Map</button>
  </section>`;
}

function slotDialog(profile) {
  return `<div class="dialog"><button type="button" class="dialog__overlay" data-close-slot aria-label="Close"></button><div class="dialog__panel" role="dialog" aria-modal="true" aria-labelledby="slot-title"><h2 class="dialog__title" id="slot-title">Edit slot details</h2><form id="slot-form"><label class="field" for="slot-window">Preferred window</label><select id="slot-window" name="deliveryWindow">${deliveryWindows.map((item) => `<option value="${item.value}" ${profile.info.deliveryWindow === item.value ? "selected" : ""}>${item.label}</option>`).join("")}</select><label class="field" for="gate">Gate instruction</label><textarea id="gate" name="gate" rows="3">${escapeHtml(profile.gateInstruction)}</textarea><div class="dialog__footer"><button type="button" class="btn btn-secondary" data-close-slot>Cancel</button><button type="submit" class="btn btn-primary">Save</button></div></form></div></div>`;
}

function signOutDialog() {
  return `<div class="dialog"><button type="button" class="dialog__overlay" data-close-signout aria-label="Close"></button><div class="dialog__panel" role="alertdialog" aria-modal="true" aria-labelledby="signout-title"><h2 class="dialog__title" id="signout-title">Sign out from all devices?</h2><p class="dialog__desc">Naati Basket has no account backend yet, so this clears the profile details held in this browser session and takes you to the sign-in page.</p><div class="dialog__footer"><button type="button" class="btn btn-secondary" data-close-signout>Stay signed in</button><button type="button" class="btn btn-primary" data-confirm-signout>Sign out</button></div></div></div>`;
}

function render() {
  const profile = getProfile();
  const addresses = getAddresses();
  const address = getDefaultAddress();
  const activeOrders = countByFilter(staticDemoOrders()).active;
  const saved = wishlistCount();
  if (!draft) draft = { ...profile.info };
  const errors = editing ? validatePersonalInfo(draft) : {};
  const main = document.getElementById("main");
  main.innerHTML = `<div class="wrap page-pad">
    <div class="page-head">
      <div>
        <p class="eyebrow">01 / Account • Profile Settings</p>
        <h1 class="display-title">My Profile</h1>
      </div>
      <span class="count-chip member-chip">${icon("check-circle-2", "icon-4 icon-fill")} Member since ${demoAccountStats.memberSince} • <b>${demoAccountStats.freshDispatchesDelivered} Fresh Dispatches Delivered</b></span>
    </div>
    <div id="profile-notice" class="profile-notice">${notice ? banner(notice) : ""}</div>
    <div class="profile-layout">
      <div class="stack profile-side">
        ${summaryCard(profile)}
        ${accountNav(activeOrders, addresses.length, saved)}
        ${purityCard()}
      </div>
      <div class="stack profile-main">
        ${personalSection(profile, errors)}
        ${addressSection(profile, address)}
        ${notificationsSection(profile)}
        ${supportCard()}
      </div>
    </div>
  </div>
  ${editingSlot ? slotDialog(profile) : ""}
  ${confirmSignOut ? signOutDialog() : ""}`;
  fillIcons(main);
}

function init() {
  const profile = getProfile();
  notice = {
    tone: "success",
    title: "All details saved:",
    body: `Your preferred ${windowShortName[profile.info.deliveryWindow].toLowerCase()} harvest slot is set for your next dispatch.`,
  };
  mountChrome({ home: false });
  render();
  const main = document.getElementById("main");
  main.addEventListener("click", (event) => {
    if (event.target.closest("[data-dismiss]")) {
      notice = null;
      render();
      return;
    }
    if (event.target.closest("[data-edit]")) {
      editing = !editing;
      draft = { ...getProfile().info };
      render();
      return;
    }
    const nav = event.target.closest("[data-nav]");
    if (nav) {
      const id = nav.dataset.nav;
      if (id === "profile") document.getElementById("personal")?.scrollIntoView({ behavior: "smooth" });
      else if (id === "addresses") window.location.href = "/address";
      else if (id === "orders") window.location.href = "/orders";
      else if (id === "wishlist") window.location.href = "/wishlist";
      else if (id === "wallet") window.location.href = "/wallet";
      else if (id === "referral") window.location.href = "/referral";
      else comingSoon(unavailable[id]);
      return;
    }
    const soon = event.target.closest("[data-soon]");
    if (soon) comingSoon(unavailable[soon.dataset.soon]);
    if (event.target.closest("[data-slot]")) editingSlot = true;
    if (event.target.closest("[data-close-slot]")) editingSlot = false;
    if (event.target.closest("[data-signout]")) confirmSignOut = true;
    if (event.target.closest("[data-close-signout]")) confirmSignOut = false;
    if (event.target.closest("[data-confirm-signout]")) {
      resetProfile();
      window.location.href = "/storefront/login";
      return;
    }
    if (event.target.closest("[data-slot], [data-close-slot], [data-signout], [data-close-signout], [data-soon]")) render();
  });
  main.addEventListener("change", (event) => {
    const notify = event.target.closest("[data-notify]");
    if (notify && event.target.matches("input[type=checkbox]")) {
      setNotification(notify.dataset.notify, event.target.checked);
      render();
    }
  });
  main.addEventListener("submit", (event) => {
    event.preventDefault();
    if (event.target.id === "profile-form") {
      const data = new FormData(event.target);
      draft = {
        fullName: data.get("fullName"),
        mobile: data.get("mobile"),
        email: data.get("email"),
        dob: data.get("dob") || getProfile().info.dob,
        deliveryWindow: data.get("deliveryWindow"),
        language: data.get("language"),
      };
      const errors = validatePersonalInfo(draft);
      if (Object.keys(errors).length) {
        render();
        return;
      }
      saveInfo(draft);
      editing = false;
      draft = null;
      show({ tone: "success", title: "Profile updated:", body: "Your personal information has been saved for this session." });
      return;
    }
    if (event.target.id === "slot-form") {
      const data = new FormData(event.target);
      const info = { ...getProfile().info, deliveryWindow: data.get("deliveryWindow") };
      saveInfo(info);
      saveGateInstruction(data.get("gate") || "");
      editingSlot = false;
      draft = null;
      show({ tone: "success", title: "Delivery details saved:", body: "Your slot preference has been updated." });
    }
  });
}

init();
