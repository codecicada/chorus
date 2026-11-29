---
slug: align-mcp-endpoint-error-responses
title: Align MCP endpoint error responses
created: 2026-11-29
source: codecicada/chorus#1 (change adopt-openspec-for-contract), open items
---

## Why

Some error responses of `/index.php/apps/chorus/mcp` come from Nextcloud before Chorus runs, or
come in an order the MCP transport does not expect:

- **401 body.** Nextcloud's sign-in middleware answers an unauthenticated request with
  `{"message": "..."}`, not a JSON-RPC error. The controller's own `Not signed in` branch in
  `McpController::handle()` is probably unreachable.
- **HTML clients.** With `Accept: text/html`, Nextcloud probably redirects to the login page
  instead of answering 401. Not verified.
- **Check order.** Sign-in runs before the Origin check, so an unauthenticated request with an
  untrusted Origin gets 401, not 403. The MCP spec asks servers to check Origin against DNS
  rebinding.
- **Version header on `initialize`.** An `initialize` request with an unsupported
  `MCP-Protocol-Version` header gets 400 before version negotiation can answer with a supported
  version.

The `mcp-endpoint` spec states only what the code does today, and the 401 scenario covers only
`Accept: application/json`.

## What

- Verify each behaviour above against Nextcloud 34 and 35 (extend `scripts/smoke.sh`).
- Decide which to change. Changing the 401 body or the check order likely needs the route to
  handle sign-in itself (for example `#[PublicPage]` plus an explicit session check), which is a
  security-model change.
- `MODIFIED` deltas in `mcp-endpoint` for each behaviour that changes.

## Open questions

- Is a JSON-RPC 401 body worth taking sign-in out of Nextcloud's middleware?
- Should `initialize` ignore the `MCP-Protocol-Version` header, since the version is negotiated
  in its body?
- Should an HTML `Accept` get 401 too? MCP clients do not send it.
