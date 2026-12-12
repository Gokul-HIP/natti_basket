/**
 * DEMO AUTHENTICATION. There is no auth backend.
 * Passwords and OTP codes are checked for shape only. They are never stored or sent.
 * A later PHP integration should replace these functions with real sign-in, SMS, and registration.
 */

import { isValidEmail, isValidMobile, normalizeMobile, squash } from "./validate.js";

export const PASSWORD_MIN_LENGTH = 8;
export const OTP_LENGTH = 6;
export const DEMO_DELAY_MS = 700;
export const OTP_RESEND_SECONDS = 30;

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

export function identifierKind(raw) {
  return String(raw).includes("@") ? "email" : "mobile";
}

export function normalizeIdentifier(raw) {
  return identifierKind(raw) === "mobile" ? normalizeMobile(raw) : String(raw).trim();
}

export function validateIdentifier(raw) {
  const value = String(raw).trim();
  if (!value) return "Enter your mobile number or email address.";
  if (identifierKind(value) === "email") return EMAIL_RE.test(value) ? undefined : "Enter a valid email address.";
  return isValidMobile(value) ? undefined : "Enter a valid 10-digit Indian mobile number (+91).";
}

export function validateMobile(raw) {
  if (!String(raw).trim()) return "Enter your mobile number.";
  return isValidMobile(raw) ? undefined : "Enter a valid 10-digit Indian mobile number (+91).";
}

export function validatePassword(raw) {
  if (!raw) return "Enter your password.";
  return raw.length < PASSWORD_MIN_LENGTH
    ? `Password must be at least ${PASSWORD_MIN_LENGTH} characters.`
    : undefined;
}

export function validateFullName(raw) {
  return squash(raw).length < 2 ? "Enter your full name." : undefined;
}

export function validateEmail(raw) {
  if (!String(raw).trim()) return "Enter your email address.";
  return isValidEmail(raw) ? undefined : "Enter a valid email address.";
}

export function validateNewPassword(raw) {
  if (!raw) return "Create a password.";
  if (raw.length < PASSWORD_MIN_LENGTH) return `Password must be at least ${PASSWORD_MIN_LENGTH} characters.`;
  if (!/[A-Za-z]/.test(raw) || !/\d/.test(raw)) return "Use a mix of letters and numbers.";
  return undefined;
}

export function validateConfirmPassword(password, confirm) {
  if (!confirm) return "Re-type your password.";
  return confirm === password ? undefined : "Passwords don't match.";
}

/** 0 empty, 1 weak, 2 good, 3 strong. Guidance only. */
export function passwordStrength(password) {
  if (!password) return 0;
  const basics = password.length >= PASSWORD_MIN_LENGTH && /[A-Za-z]/.test(password) && /\d/.test(password);
  const extra =
    password.length >= 12 || /[^A-Za-z0-9]/.test(password) || (/[a-z]/.test(password) && /[A-Z]/.test(password));
  return basics ? (extra ? 3 : 2) : 1;
}

export function validateOtp(raw) {
  return new RegExp(`^\\d{${OTP_LENGTH}}$`).test(raw) ? undefined : `Enter the ${OTP_LENGTH}-digit code.`;
}

const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

export const authService = {
  async signIn({ identifier, password }) {
    await wait(DEMO_DELAY_MS);
    const problem = validateIdentifier(identifier) ?? validatePassword(password);
    return problem
      ? { ok: false, message: problem }
      : { ok: true, message: "Demo sign-in complete. No real account was checked." };
  },
  async requestPasswordReset({ identifier }) {
    await wait(DEMO_DELAY_MS);
    const problem = validateIdentifier(identifier);
    return problem
      ? { ok: false, message: problem }
      : {
          ok: true,
          message: `Demo only: no message was sent. A live app would send reset instructions to ${normalizeIdentifier(identifier)}.`,
        };
  },
  async requestOtp({ mobile }) {
    await wait(DEMO_DELAY_MS);
    const problem = validateMobile(mobile);
    return problem
      ? { ok: false, message: problem }
      : { ok: true, message: "Demo only: no SMS was sent. Enter any 6-digit code to continue." };
  },
  async verifyOtp({ mobile, code }) {
    await wait(DEMO_DELAY_MS);
    const problem = validateMobile(mobile) ?? validateOtp(code);
    return problem
      ? { ok: false, message: problem }
      : { ok: true, message: "Demo sign-in complete. The code was not checked." };
  },
  async register({ fullName, mobile, email, password }) {
    await wait(DEMO_DELAY_MS);
    const problem =
      validateFullName(fullName) ?? validateMobile(mobile) ?? validateEmail(email) ?? validateNewPassword(password);
    return problem
      ? { ok: false, message: problem }
      : {
          ok: true,
          message: "Demo registration complete. No account was created and nothing was sent or stored.",
        };
  },
};
