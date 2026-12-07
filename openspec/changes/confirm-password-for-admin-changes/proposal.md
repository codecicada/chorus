# Proposal

- Setting or removing a grant, setting the fallback grant and switching OAuth need a recent password confirmation (Nextcloud's non-strict `PasswordConfirmationRequired`).
- The admin page asks for the password before each change and says clearly when confirmation is missing.
- Read-only routes and occ commands are unchanged.

## Why

A stolen admin session, or an XSS elsewhere on the instance, can widen every user's grants or switch OAuth on without knowing the password. Nextcloud asks for the password before comparable admin changes.

## Non-goals

- Strict confirmation (the password in every request).
- User-side OAuth revocation and token revocation on password change (separate changes).

## Impact

Admin API clients that sign in with an app password get 403 on writes; Basic auth with the login password still works. The admin page shows Nextcloud's password dialog when the last confirmation is older than 30 minutes.
