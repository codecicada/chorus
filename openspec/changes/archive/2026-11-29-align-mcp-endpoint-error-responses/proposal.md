# Proposal

- `initialize` ignores an unsupported `MCP-Protocol-Version` header and negotiates in its body.
- The spec records what Nextcloud 34 and 35 answer before Chorus runs: the 401 body, the HTML
  `Accept` outcome and the sign-in-then-Origin order.
- `scripts/smoke.sh` checks each of these against a real Nextcloud.

## Why

`initialize` with an old header got 400 before negotiation could help. The 401 and Origin
behaviour was guessed, not verified.

## What Changes

- `McpController::handle()` parses the body before the version header check, and skips that check
  for `initialize`.
- `MODIFIED` requirements in `mcp-endpoint`: version header, signed-in users only, Origin check.

## Non-goals

- No security-model change: no `#[PublicPage]`, no sign-in in the controller, no reordering of
  sign-in and the Origin check.
- No JSON-RPC 401 body.

## Capabilities

### Modified Capabilities

- `mcp-endpoint`

## Impact

`lib/Controller/McpController.php`, a controller unit test, `scripts/smoke.sh`, the spec.
