import {
  OTP_LENGTH,
  OTP_RESEND_SECONDS,
  authService,
  identifierKind,
  normalizeIdentifier,
  validateIdentifier,
  validateOtp,
  validatePassword,
} from "../auth.js";
import { icon } from "../icons.js";
import { fillIcons } from "../icons.js";
import { mountChrome } from "../layout.js";

let tab = "signin";
let otpMode = false;
let otpStep = "mobile";
let identifier = "";
let password = "";
let remember = false;
let showPassword = false;
let mobile = "";
let code = "";
let errors = {};
let feedback = null;
let pending = false;
let cooldown = 0;
let timer = null;

function setFeedback(next) {
  feedback = next;
}

function startCooldown() {
  cooldown = OTP_RESEND_SECONDS;
  clearInterval(timer);
  timer = setInterval(() => {
    cooldown -= 1;
    if (cooldown <= 0) {
      cooldown = 0;
      clearInterval(timer);
    }
    render();
  }, 1000);
}

function escapeText(value) {
  return String(value)
    .replaceAll("&", "&amp;")
    .replaceAll("<", "&lt;")
    .replaceAll(">", "&gt;")
    .replaceAll('"', "&quot;");
}

function feedbackHtml() {
  if (!feedback) return "";
  return `<p class="auth-feedback is-${feedback.tone}" role="status">${escapeText(feedback.message)}</p>`;
}

function fieldControl({ id, name, type = "text", value, placeholder = "", autocomplete = "", iconName, prefix = "", trailing = "", invalid = false, inputMode = "" }) {
  const classes = ["field-control"];
  if (prefix) classes.push("field-control--prefix");
  if (trailing) classes.push("field-control--trailing");
  return `<div class="${classes.join(" ")}">
    <span class="field-control__icon" aria-hidden="true">${icon(iconName, "icon-4")}</span>
    ${prefix ? `<span class="field-control__prefix" aria-hidden="true">${escapeText(prefix)}</span>` : ""}
    <input id="${id}" name="${name}" type="${type}" ${autocomplete ? `autocomplete="${autocomplete}"` : ""} ${inputMode ? `inputmode="${inputMode}"` : ""} value="${escapeText(value)}" placeholder="${escapeText(placeholder)}" ${invalid ? 'aria-invalid="true"' : ""}>
    ${trailing}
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
    <p class="promo-rate">${icon("star", "icon-3 icon-fill")} <b>Rated 4.9/5</b> <span>·</span> <span>by 25,000+ Bengaluru homes</span></p>
    <h2>Taste authentic heirloom flavors grown with care by Karnataka family farms.</h2>
    <p>Direct harvest routes from Chikkaballapur, Kolar, and Ramanagara guarantee dewy-fresh greens and naturally ripened native vegetables on your doorstep every morning.</p>
    <ul class="promo-benefits">
      <li>${icon("tractor", "icon-5")}<b>100% Native</b><span>Zero Hybrid Strains</span></li>
      <li>${icon("clock", "icon-5")}<b>Harvest to Door</b><span>Under 18 Hours</span></li>
      <li>${icon("badge-check", "icon-5")}<b>Fair Farm Price</b><span>Direct Farmer Value</span></li>
    </ul>
  </aside>`;
}

function demoNote() {
  return `<p class="auth-demo">${icon("info", "icon-3")} Demo mode: no real account is checked and no password, code or message is stored or sent.</p>`;
}

function render() {
  const main = document.getElementById("main");
  main.innerHTML = `<div class="wrap auth-top">
    <div class="auth-grid">
      <section class="plain-card auth-card">
        <div class="auth-tabs" role="tablist">
          <button type="button" role="tab" aria-selected="${tab === "signin"}" data-tab="signin">${icon("lock-keyhole", "icon-4")} Sign In</button>
          <button type="button" role="tab" aria-selected="${tab === "reset"}" data-tab="reset">${icon("key-round", "icon-4")} Reset Password</button>
        </div>
        ${tab === "reset" ? resetHtml() : otpMode ? otpHtml() : signInHtml()}
        ${demoNote()}
      </section>
      ${promoCard()}
    </div>
  </div>
  ${benefitStrip()}`;
  fillIcons(main);
}

