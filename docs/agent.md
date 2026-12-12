# NaatiBasket — Account Session Management Implementation

<badge color="success">Implementation authorized</badge>

## 1. Objective

Implement two real account-security features in the existing NaatiBasket storefront profile:

1. **Sign Out From All Devices**
2. **Manage Devices**

Connect the existing profile UI to the Laravel authentication and database-session backend.

This authorization covers these two features only. It does not authorize a redesign of the login, registration, or other storefront pages.

## 2. Existing architecture — preserve

The project uses:

- Laravel 13.
- Livewire 4 and Blade.
- Laravel Fortify.
- A shared `web` authentication guard.
- Spatie Laravel Permission.
- Database-backed sessions.
- Existing `PasswordLoginService`.
- Existing `PostAuthenticationRedirector`.
- Existing customer and staff authentication.

Current session behaviour:
- Multiple simultaneous logins are allowed.
- A new login does not terminate existing sessions.
- Fortify `POST /logout` logs out the current session.
- `sessions.user_id` associates database sessions with authenticated users.
- Session records contain IP address, user agent and last activity.

Before implementation, inspect the actual current code, routes, middleware, session configuration, profile Livewire components and tests. Do not assume the previous reports describe every current implementation detail.

## 3. Feature A — Sign Out From All Devices

### Expected behaviour

When an authenticated user chooses **Sign Out From All Devices**:

1. Display a confirmation interface.
2. Require the user's current password before proceeding.
3. Validate the password securely on the server.
4. Apply rate limiting to password confirmation attempts.
5. Delete/invalidate all authenticated database sessions belonging to that user.
6. Log out the current session as well.
7. Invalidate the current session and regenerate its CSRF token.
8. Redirect to the shared `/login` page with a suitable success message.

The action must terminate sessions for both customers and staff accounts without affecting other users.

### Security requirements

- Verify the password using Laravel's configured password hashing mechanism.
- Never accept a user ID from the browser to determine which account's sessions to revoke.
- Derive the authenticated user from the current server-side guard.
- Protect the action with authentication middleware and CSRF protection.
- Do not expose session IDs.
- Do not use `logoutOtherDevices()` as a substitute for database-session revocation.
- Ensure the current session is also terminated.
- Handle concurrent requests and session writes safely.
- Do not accidentally create a still-authenticated session while revocation is completing.

## 4. Feature B — Manage Devices

Connect the profile's Manage Devices section to actual database-backed sessions.

### Session list

Display the authenticated user's active sessions, with:

- Device/browser description.
- Operating system where reasonably detectable.
- IP address.
- Last active time.
- Current device identification.
- Individual Sign Out action.

Example:

| Device | Last active | Action |
|---|---|---|
| Windows · Chrome | Current session | Current device |
| Android · Chrome | 10 minutes ago | Sign Out |
| iPhone · Safari | Yesterday | Sign Out |

The displayed information must be derived from actual session records.

### Current device detection

- Identify the current session using the server-side current session ID.
- Never expose that ID in HTML, Livewire state, API responses or logs.
- Label the current device clearly.
- Do not allow an individual Sign Out action to accidentally terminate a different session.

### Individual session termination

When the user selects Sign Out for another device:

1. Confirm the action where appropriate.
2. Verify that the target session belongs to the authenticated user.
3. Delete only that session.
4. Leave every other session untouched.
5. Refresh the displayed session list.
6. Display a success or failure message.

If the user chooses to terminate the current device instead, use the existing Fortify logout flow and redirect to `/login`.

### Stale sessions

Respect Laravel's configured session lifetime and existing session cleanup behaviour.

Do not claim that expired or abandoned sessions are active devices. Use the existing session lifecycle and avoid introducing an unrelated session-cleanup subsystem.

## 5. Profile UI integration

The storefront profile currently has demo JavaScript for some profile actions.

Replace only the relevant demo behaviour for:

- Sign Out From All Devices.
- Manage Devices.
- Individual device Sign Out.

