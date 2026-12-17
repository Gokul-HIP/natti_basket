# NaatiBasket — Notification Sound and Browser Notification Permission Fix

## Objective

Fix and verify the existing Notifications Phase 2 implementation. Reverb and real-time notification delivery are already working.

**Important user requirement:** The notification bell should retain its intended pleasant notification sound. I am currently hearing a generic beep sound. Do not accept that beep as the final sound or replace the existing bell sound with another generic beep.

Do not rebuild the notification system. Audit and correct the existing implementation.

### 1. Diagnose and restore the notification bell sound first

Inspect:

- `public/admin/js/notifications-realtime.js`
- Notification bell Livewire component and Blade view.
- Topbar notification dropdown.
- Existing Web Audio API implementation.
- Previous sound implementation, if available in Git history or existing project assets.
- Browser audio initialization and user-interaction handling.

**Sound requirements:**

1. Identify why the current sound is a generic beep.
2. Check whether the original bell sound was replaced by oscillator-generated tones.
3. If an original bell sound or asset exists, preserve and restore it rather than replacing it.
4. If the original sound is unavailable, create a pleasant, recognizable bell/chime sound—not a plain electronic beep.
5. Keep it short, clear and professional, suitable for an admin notification.
6. Ensure the sound is audible at a reasonable volume without being harsh.
7. AudioContext must be created or resumed after a valid user interaction.
8. AudioContext must not remain suspended.
9. Verify actual audio playback, not merely AudioContext creation.
10. Play sound only when `notification_sound_enabled` is true.
11. Duplicate notification IDs must never play duplicate sounds.
12. Initial page loading and reconnecting must not play sounds.
13. Catch and log audio errors for debugging.

Do not rely on the browser tab speaker icon as proof of audible playback.

**Do not change the sound design again without comparing it with the existing/original sound.**

### 2. Browser notification permission

Use the browser Notifications API.

Preserve the corrected behavior:

- The Enable button must call `Notification.requestPermission()` synchronously from its click handler.
- Do not await `unlockAudio()` or perform other asynchronous operations before requesting permission.
- Handle the returned Promise afterward.
- Audio unlocking may happen after the permission request has been initiated.
- Handle `default`, `granted`, `denied`, and unsupported states correctly.
- If already granted, show Enabled without requesting again.
- If denied, show Blocked and instructions for Chrome Site Settings.
- Do not repeatedly request permission when denied.
- Do not request permission automatically during page load or login.

Keep a separate control in the existing topbar notification dropdown:

- Label: Enable Browser Notifications.
- Show enabled status when permission is granted.
- Show blocked status when permission is denied.
- Explain how to change browser settings when permission is denied.

Ensure Alpine/Livewire event handling preserves browser user activation.

### 3. Desktop notifications

When a genuinely new real-time notification arrives:

- Continue updating the in-app notification dropdown and unread count.
- If browser permission is granted, show a desktop notification.
- Use the notification title and short message.
- Do not expose unnecessary customer personal information.
- Clicking the desktop notification should open its authorized application destination.
- Prevent duplicate desktop notifications for the same notification ID.
- Do not replay old notifications after reconnection.
- Prefer displaying desktop notifications when the page is in the background or not focused.

### 4. Separate preferences

Keep these controls independent:

- In-app notification delivery.
- Notification sound preference.
- Browser desktop notification permission.

Do not confuse browser permission with `users.notification_sound_enabled`.

Do not introduce a database column for browser permission. The browser manages permission per origin.

### 5. Security and compatibility

- Keep private Reverb channels and recipient authorization unchanged.
- Preserve Admin, Local Store Manager and Delivery Partner notification targeting.
- Do not expose notifications to other users.
- Ensure functionality works on supported desktop browsers.
- Gracefully handle browsers that do not support the Notifications API.

### 6. Tests and browser verification

Verify:

1. Sound enabled: a new notification plays the intended bell/chime sound.
2. Sound disabled: no sound plays.
3. Sound preference persists after reload.
4. Sound is not a generic beep; verify the actual sound by listening.
5. Permission `default`: clicking Enable invokes `Notification.requestPermission()` directly during the click interaction.
6. Permission `granted`: Enabled appears without another permission request.
7. Permission `denied`: Blocked and browser settings instructions appear.
8. Duplicate events do not produce duplicate sounds or desktop notifications.
9. Reconnection does not replay old notifications.
10. Admin, Store Manager and Delivery Partner continue receiving only their authorized notifications.
11. Existing notification tests remain green.

**Permission verification already reported:**

- The agent tested `http://localhost:8000` using the real Notifications API.
- Chromium returned `granted`.
- The Enable click invoked `Notification.requestPermission()` and the UI changed to Enabled.
- The tested origins already had granted permission.
- The `default` state with a fresh native Chrome prompt has not yet been conclusively verified.
- Denied-state UI was tested by forcing the permission getter, not by changing the actual browser permission.

**Remaining browser verification:**

1. Set the site's Notifications permission to Ask/default in Chrome Site Settings.
2. Reload the application.
3. Click Enable Browser Notifications.
4. Confirm Chrome displays its native Allow/Block prompt.
5. Test Allow and confirm Enabled.
6. Test Block and confirm Blocked with settings instructions.
7. Confirm desktop notifications work for new background notifications.
8. Listen to the actual notification sound and confirm it is the intended bell/chime, not a generic beep.

Do not claim sound works merely because an AudioContext exists or a speaker icon appears. Human listening verification is required.

### 7. Repository safety

- Preserve all existing dirty files and unrelated changes.
- Do not reset, stash or clean.
- Do not modify unrelated modules.
- Do not run migrations unless genuinely required and explicitly approved.
- Use `naatibasket_test` for any database testing.
- Do not migrate `naatibasket`.
- Do not commit, push or deploy.

### 8. Final report

Report:

- Why the generic beep was playing.
- Whether the original bell sound was found and restored.
- The final sound implementation and why it sounds like a bell/chime.
- Whether the sound was actually listened to and verified.
- Root cause and fix for browser permission handling.
- Actual `Notification.permission` values tested.
- Whether the native Chrome prompt was displayed.
- Desktop notification verification results.
- Files changed and tests executed.
- Remaining limitations.

Do not mark complete until the intended bell sound is audibly verified and browser desktop notifications have been tested in a real browser.