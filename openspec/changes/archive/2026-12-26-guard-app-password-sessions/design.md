# Design

## Context

Seam: `lib/Controller/`, where each controller method already makes its own checks before it acts.

Nextcloud signs a request in before Chorus's controllers run. Checked with real requests, before this change:

| Sign-in | Mark in the session | Authorize page | Write APIs |
|---|---|---|---|
| App password, as Basic or Bearer, or the cookie of that sign-in (also one from WebDAV) | `app_password` | consent page, and the approval gives a code | 403, or accepted where Nextcloud skips the confirmation |
| One-time token of the QR code login, as Bearer | none | consent page | the same |
| Login page | a session token, `last-password-confirm` | consent page | accepted after a confirmation |
| Login password as Basic | `last-password-confirm` | consent page | accepted |
| Bearer token of a sign-in app, such as `user_oidc` | a session token, as a browser login (read from Nextcloud's code; tried with a browser session next to a Bearer header) | consent page, and the approval gives a code | accepted |
| Chorus access token | not signed in here | login page | 401 |

Nextcloud skips `PasswordConfirmationRequired` for user backends that cannot confirm a password, for `user_saml` and `user_globalsiteselector`, and for addresses in `allowed_no_password_confirmation_ranges` when the session id has no token of its own, which is the case for every app password.

The one-time token signs in for one request although Nextcloud means it only for fetching an app password: `Session::tryTokenLogin()` makes the user active before it returns false, and its caller goes on.

## Decision

- **`Controller\UserSignInGuard`** (new) asks for proof of the user, not for signs of a program. It refuses `app_password` first, as Nextcloud's `AuthSettingsController` does. It refuses every request with a Bearer header next, because browsers send none of their own and a sign-in app's own token opens a session that looks like a login. Then the session's own id must be a session token of this user (`OCP\Authentication\Token\IProvider`), as after every login page and single sign-on. Without a session token it accepts only the login password sent as Basic with this request, which leaves `last-password-confirm`; that key alone is no proof, because a session can keep it from an earlier user. Both keys belong to Nextcloud's core and are not public API; nothing public tells how a request was signed in. Checking `app_password` alone let the one-time token through. Needed by "A program raises a client's level" and "One-time login token at the authorization request".
- **OAuth pages.** `authorize()` and `consent()` drop a waiting approval and show the existing error page, status 400, before they look at the request. A refused request therefore fetches no metadata document and leaves no nonce. Needed by "App password at the authorization request" and "A program approves for itself".
- **Write APIs.** The six writes of the three OCS controllers ask the guard first and keep `PasswordConfirmationRequired`. The guard answers with Nextcloud's own status and message, so a client sees one refusal whichever check made it, and the settings pages already understand it. Needed by "App password where Nextcloud skips the confirmation".
- **An app password in a Basic header next to a browser session is not refused.** With a browser session, Nextcloud signs in from the cookie and ignores an app password in the header, so the request passes. Checking it would protect nothing: whoever sends that cookie holds the whole browser session and can leave the header out. It would also refuse browsers behind a proxy that asks for Basic credentials of its own.

## Consequences

- An unknown kind of sign-in is refused. External apps of AppAPI, which act as a user without that user, should fall under this (not tested).
- Known limit: behind a proxy that adds a Bearer header to every request, users are refused too, and an admin has to use occ. Refusing is the safe side: the header cannot be told from a program's.
- Known limit: a program that turns a sign-in app's Bearer token into a session cookie and then sends only the cookie cannot be told from the user. No sign-in app was installed to test this.
- A unit test finds every OCS route of Chorus that is not a `GET` and fails if it lacks the guard or the password confirmation, so a new route cannot forget either.
- The other routes that change state need no guard. `POST /oauth/register` and `POST /oauth/token` use no Nextcloud sign-in: the first stores a client nobody has approved, the second needs a code from an approval. `POST /mcp` is what app passwords are for, and grants limit it.
- Where Nextcloud skips the confirmation, an admin's app password can still change Chorus's switches and fallback grant through Nextcloud's own app config API. Chorus cannot refuse that.
- If Nextcloud renamed `app_password`, an app password would still be refused, because it proves nothing else. If it renamed `last-password-confirm`, the login password as Basic would be refused while browser sessions keep working.

## Alternatives

- Refuse only `app_password`: misses the one-time token, the tokens of sign-in apps and whatever Nextcloud adds next.
- A middleware for all routes: hides the check from the controllers and still needs a list of the routes it covers.
- Strict password confirmation: it needs the password in the request itself, breaks the settings pages, and Nextcloud skips it in the same cases.
