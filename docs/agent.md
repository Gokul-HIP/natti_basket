# NaatiBasket — Account Session Management and Home Header Authentication State

## 1. Existing implementation status

The following account-security features are already implemented on the storefront profile:

- Sign Out — current device only, through Fortify `POST /logout`.
- Sign Out From All Devices — password confirmation and server-side session revocation.
- Manage Devices — database-backed active session list.
- Individual device Sign Out — ownership-checked session revocation.

Implementation reported:
- `App\Services\Auth\SessionManagementService`
- `App\Livewire\Storefront\Profile`
- `tests/Feature/AccountSessionManagementTest.php`

Latest reported tests: 34 passed, 212 assertions.

Do not rewrite or unnecessarily modify these working features.

## 2. New requirement — Home page authentication-aware header

Update the storefront home page header so its account action reflects the user's actual authentication state.

### When the user is logged out

- Display a **Sign In** button in the header.
- Do not display the profile icon.
- The Sign In button must navigate to `/login`.
- Preserve the existing header layout and visual style.

### When the user is logged in

- Display the existing profile icon.
- Do not display the Sign In button.
- The profile icon must navigate to `/profile`.
- Preserve the existing icon, styling and interaction.

### Dynamic authentication state

The header must reflect authentication changes correctly:

- After successful login, replace Sign In with the profile icon.
- After normal logout, replace the profile icon with Sign In.
- After Sign Out From All Devices, the logged-out browser must show Sign In.
- After session expiration or account deactivation, the logged-out state must show Sign In.
- The state must be based on Laravel's authenticated user/session, not localStorage or a JavaScript-only flag.

Do not require a manual browser refresh to update the header after authentication actions. Use the existing Livewire/navigation lifecycle or an appropriate minimal integration.

## 3. Implementation constraints

- Inspect the existing storefront header partial and layout before editing.
- Preserve the original storefront header design.
- Do not duplicate the header or create a second authentication system.
- Do not change login or registration UI.
- Do not alter Fortify authentication routes or role redirects.
- Keep the admin and agronomist headers unchanged.
- Ensure guest users can access the home page.
- Ensure authenticated customers and staff see the correct account action.
- Do not expose user or session identifiers to the browser.
- Do not use localStorage as the source of authentication truth.

## 4. Required verification

Test the following scenarios:

| Scenario | Expected header |
|---|---|
| Guest opens home page | Sign In button |
| Customer logs in | Profile icon |
| Customer logs out | Sign In button |
| Staff logs in | Profile icon |
| User signs out from all devices | Sign In button |
| Session expires | Sign In button |
| Authenticated user visits home page directly | Profile icon |

Also verify:
- Sign In navigates to `/login`.
- Profile icon navigates to `/profile`.
- Desktop and mobile header layouts remain correct.
- Existing header navigation and storefront interactions still work.
- Existing authentication and session-management tests continue passing.

## 5. Scope restrictions

This is a focused storefront header change.

Do not:
- Redesign the home page.
- Redesign the header.
- Modify login or registration pages.
- Change session-management behaviour.
- Change multi-device login policy.
- Modify admin or agronomist UI.
- Start Phase 11.
- Commit changes.

## 6. Final report

Provide:
- Exact files changed.
- How the authenticated state is determined.
- How the header updates after login and logout.
- Desktop and mobile screenshots for guest and authenticated states.
- Test commands and results.
- Git status.

**Implement only this header authentication-state requirement, verify it, and stop. Preserve all existing uncommitted work.**