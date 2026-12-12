# NaatiBasket — Authentication UI Restoration

## Objective

The unified authentication backend is implemented, but the original storefront login and registration UI has been changed and some original content or elements have been removed.

**Correct this without changing or weakening the authentication implementation.**

The required outcome is:

- Restore the original storefront login design.
- Restore the original storefront registration design.
- Preserve every original UI section and element.
- Connect the restored forms to the existing unified authentication backend.
- Keep the same login page for customers, employees, administrators and agronomists.

**UI preservation has priority. Do not redesign, simplify or replace the original frontend.**

## 1. Establish the original design reference

The original storefront source is available at:

`C:\xampp\htdocs\naati-basket-html-main`

The pre-authentication Laravel storefront was also available at commit:

`8b08dcb`

Before editing:

1. Inspect the original `login.php` and `register.php` from the supplied frontend package.
2. Inspect their CSS, JavaScript, icons, images and referenced components.
3. Inspect the corresponding Laravel Blade pages and layouts at the pre-authentication commit.
4. Compare these against the current implementation at `7db3cf5`.
5. Identify every removed, modified or simplified element.

Do not assume the current login and registration templates are accurate design references.

## 2. Restore the login UI exactly

Restore the original storefront login page, including:

- Original page layout and column structure.
- Original logo and branding.
- Original headings and descriptive text.
- Original typography and font hierarchy.
- Original colors and background.
- Original spacing, padding and alignment.
- Original input styling.
- Original buttons and button states.
- Original icons and illustrations.
- Original responsive/mobile layout.
- Original footer and navigation elements.
- Original decorative elements and visual sections.
- All other original content and elements.

Restore all login UI sections that existed before authentication integration.

Do not remove an element simply because it is not required for authentication.

### Authentication functionality to connect

Within the restored original design, connect:

- Email or mobile number + password.
- OTP login option.
- Forgot password by email.
- Mobile password recovery availability message when SMS is not configured.
- Links to customer registration.

Use the original interaction patterns wherever possible.

If the original page has tabs, switches, password visibility controls, or modal dialogs, preserve them.

Do not replace the original page with a generic login form.

## 3. Restore the registration UI exactly

Restore the original storefront registration design, including all original visual sections and elements.

Preserve:

- Original page layout.
- Branding and logo.
- Headings and descriptive text.
- Original typography.
- Original colors.
- Original input styles.
- Original buttons.
- Original icons and illustrations.
- Original responsive behaviour.
- Original footer and navigation.
- All other original registration-page elements.

Connect the existing registration backend to these original form fields:

| Field | Backend requirement |
|---|---|
| Full name | Required |
| Mobile number | Required and unique |
| Email address | Required and unique |
| Password | Required |
| Confirm password | Must match |
| Terms and conditions | Required acceptance |

If the original design already contains these fields, retain their exact presentation.

If a required backend field is missing from the original design, add it using the existing design language without changing the page structure unnecessarily.

Do not remove existing registration content or elements to make room for backend fields.

## 4. Preserve the authentication implementation

The following implementation already exists and must continue working:

- `/login` shared login route.
- `/storefront/login` redirect.
- `/register` customer registration.
- `PasswordLoginService`.
- `CustomerPortalService`.
- `PostAuthenticationRedirector`.
- Email/mobile password login.
- Email OTP login.
- Email password reset.
- Terms acceptance.
- Customer-only public registration.
- Existing employee role assignment.
- Existing Spatie permissions.
- Existing account status checks.
- Existing Fortify integration.
- Existing session security.

Do not rewrite these services or introduce a second authentication implementation.

Do not modify the role-based redirect rules.

Do not change database migrations or authentication schemas as part of this UI restoration unless a specific integration defect is discovered and reported first.

## 5. Livewire integration

Keep the restored pages as Livewire-compatible Blade views.

Use existing Livewire properties, validation and action methods to connect the original form elements.

Important:

- Preserve the original HTML structure and CSS classes.
- Add `wire:model` or equivalent bindings without changing the original visual presentation.
- Connect submit buttons to existing authentication actions.
- Preserve existing JavaScript interactions.
- Avoid duplicate event listeners.
- Avoid unnecessary `wire:ignore`.
- Ensure Livewire validation errors appear within the original design.
- Ensure loading and disabled states use the original button styling.
- Preserve password visibility toggles.
- Preserve all responsive behaviour.

Do not rewrite the original CSS just to accommodate Livewire.

## 6. CSS and JavaScript protection

Inspect these directories:

- `resources/storefront/css/`
- `resources/storefront/js/`
- `public/storefront/css/`
- `public/storefront/js/`

Restore any original login or registration styling and interactions that were accidentally removed or changed.

Requirements:

- Do not modify admin CSS or JavaScript.
- Do not change the overall storefront design tokens.
- Do not introduce a new generic authentication stylesheet that replaces the original styles.
- Do not remove existing frontend JavaScript functionality.
- Keep public assets synchronized with their source files if any changes are necessary.

If the original styles were not changed and the issue is caused by Blade markup or class removal, fix the markup rather than rewriting CSS.

## 7. Visual verification

Compare the restored login and registration pages against the original supplied frontend.

Check desktop and mobile layouts.

Verify:

1. Original visual layout is restored.
2. No original section is missing.
3. Original typography and colors are preserved.
4. Original input and button styling is preserved.
5. Original icons and images are present.
6. Original responsive behaviour is preserved.
7. Password visibility works.
8. Email/mobile password login works.
9. OTP login by email works.
10. Forgot-password email flow works.
11. Customer registration works.
12. Terms acceptance validation works.
13. Validation errors do not break the layout.
14. Loading states do not break the design.
15. Staff and customer login still use the same page.

Do not claim exact visual restoration without comparing screenshots or the actual rendered pages.

## 8. Strict exclusions

Do not:

- Redesign the login page.
- Redesign the registration page.
- Remove original content or UI elements.
- Simplify the supplied frontend.
- Change the authentication architecture.
- Change staff roles or permissions.
- Modify admin layouts.
- Modify agronomist layouts.
- Modify Phase 10 or Phase 11.
- Implement cart, checkout or order backend logic.
- Modify unrelated storefront pages.
- Install dependencies.
- Commit changes.

## 9. Final report

Provide:

- Original login elements restored.
- Original registration elements restored.
- Elements that were previously missing or changed.
- Files modified.
- CSS and JavaScript changes.
- Authentication functionality preserved.
- Desktop visual comparison results.
- Mobile visual comparison results.
- Authentication test results.
- Confirmation that existing staff/admin access still works.
- Git status before and after.

Preserve all unrelated uncommitted changes.

**Stop after restoring and verifying the original login and registration UI.**