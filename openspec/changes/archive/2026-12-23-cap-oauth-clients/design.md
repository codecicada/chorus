# Design

## Context

Seam: `GrantResolver::effective()`, the only place levels are resolved, called by `ToolRegistry::catalog()` for listing and calling alike.

A consent gives a code, the code gives an access and a refresh token with a random `grant_id`, and each refresh stores two new tokens under the same grant. `SignIn` turns an access token into a user and drops everything else the token says. `GrantResolver` caches grants per user for the request.

## Decision

- **Column.** A migration adds `max_level`, a nullable string, to `chorus_oauth_codes` and `chorus_oauth_tokens`. Null is no cap, so rows from before keep working. A stored value that is not a level reads as `none`, never as no cap. Needed by "Approved before levels existed" and "Unreadable level".
- **`Mcp\Caller`** (new), one instance per request from the app container. `SignIn` clears it when a sign-in starts, gives it the token's cap when the sign-in succeeds, and clears it again in `end()`. `GrantResolver` narrows with it after its cache, because the cap belongs to the client and the cache to the user. It holds only the cap; later changes add what they need. Needed by "Capped below the grant".
- **A token next to a session.** Nextcloud may sign a request in from a session cookie although it also carries a Chorus token. `SignIn` still reads the token and applies its cap, and refuses a token of Chorus's form that has ended or is another user's: otherwise an expired token would give more than a valid one. Other Bearer values keep passing when Nextcloud signed the user in, since it accepts app passwords that way. Needed by "Token sent with a browser session" and "Ended token sent with a browser session".
- **`TokenService::accessToken()`** returns the stored token and replaces `userIdForAccessToken()`, so no caller can take the user and miss the cap.
- **Consent.** The form posts `level`. Anything but `read`, `write` or `delete` gets the error page and no code. Needed by "Approval without a valid level".
- **`PUT /api/v1/oauth/clients/{grantId}`** in `OAuthClientsApiController`, with the attributes and the 404 of the revoke route. Needed by "Change own client's level".
- **A level change during a refresh.** The change updates every token of the grant, the used refresh token included, and repeats until no row differs: a database may not show an update the rows added after it began. The refresh stores its tokens with the level it read, then reads the used token again and corrects its two tokens until the levels agree. Whichever of the two finishes last sees the other's write. Needed by "Level changed during a refresh".

## Consequences

- A missed cap would fail open, since no cap is a normal state. `scripts/smoke.sh` therefore checks caps over HTTP, not only in unit tests.
- A client cannot lift its own cap: its token works at the MCP endpoint only, and the settings API answers it with 401.
- A request with a Bearer header that Nextcloud signed in itself costs one more indexed query while OAuth is on.
- A client approved at `delete` gains whatever the user's grants gain later, as an uncapped client does. There is no way back to "no cap", and none is needed: `delete` allows the same.

## Alternatives

- Levels as OAuth scopes: the client would ask for them, while this is the user's decision, and Chorus advertises the single scope `mcp`.
- The cap on a grant table of its own: one row to update and no race, but a new table and a join on every request for one value.
- A transaction with a row lock around the refresh: a revoke or level change that waits for the lock can still miss the new rows, so both would need the repeat anyway.
- No level posted means `read`: hides a broken or changed form instead of refusing it.
