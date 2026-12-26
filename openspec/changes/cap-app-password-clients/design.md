# Design

## Context

Seam: `SignIn::signIn()`, just before it hands the client's cap to `Mcp\Caller`; `GrantResolver` and everything after it stay as they are.

Nextcloud signs an app password in before Chorus runs, from a Basic or a Bearer header, and keeps the secret in the session as `app_password`. When the request also carries a browser session, Nextcloud takes the user from that and never looks at the header. `OCP\Authentication\Token\IProvider::getToken()` turns a secret into a token with an id that survives rotation; no public API lists a user's tokens.

## Decision

- **`AppClients`** (new) looks up the session's `app_password` and every secret in the header, and keeps the permanent tokens among them. `SignIn` applies the lowest cap of these and of a Chorus token. Needed by "App password sent with a browser session" and "App password session with a Chorus token".
- **Refusals.** 401 when an app password belongs to another user than the one signed in, when one sent has expired, and when the session's own no longer resolves: it did a moment earlier, so it was rotated or revoked during the request. Needed by "Another user's app password" and "Rotated during the request".
- **Table `chorus_app_clients`** (migration): token id (unique), user id (indexed), name, last use, nullable `max_level`. It never holds the secret or its hash. A client is added on its first request; a second request that loses the race reads the first one's row. Needed by "Listed after the first request" and "Two first requests at once".
- **Errors.** A database error fails the request. Needed by "Limit cannot be read".
- **Revoked app passwords.** `RemoveAppClients` listens to `TokenInvalidatedEvent` and marks the row with the level `none`, which allows nothing and hides it; the daily job deletes it a day later. Deleting it at once would be a way out of the limit: Nextcloud caches tokens for 10 seconds on each web server, so a client could revoke its own app password on one and be added again, without a limit, on another. A request already running has the same gap on a single server. Needed by "Revoked app password".
- **`AppClientCleanup`** (new, daily) deletes clients without a limit unused for 30 days, the lifetime of a refresh token. Losing such a row changes nothing. Needed by "Unused client with a limit".
- **`AppClientsApiController`** (new): `GET` and `PUT /api/v1/app-clients`. The `PUT` refuses a session with `app_password` itself, because Nextcloud skips the password confirmation for some user backends and IP ranges. It refuses every Bearer header too: a one-time login token or a sign-in app's token leaves no `app_password`. The shared guard of `guard-app-password-sessions` replaces this check once it is on main. Needed by "A client tries to lift its own limit".
- **Page.** `js/personal-settings.js` renders both lists with the same functions.

## Consequences

- A client has the user's full grants until the user limits it. OAuth has no such gap, because its approval page preselects `read`.
- Nextcloud also deletes app passwords that were unused for a year, without an event. A row with a limit then stays listed for good. Harmless, since Nextcloud does not reuse token ids, but the user cannot remove it.
- An app password revoked during its very first Chorus request may still be added, without a limit, as it never had one. The daily job removes it after 30 days.
- A revoked app password next to a valid browser session looks like a login password and passes without a limit. Such a client already holds the whole session.
- Access tokens of Nextcloud's own `oauth2` app are permanent tokens too, so those clients are listed and can be limited.
- Requests signed in with a login password have no limit.

## Alternatives

- `OC\Authentication\Token\IProvider::getTokenByUser()` to list all app passwords: internal, and most of them never use Chorus.
- Deleting the row on revocation and checking the token again after adding one: closes the gap on one server, not with several.
- Nextcloud's own token scopes: they only know file access, and apply outside Chorus.
