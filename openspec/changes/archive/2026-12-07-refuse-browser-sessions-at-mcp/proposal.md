# Proposal

- The MCP endpoint refuses a request that carries no `Authorization` header, even when a browser session signed the user in.
- HTTP Basic (app password) and Bearer tokens keep working; the refusal is the existing 401 or login redirect.
- A test pins that a refused or failing request leaves no Chorus `user_id` in the session.

## Why

`/mcp` is a public page without Nextcloud's CSRF check. A browser attaches its session cookie to any request, a cross-site one included, so today only the Origin check stands between a malicious page and the user's tools. No Chorus client or document calls `/mcp` from a browser.

## Non-goals

- Changing the Origin check, rate limits or the 401 body.
- Refusing Basic credentials a browser cached.
- Sessions at other Chorus routes.

## Impact

Browser-session callers of `/mcp` get 401. MCP clients are unaffected.