function signInHtml() {
  return `<div class="auth-copy">
      <span class="auth-chip"><span class="auth-chip__dot" aria-hidden="true"></span> Fresh Harvest Access</span>
      <h1>Welcome Back!</h1>
      <p class="muted">Sign in to your ${(window.NAATI_BRAND?.name || "Naati Fresh")} account and continue shopping fresh.</p>
    </div>
    <form id="signin-form" novalidate>
      <div class="field">
        <label for="identifier">Mobile Number or Email Address</label>
        ${fieldControl({
          id: "identifier",
          name: "identifier",
          value: identifier,
          placeholder: "Mobile number (+91) or email",
          autocomplete: "username",
          iconName: "user",
          inputMode: "email",
          invalid: Boolean(errors.identifier),
        })}
        ${errors.identifier ? `<p class="field-error" role="alert">${escapeText(errors.identifier)}</p>` : ""}
      </div>
      <div class="field">
        <label for="password">Password</label>
        ${fieldControl({
          id: "password",
          name: "password",
          type: showPassword ? "text" : "password",
          value: password,
          placeholder: "Enter your password",
          autocomplete: "current-password",
          iconName: "lock-keyhole",
          invalid: Boolean(errors.password),
          trailing: `<button type="button" class="field-control__toggle" data-toggle-password aria-label="${showPassword ? "Hide password" : "Show password"}" aria-pressed="${showPassword}">${icon(showPassword ? "eye-off" : "eye", "icon-4")}</button>`,
        })}
        ${errors.password ? `<p class="field-error" role="alert">${escapeText(errors.password)}</p>` : ""}
      </div>
      <div class="row-between">
        <label class="check-row"><input type="checkbox" name="remember" ${remember ? "checked" : ""}> Remember Me</label>
        <button type="button" class="text-link" data-forgot>Forgot Password?</button>
      </div>
      ${feedbackHtml()}
      <button type="submit" class="btn btn-primary btn-block" ${pending ? "disabled" : ""}>${pending ? "Signing in…" : `Login ${icon("arrow-right", "icon-4")}`}</button>
      <p class="or-line"><span>Or sign in with OTP</span></p>
      <button type="button" class="btn btn-secondary btn-block" data-otp ${pending ? "disabled" : ""}>${icon("smartphone", "icon-4")} Sign in via One-Time Password (OTP)</button>
      <p class="auth-switch`>New to ${(window.NAATI_BRAND?.name || "Naati Fresh")}? <a href=`/register">Create an Account</a></p>
    </form>`;
}

