import {
  authService,
  normalizeIdentifier,
  passwordStrength,
  validateConfirmPassword,
  validateEmail,
  validateFullName,
  validateMobile,
  validateNewPassword,
} from "../auth.js";
import { icon } from "../icons.js";
import { fillIcons } from "../icons.js";
import { mountChrome } from "../layout.js";

const fields = { fullName: "", mobile: "", email: "", password: "", confirm: "" };
let terms = false;
let showPassword = false;
let showConfirm = false;
let errors = {};
let feedback = null;
let pending = false;

function esc(value) {
  return String(value)
    .replaceAll("&", "&amp;")
    .replaceAll("<", "&lt;")
    .replaceAll(">", "&gt;")
    .replaceAll('"', "&quot;");
}

function fieldControl({
  id,
  name,
  type = "text",
  value,
  placeholder = "",
  autocomplete = "",
  iconName,
  prefix = "",
  trailing = "",
  invalid = false,
}) {
  const classes = ["field-control"];
  if (prefix) classes.push("field-control--prefix");
  if (trailing) classes.push("field-control--trailing");
  return `<div class="${classes.join(" ")}">
    <span class="field-control__icon" aria-hidden="true">${icon(iconName, "icon-4")}</span>
    ${prefix ? `<span class="field-control__prefix" aria-hidden="true">${esc(prefix)}</span>` : ""}
    <input id="${id}" name="${name}" type="${type}" ${autocomplete ? `autocomplete="${autocomplete}"` : ""} value="${esc(value)}" placeholder="${esc(placeholder)}" ${invalid ? 'aria-invalid="true"' : ""}>
    ${trailing}
  </div>`;
}

function passwordToggle(which, visible) {
  return `<button type="button" class="field-control__toggle" data-toggle="${which}" aria-label="${visible ? "Hide password" : "Show password"}" aria-pressed="${visible}">${icon(visible ? "eye-off" : "eye", "icon-4")}</button>`;
}

function strengthHtml() {
  const strength = passwordStrength(fields.password);
  const labels = ["", "Weak", "Good", "Strong"];
  return `<div class="strength is-${strength}" aria-live="polite">
    <div class="strength__bars" aria-hidden="true"><span></span><span></span><span></span></div>
    <p class="strength__label">${strength > 0 ? `Password strength: ${labels[strength]}` : ""}</p>
  </div>`;
}

function benefitStrip() {
  return `<section class="benefit-strip" aria-label=`Why ${(window.NAATI_BRAND?.name || "Naati Fresh")}`><ul class="wrap">
    <li><span class="benefit-strip__icon">${icon("truck", "icon-5")}</span><span><b>6 AM Slot Delivery</b><small>Guaranteed morning dispatch</small></span></li>
    <li><span class="benefit-strip__icon">${icon("droplets", "icon-5")}</span><span><b>Ozone Washed</b><small>Cleaned without chemical residue</small></span></li>
    <li><span class="benefit-strip__icon">${icon("qr-code", "icon-5")}</span><span><b>Batch Traceability</b><small>Know your farmer on every pack</small></span></li>
    <li><span class="benefit-strip__icon">${icon("shield-check", "icon-5")}</span><span><b>Encrypted &amp; Secure</b><small>OTP authentication enabled</small></span></li>
  </ul></section>`;
}

