# Design

## Context

A consent creates a grant: `TokenService::exchangeCode` gives the access and refresh tokens a random `grant_id`, and each refresh keeps it. Tokens live in `chorus_oauth_tokens` with `grant_id`, `client_id`, `user_id` and `expires_at` (unix seconds), all indexed. `IOAuthStore::deleteGrant` ends a grant without checking its owner, and `deleteUser` ends every grant of a user. The admin page (`Settings\Admin`, `templates/settings/admin.php`, `js/admin-settings.js`) talks to admin-only OCS controllers. Client names come from dynamic registration and are untrusted.

## Decision

- `IOAuthStore` gains `listUserGrants(userId, now)` and `deleteUserGrant(userId, grantId)`. The first groups the user's refresh tokens with `expires_at >= now` by grant and returns `grant_id`, `client_id` and the newest `expires_at`; the second deletes the grant's tokens only where `user_id` matches and returns the count. `deleteGrant` is unchanged. Needed by "List own clients" and "Revoke own client".
- New `OAuthClientsApiController` (OCS, `#[NoAdminRequired]`, CSRF rules of the admin API):
  - `GET /api/v1/oauth/clients` returns `[{grantId, clientName, expires}]`, newest expiry first. `expires` is unix seconds, as stored: when the newest refresh token of the grant runs out.
  - `DELETE /api/v1/oauth/clients/{grantId}` carries non-strict `#[PasswordConfirmationRequired]`. It deletes through `deleteUserGrant`; zero rows gives 404 `No such MCP client`, whether the grant is unknown or another user's.
- New `Settings\Personal` and `Settings\PersonalSection` ("Chorus"), registered in `appinfo/info.xml`, with `templates/settings/personal.php` and `js/personal-settings.js`. The script lists clients with `textContent` only, and before each DELETE calls `OC.PasswordConfirmation.requirePasswordConfirmation`, present on Nextcloud 34 and 35; without it the page says password confirmation is unavailable and does not revoke. Needed by "Personal settings section".
- The section is there whether OAuth is on or off: tokens issued while it was on stay stored, and a user may want them gone.
- `TokenService::refresh` checks, after issuing, that the refresh token it used still exists; if a revoke deleted the grant meanwhile, it deletes what it just issued and answers `invalid_grant`. Without this a refresh racing a revoke would bring the grant back. Needed by "Revoke a client".

## Consequences

- Users end one client without an admin. Revoking ends refresh and access tokens at once; the client must ask for consent again.
- A stolen browser session cannot revoke without the password, unless it was confirmed in the last 30 minutes (Nextcloud's rule for non-strict confirmation).
- The list shows the client's self-chosen name; two clients may share a name. The expiry tells them apart.

## Alternatives

- Revoke by client id: one client may hold several grants of the user. The grant id is what one consent created.
- 403 for another user's grant: tells a caller that the grant exists.
- Strict password confirmation: needs Basic auth with the password in the request, which the page cannot send.
