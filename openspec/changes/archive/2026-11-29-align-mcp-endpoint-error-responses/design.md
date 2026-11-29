# Design

## Context

Nextcloud's sign-in middleware runs before `McpController`. The `mcp-endpoint` spec guessed at
what it answers. Probed with curl against `nextcloud:34-apache` and `nextcloud:35-apache`
(`docker compose`, Chorus mounted); both versions answer the same:

| Request | Status | Body / header |
| --- | --- | --- |
| No credentials, `Accept: application/json` (or `application/json, text/event-stream`, or no `Accept`) | 401 | `{"message":"Current user is not logged in"}` |
| Wrong password, `Accept: application/json` | 401 | `{"message":""}` |
| No credentials, `Accept: text/html` (or a browser `Accept`) | 303 | `Location: /login?redirect_url=/index.php/apps/chorus/mcp` |
| No credentials, `Origin: https://evil.example` | 401 | `{"message":"Current user is not logged in"}` |
| Signed in, `Origin: https://evil.example` | 403 | JSON-RPC `-32600` `Origin not allowed` |
| Signed in, `initialize` with `MCP-Protocol-Version: 2024-11-05` (before this change) | 400 | JSON-RPC `-32600` `Unsupported MCP-Protocol-Version: 2024-11-05` |

So the 401 body is not JSON-RPC, an `Accept` containing `html` gets a login redirect, sign-in runs
before the Origin check, and the controller's `Not signed in` branch is not reached in practice.

## Decision

1. **Keep the security model.** Sign-in stays in Nextcloud's middleware: no `#[PublicPage]`, no
   session check in the controller, no reordering of sign-in and the Origin check.
2. **Spec what Nextcloud does.** "Signed-in users only" and "Origin check" state the 401 body
   shape, the 303 for HTML clients and the check order, as verified above.
3. **`initialize` ignores the version header.** The controller parses the body first and skips
   the `MCP-Protocol-Version` check when `method` is `initialize`, which negotiates the version
   in its body. Other methods still get 400. The Origin check stays first.
4. **Keep the `Not signed in` branch** as defence in depth, should the route ever become public.
5. **`scripts/smoke.sh` asserts each row** on both versions, so a Nextcloud upgrade that changes
   them fails CI.

## Consequences

- MCP clients see Nextcloud's `{"message": ...}` on 401, not JSON-RPC. They act on the status.
- An unauthenticated cross-origin request learns only that it is unauthenticated; it reaches no
  Chorus code, so the DNS-rebinding protection the Origin check gives is unchanged.
- A non-JSON body with an unsupported header now gets `-32700` instead of `-32600`; both are 400.
- A Nextcloud release that changes the middleware answers fails the smoke check, not users.

## Alternatives

- **`#[PublicPage]` plus a session check in the controller**, to return a JSON-RPC 401 and run
  the Origin check first. Rejected: it makes the route public and moves the signed-in guarantee
  from Nextcloud's middleware into Chorus code, a security-model change for a cosmetic body.
- **401 for HTML clients too.** Rejected: needs the same change; MCP clients do not send `html`.
- **Keep 400 for `initialize`.** Rejected: a client with an old default header could never learn
  a supported version.