function promoCard() {
  return `<aside class="promo-card">
    <img src="/storefront/assets/images/seasonal.jpg" alt="">
    <div class="promo-top">
      <p class="promo-rate"><span class="auth-chip__dot" aria-hidden="true"></span> Daily dawn harvest • 100% native &amp; traceable</p>
      <p class="promo-batch">${icon("leaf", "icon-3")} Farm Batch #NB-5601-BLR</p>
    </div>
    <h2>Freshness Delivered to Your Doorstep.</h2>
    <p>Cut down transit from weeks to hours. What grows naturally in Kolar, Kanakapura, and Mandya reaches your Kadugodi or Indiranagar pot by breakfast.</p>
    <ul class="promo-points">
      <li><span class="promo-points__icon">${icon("snowflake", "icon-4")}</span><span class="promo-points__copy"><b>Zero cold storage</b><span>No artificial ripening waxes or multi-week chillers.</span></span></li>
      <li><span class="promo-points__icon">${icon("tractor", "icon-4")}</span><span class="promo-points__copy"><b>Karnataka partner farms direct</b><span>Fair crop returns guaranteed straight to heirloom soil growers.</span></span></li>
      <li><span class="promo-points__icon">${icon("sunrise", "icon-4")}</span><span class="promo-points__copy"><b>Doorstep by 7:30 AM</b><span>Harvested at 4:00 AM, sorted, and packed in ventilated paper crates.</span></span></li>
    </ul>
    <div class="promo-social">
      <p class="promo-social__people">
        <span class="promo-avatars" aria-hidden="true"><span>R</span><span>M</span><span>K</span></span>
        14,200+ Bengaluru homes subscribed
      </p>
      <p class="promo-social__rating">${icon("star", "icon-3")} 4.9/5</p>
    </div>
  </aside>`;
}

function render() {
  const main = document.getElementById("main");
  main.innerHTML = `<div class="wrap auth-top"><div class="auth-grid">
    <section class="plain-card auth-card">
      <span class="auth-chip">${icon("wheat", "icon-4")} Native Kitchen Club</span>
      <h1>Create Your Account</h1>
      <p class="muted">Join ${(window.NAATI_BRAND?.name || "Naati Fresh")} and enjoy fresh vegetables harvested at dawn, delivered straight to your kitchen.</p>
      <form id="register-form" novalidate>
        <div class="field">
          <div class="field__label-row">
            <label for="fullName">Full Name<span class="field__req" aria-hidden="true">*</span></label>
            <span class="field__hint">As on delivery label</span>
          </div>
          ${fieldControl({
            id: "fullName",
            name: "fullName",
            value: fields.fullName,
            placeholder: "e.g. Ananya Rao",
            autocomplete: "name",
            iconName: "user",
            invalid: Boolean(errors.fullName),
          })}
          ${errors.fullName ? `<p class="field-error" role="alert">${esc(errors.fullName)}</p>` : ""}
        </div>
        <div class="auth-fields-2">
          <div class="field">
            <label for="mobile">Mobile Number<span class="field__req" aria-hidden="true">*</span></label>
            ${fieldControl({
              id: "mobile",
              name: "mobile",
              type: "tel",
              value: fields.mobile,
              placeholder: "98765 43210",
              autocomplete: "tel-national",
              iconName: "smartphone",
              prefix: "+91",
              invalid: Boolean(errors.mobile),
            })}
            ${errors.mobile ? `<p class="field-error" role="alert">${esc(errors.mobile)}</p>` : ""}
          </div>
          <div class="field">
            <label for="email">Email Address<span class="field__req" aria-hidden="true">*</span></label>
            ${fieldControl({
              id: "email",
              name: "email",
              type: "email",
              value: fields.email,
              placeholder: "ananya@example.com",
              autocomplete: "email",
              iconName: "mail",
              invalid: Boolean(errors.email),
            })}
            ${errors.email ? `<p class="field-error" role="alert">${esc(errors.email)}</p>` : ""}
          </div>
        </div>
        <div class="field">
          <div class="field__label-row">
            <label for="password">Create Password<span class="field__req" aria-hidden="true">*</span></label>
            <span class="field__hint">Enter at least 8 characters</span>
          </div>
          ${fieldControl({
            id: "password",
            name: "password",
            type: showPassword ? "text" : "password",
            value: fields.password,
            placeholder: "Minimum 8 characters with letters & numbers",
            autocomplete: "new-password",
            iconName: "lock-keyhole",
            invalid: Boolean(errors.password),
            trailing: passwordToggle("password", showPassword),
          })}
          ${errors.password ? `<p class="field-error" role="alert">${esc(errors.password)}</p>` : ""}
          ${strengthHtml()}
        </div>
        <div class="field">
          <label for="confirm">Confirm Password<span class="field__req" aria-hidden="true">*</span></label>
          ${fieldControl({
            id: "confirm",
            name: "confirm",
            type: showConfirm ? "text" : "password",
            value: fields.confirm,
            placeholder: "Re-type your password",
            autocomplete: "new-password",
            iconName: "lock-keyhole",
            invalid: Boolean(errors.confirm),
            trailing: passwordToggle("confirm", showConfirm),
          })}
          ${errors.confirm ? `<p class="field-error" role="alert">${esc(errors.confirm)}</p>` : ""}
        </div>
        <div class="field">
          <label class="check-row check-row--terms">
            <input type="checkbox" name="terms" ${terms ? "checked" : ""} ${errors.terms ? 'aria-invalid="true"' : ""}>
            <span>I agree to ${(window.NAATI_BRAND?.name || "Naati Fresh")}'s <b>Terms &amp; Conditions</b> and understand the <b>Privacy Policy</b> regarding daily harvest dispatches.</span>
          </label>
          ${errors.terms ? `<p class="field-error" role="alert">${esc(errors.terms)}</p>` : ""}
        </div>
        ${feedback ? `<p class="auth-feedback is-${feedback.tone}" role="status">${esc(feedback.message)}</p>` : ""}
        <button type="submit" class="btn btn-primary btn-block" ${pending ? "disabled" : ""}>${pending ? "Creating account…" : `Create Account ${icon("arrow-right", "icon-4")}`}</button>
        <p class="auth-switch">Already have an account? <a href="/storefront/login">Sign In ${icon("chevron-right", "icon-4")}</a></p>
        <ul class="auth-trust">
          <li>${icon("wheat", "icon-3")} 100% Traceable</li>
          <li>Morning Slots</li>
          <li>Zero Cold Store</li>
        </ul>
        <p class="auth-demo" style="margin-top:0;border-top:0;padding-top:0">Demo mode: no account is created and nothing is stored, sent or verified.</p>
      </form>
    </section>
    ${promoCard()}
  </div></div>
  ${benefitStrip()}`;
  fillIcons(main);
}

