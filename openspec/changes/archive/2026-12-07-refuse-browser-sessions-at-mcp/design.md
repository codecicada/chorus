# Design

## Context

`McpController::handle` is `#[PublicPage]` and `#[NoCSRFRequired]`, so a Bearer token Nextcloud does not know reaches Chorus. `SignIn::signIn` (`lib/Mcp/SignIn.php`) accepts any user `IUserSession::getUser()` returns. That user comes from a browser session cookie as readily as from HTTP Basic; the two look the same there. The Origin check in `McpController::serve` is then the only defence against a cross-site POST, and it runs only when the browser sends `Origin`.

## Decision

- `SignIn::signIn` first asks whether the request carries credentials of its own: an `Authorization` header whose scheme is `Basic` or `Bearer` (any case), or a non-empty `PHP_AUTH_USER` in `IRequest::$server`, which some web servers set from a Basic header they do not pass on. Nextcloud's own Basic login reads the same `PHP_AUTH_USER`.
- Without such credentials the request gets `refuse()`, the existing 401 or login redirect, whatever `getUser()` says. The rest of the sign-in is unchanged, except that the token is read from a `Bearer` header of any case, as the gate reads it.
- The seam is `SignIn::signIn`; no new class, config key or migration. Scenario: "Browser session without credentials".
- A browser adds an `Authorization` header cross-site only from a script, which needs a CORS preflight Chorus never answers. So the header, not who it names, is the test.

## Consequences

- Cross-site POSTs with only a session cookie are refused before the Origin check.
- A session user plus any `Basic` or `Bearer` header still passes as the session user, as before; a page cannot add that header cross-site.
- GET and DELETE at `/mcp` still answer 405 to a session; they run nothing.
- Single sign-on set up in the web server without an `Authorization` header (for example `REMOTE_USER`) no longer reaches `/mcp`. MCP clients use app passwords or tokens.
- Basic credentials a browser cached for the same origin still pass. Nextcloud's pages never ask a browser for them, and the Origin check still applies.

## Alternatives

- Require Nextcloud's `requesttoken`: MCP clients do not have one.
- Rely on the Origin check alone: a single check, and older browsers do not always send `Origin`.
- Ask Nextcloud whether the user came from a cookie: no public API says so.