Requirements:
- Preserve the existing profile design, layout, typography, colours, content and responsive behaviour.
- Use Livewire-compatible Blade interactions.
- Keep the existing Sign Out action connected to Fortify `POST /logout`.
- Use the existing profile page and its current navigation structure.
- Add password confirmation using the existing visual language.
- Provide loading states, validation messages, empty states and action feedback.
- Ensure keyboard accessibility and appropriate confirmation semantics.
- Remove local-only `localStorage` clearing as a substitute for server-side session revocation.

Do not redesign unrelated profile sections.

## 6. Authorization and data isolation

This functionality must work safely for the shared authentication system.

- Customers can see and manage only their own sessions.
- Administrators and staff can manage only their own sessions through their account profile.
- One user's action must never affect another user's sessions.
- Do not give staff a way to manage another employee's sessions.
- Preserve existing account-status and authorization middleware.
- Suspended or inactive accounts must not regain access through session-management actions.

## 7. Implementation architecture

Prefer the existing Livewire and service patterns.

Inspect whether a dedicated service is appropriate, for example:

- `SessionManagementService`
- A focused Livewire profile/session component.
- Form request or validation patterns already used in the project.

Do not add unnecessary controllers, dependencies, packages or duplicate authentication logic.

Use database-backed sessions already configured by the project.

If the existing schema or session driver cannot safely support the requirements, stop and report the specific limitation before changing architecture.

## 8. Required tests

Add automated tests for the following cases.

### Sign Out From All Devices

- Successful password confirmation invalidates all sessions.
- Current session is invalidated.
- Other devices are logged out.
- Incorrect password does not revoke any session.
- Unauthenticated users cannot invoke the action.
- Password confirmation is rate-limited.
- Another user's sessions remain untouched.
- The user is redirected to `/login` after successful revocation.

### Manage Devices

- A user sees their own sessions.
- A user cannot see another user's sessions.
- Current device is correctly identified.
- Device metadata is displayed safely.
- Individual termination removes only the selected session.
- Individual termination cannot remove another user's session.
- Individual termination cannot accidentally target the wrong session.
- Current-device logout uses the existing Fortify logout flow.
- Empty session lists display correctly.
- Expired sessions are not misleadingly presented as active.

### Regression

- Multiple simultaneous logins remain supported.
- A new login does not terminate existing sessions.
- Existing customer login works.
- Existing staff/admin login works.
- Existing agronomist and Delivery Partner authentication remains intact.
- Existing Fortify logout still works.
- Existing role redirects remain unchanged.
- Existing account-status enforcement remains effective.

Run the existing authentication and admin authorization tests as well as the new tests.

## 9. Explicit exclusions

Do not:
- Redesign login or registration.
- Change the unified authentication architecture.
- Change customer registration rules.
- Change OTP or password-reset functionality.
- Change roles, permissions or account provisioning.
- Modify admin or agronomist dashboards.
- Start Phase 11.
- Implement unrelated customer profile features.
- Add single-device login restrictions.
- Automatically log users out when they sign in elsewhere.
- Commit changes.

## 10. Acceptance criteria

Implementation is complete only when:

1. Sign Out terminates the current session only.
2. Sign Out From All Devices terminates every session belonging to the account, including the current one.
3. Manage Devices displays actual server-side session records.
4. Individual device termination affects only the selected session.
5. Users cannot access or terminate another user's sessions.
6. Password confirmation and rate limiting work.
7. The original profile design is preserved.
8. Existing authentication and role-based access tests pass.
9. New session-management tests pass.
10. No unrelated project files or existing user changes are overwritten.

## 11. Final report

Provide:
- Architecture and files changed.
- Routes and Livewire components added or modified.
- Database/session implementation details.
- Password confirmation and rate-limiting behaviour.
- Desktop and mobile profile screenshots.
- Automated test commands and exact results.
- Verification of customer, staff and admin session isolation.
- Git branch, commit and working-tree status.

**Stop after implementing and verifying these two account-security features. Do not commit.**