function read(form) {
  fields.fullName = form.fullName.value;
  fields.mobile = form.mobile.value;
  fields.email = form.email.value;
  fields.password = form.password.value;
  fields.confirm = form.confirm.value;
  terms = form.terms.checked;
}

function init() {
  mountChrome({ home: false });
  render();
  const main = document.getElementById("main");
  main.addEventListener("click", (event) => {
    const toggle = event.target.closest("[data-toggle]");
    if (!toggle) return;
    const form = main.querySelector("form");
    if (form) read(form);
    if (toggle.dataset.toggle === "confirm") showConfirm = !showConfirm;
    else showPassword = !showPassword;
    render();
  });
  main.addEventListener("input", (event) => {
    if (event.target.name !== "password") return;
    fields.password = event.target.value;
    const bar = main.querySelector(".strength");
    if (!bar) return;
    const strength = passwordStrength(fields.password);
    const labels = ["", "Weak", "Good", "Strong"];
    bar.className = `strength is-${strength}`;
    const label = bar.querySelector(".strength__label");
    if (label) label.textContent = strength > 0 ? `Password strength: ${labels[strength]}` : "";
  });
  main.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (pending) return;
    read(event.target);
    errors = {};
    const put = (key, message) => {
      if (message) errors[key] = message;
    };
    put("fullName", validateFullName(fields.fullName));
    put("mobile", validateMobile(fields.mobile));
    put("email", validateEmail(fields.email));
    put("password", validateNewPassword(fields.password));
    put("confirm", validateConfirmPassword(fields.password, fields.confirm));
    if (!terms) errors.terms = "Please agree to the Terms & Conditions to continue.";
    feedback = null;
    if (Object.keys(errors).length) {
      render();
      return;
    }
    pending = true;
    render();
    try {
      const result = await authService.register({
        fullName: fields.fullName.trim().replace(/\s+/g, " "),
        mobile: normalizeIdentifier(fields.mobile),
        email: fields.email.trim(),
        password: fields.password,
      });
      if (result.ok) {
        feedback = { tone: "success", message: `${result.message} Taking you to your profile…` };
        render();
        window.location.href = "/profile";
        return;
      }
      feedback = { tone: "error", message: result.message };
    } catch {
      feedback = { tone: "error", message: "Something went wrong. Please try again." };
    }
    pending = false;
    render();
  });
}

init();