function otpHtml() {
  if (otpStep === "mobile") {
    return `<div class="auth-copy">
        <span class="auth-chip"><span class="auth-chip__dot" aria-hidden="true"></span> One-Time Password</span>
        <h1>Sign in with OTP</h1>
        <p class="muted">Enter your mobile number to get a one-time code.</p>
      </div>
      <form id="otp-mobile" novalidate>
        <div class="field">
          <label for="otp-mobile-input">Mobile Number</label>
          ${fieldControl({
            id: "otp-mobile-input",
            name: "mobile",
            type: "tel",
            value: mobile,
            placeholder: "+91 98450 12345",
            autocomplete: "tel",
            iconName: "smartphone",
            invalid: Boolean(errors.mobile),
          })}
          ${errors.mobile ? `<p class="field-error" role="alert">${escapeText(errors.mobile)}</p>` : ""}
        </div>
        ${feedbackHtml()}
        <button type="submit" class="btn btn-primary btn-block" ${pending ? "disabled" : ""}>${pending ? "Sending…" : "Send OTP"}</button>
        <button type="button" class="auth-back" data-back>${icon("arrow-left", "icon-4")} Back to password sign-in</button>
      </form>`;
  }
  return `<div class="auth-copy">
      <span class="auth-chip"><span class="auth-chip__dot" aria-hidden="true"></span> One-Time Password</span>
      <h1>Sign in with OTP</h1>
      <p class="muted">Enter the ${OTP_LENGTH}-digit code for ${escapeText(normalizeIdentifier(mobile))}.</p>
    </div>
    <form id="otp-code" novalidate>
      <div class="field">
        <p id="otp-label" class="field__label-row"><label>One-Time Password</label></p>
        <div class="otp-row" role="group" aria-labelledby="otp-label">${Array.from({ length: OTP_LENGTH }, (_, index) => `<input inputmode="numeric" maxlength="1" aria-label="Digit ${index + 1}" data-otp-digit="${index}" value="${escapeText(code[index] || "")}" ${pending ? "disabled" : ""}>`).join("")}</div>
        ${errors.code ? `<p class="field-error" role="alert">${escapeText(errors.code)}</p>` : ""}
      </div>
      ${feedbackHtml()}
      <button type="submit" class="btn btn-primary btn-block" ${pending ? "disabled" : ""}>${pending ? "Verifying…" : "Verify OTP"}</button>
      <div class="otp-meta">
        <button type="button" class="text-link" data-resend ${cooldown > 0 || pending ? "disabled" : ""}>${cooldown > 0 ? `Resend OTP in 0:${String(cooldown).padStart(2, "0")}` : "Resend OTP"}</button>
        <button type="button" class="text-link is-muted" data-change-mobile>Change number</button>
      </div>
      <button type="button" class="auth-back" data-back>${icon("arrow-left", "icon-4")} Back to password sign-in</button>
    </form>`;
}

function resetHtml() {
  return `<div class="auth-copy">
      <span class="auth-chip"><span class="auth-chip__dot" aria-hidden="true"></span> Account Recovery</span>
      <h1>Reset Password</h1>
      <p class="muted">Enter the mobile number or email linked to your ${(window.NAATI_BRAND?.name || "Naati Fresh")} account and we'll send you reset instructions.</p>
    </div>
    <form id="reset-form" novalidate>
      <div class="field">
        <label for="reset-id">Mobile Number or Email Address</label>
        ${fieldControl({
          id: "reset-id",
          name: "identifier",
          value: identifier,
          placeholder: "Mobile number (+91) or email",
          autocomplete: "username",
          iconName: "user",
          inputMode: "email",
          invalid: Boolean(errors.identifier),
        })}
        ${errors.identifier ? `<p class="field-error" role="alert">${escapeText(errors.identifier)}</p>` : ""}
      </div>
      ${feedbackHtml()}
      <button type="submit" class="btn btn-primary btn-block" ${pending ? "disabled" : ""}>${pending ? "Sending…" : `Send Reset Instructions ${icon("send", "icon-4")}`}</button>
      <button type="button" class="auth-back" data-tab="signin">${icon("arrow-left", "icon-4")} Back to sign in</button>
    </form>`;
}

async function run(action) {
  if (pending) return;
  pending = true;
  render();
  try {
    await action();
  } catch {
    setFeedback({ tone: "error", message: "Something went wrong. Please try again." });
  }
  if (!feedback || feedback.tone !== "success" || !String(feedback.message).includes("Taking you")) {
    pending = false;
    render();
  }
}

function goProfile(message) {
  setFeedback({ tone: "success", message: `${message} Taking you to your profile…` });
  pending = true;
  render();
  window.location.href = "/profile";
}

function syncSignInForm(form) {
  if (!form) return;
  identifier = form.identifier?.value ?? identifier;
  password = form.password?.value ?? password;
  remember = Boolean(form.remember?.checked);
}

