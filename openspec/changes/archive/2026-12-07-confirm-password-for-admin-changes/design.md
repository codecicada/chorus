# Design

## Context

`GrantsApiController` and `OAuthSettingsApiController` are admin-only, CSRF-protected OCS controllers. Their writes (`set`, `remove`, `setFallback`, `update`) change what every MCP client may do, yet a session cookie alone is enough. Nextcloud's `PasswordConfirmationMiddleware` already enforces `#[PasswordConfirmationRequired]` on any controller method, and core ships `OC.PasswordConfirmation` (on Nextcloud 34 and 35) for pages without a build step. `js/admin-settings.js` sends every write through one `api()` function.

## Decision

- Add non-strict `#[PasswordConfirmationRequired]` to `GrantsApiController::set`, `remove`, `setFallback` and `OAuthSettingsApiController::update`. The middleware then refuses a write with HTTP 403 `Password confirmation is required` unless the session's last password confirmation is under 30 minutes old. Scenarios: grants "Admin API writes need password confirmation", oauth "Switch without a recent password confirmation".
- `api()` in `js/admin-settings.js` calls `OC.PasswordConfirmation.requirePasswordConfirmation(callback, options, rejectCallback)` before every non-GET request; the dialog appears only when the confirmation is stale. A missing `OC.PasswordConfirmation`, a cancelled dialog or a 403 password refusal shows one translated message, from a new `data-confirm-password` attribute in `templates/settings/admin.php`, telling the admin to confirm the password and reload if no prompt appears. Requirement: grants "Settings page confirms the password".
- Reads and occ stay as they are.

## Consequences

- A form login counts as a fresh confirmation, so the page works without a prompt for 30 minutes after sign-in. Nextcloud also counts Basic auth with the login password, which the throwaway smoke instance uses; the docs do not recommend it, since the security model keeps login passwords away from Chorus routes.
- Basic auth with an app password never confirms: such a client can still read, but cannot change grants or the OAuth switch through the API. Scripts use occ. The README example changes accordingly.
- Users of backends that cannot confirm a password (SSO) pass, as everywhere in Nextcloud.

## Alternatives

- Strict confirmation: the password in every write request; the browser page would have to collect it each time and scripted calls would need the login password in a header.
- Chorus's own re-authentication check: duplicates the core middleware and its SSO exceptions.
- `@nextcloud/password-confirmation` as an npm dependency: needs a build step the page does not have.