function init() {
  mountChrome({ home: false });
  render();
  const main = document.getElementById("main");
  main.addEventListener("click", (event) => {
    const nextTab = event.target.closest("[data-tab]");
    if (nextTab) {
      tab = nextTab.dataset.tab;
      otpMode = false;
      errors = {};
      feedback = null;
      render();
      return;
    }
    if (event.target.closest("[data-forgot]")) {
      tab = "reset";
      errors = {};
      feedback = null;
      render();
      return;
    }
    if (event.target.closest("[data-otp]")) {
      otpMode = true;
      otpStep = "mobile";
      mobile = identifier && identifierKind(identifier) === "mobile" ? identifier : "";
      errors = {};
      feedback = null;
      render();
      return;
    }
    if (event.target.closest("[data-back]")) {
      otpMode = false;
      errors = {};
      feedback = null;
      render();
      return;
    }
    if (event.target.closest("[data-change-mobile]")) {
      otpStep = "mobile";
      errors = {};
      feedback = null;
      render();
      return;
    }
    if (event.target.closest("[data-toggle-password]")) {
      syncSignInForm(main.querySelector("#signin-form"));
      showPassword = !showPassword;
      render();
      return;
    }
    if (event.target.closest("[data-resend]")) {
      run(async () => {
        const result = await authService.requestOtp({ mobile: normalizeIdentifier(mobile) });
        if (!result.ok) {
          setFeedback({ tone: "error", message: result.message });
          return;
        }
        code = "";
        startCooldown();
        setFeedback({ tone: "info", message: `A new demo code is ready. ${result.message}` });
      });
    }
  });
  main.addEventListener("input", (event) => {
    const digit = event.target.closest("[data-otp-digit]");
    if (!digit) return;
    const index = Number(digit.dataset.otpDigit);
    const value = digit.value.replace(/\D/g, "").slice(-1);
    const chars = Array.from({ length: OTP_LENGTH }, (_, i) => code[i] || "");
    chars[index] = value;
    code = chars.join("");
    digit.value = value;
    if (value && digit.nextElementSibling) digit.nextElementSibling.focus();
  });
  main.addEventListener("submit", (event) => {
    event.preventDefault();
    if (event.target.id === "signin-form") {
      identifier = event.target.identifier.value;
      password = event.target.password.value;
      remember = event.target.remember.checked;
      errors = {};
      const idErr = validateIdentifier(identifier);
      const pwErr = validatePassword(password);
      if (idErr) errors.identifier = idErr;
      if (pwErr) errors.password = pwErr;
      feedback = null;
      if (idErr || pwErr) {
        render();
        return;
      }
      run(async () => {
        const result = await authService.signIn({ identifier: identifier.trim(), password, remember });
        if (result.ok) goProfile(result.message);
        else setFeedback({ tone: "error", message: result.message });
      });
      return;
    }
    if (event.target.id === "otp-mobile") {
      mobile = event.target.mobile.value;
      errors = {};
      feedback = null;
      run(async () => {
        const result = await authService.requestOtp({ mobile: normalizeIdentifier(mobile) });
        if (!result.ok) {
          errors.mobile = result.message;
          setFeedback({ tone: "error", message: result.message });
          return;
        }
        code = "";
        otpStep = "code";
        startCooldown();
        setFeedback({ tone: "info", message: result.message });
      });
      return;
    }
    if (event.target.id === "otp-code") {
      const problem = validateOtp(code);
      errors = problem ? { code: problem } : {};
      if (problem) {
        render();
        return;
      }
      run(async () => {
        const result = await authService.verifyOtp({ mobile: normalizeIdentifier(mobile), code });
        if (result.ok) goProfile(result.message);
        else setFeedback({ tone: "error", message: result.message });
      });
      return;
    }
    if (event.target.id === "reset-form") {
      identifier = event.target.identifier.value;
      const problem = validateIdentifier(identifier);
      errors = problem ? { identifier: problem } : {};
      feedback = null;
      if (problem) {
        render();
        return;
      }
      run(async () => {
        const result = await authService.requestPasswordReset({ identifier: identifier.trim() });
        setFeedback({ tone: result.ok ? "success" : "error", message: result.message });
      });
    }
  });
}

init();
